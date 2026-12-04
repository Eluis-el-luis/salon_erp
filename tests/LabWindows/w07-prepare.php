<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w07.php';
$stage='preparation_identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w07-schema.json')||file_exists(LabIdentity::ROOT.'/evidence/w07-prepared.json')) { throw new RuntimeException('Preparation state rejected'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW07::tables()); LabW07::historical($observer);
    $expected=LabW07::evidence(); foreach (array_diff(LabW07::tables(),LabW06::tables()) as $t) { $expected[$t]=[]; } ksort($expected);
    if (LabW07::snapshot($observer)!==$expected) { throw new RuntimeException('Full preparation baseline changed'); }
    [$connection]=labW07Application($runtime); $stage='new_synthetic_fixtures';
    $fixtures=$connection->transaction(static function()use($runtime):array {
        $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (7001,'alvaro',1),(7002,'estilista',1),(7003,'estilista',1),(7004,'estilista',1),(7005,'estilista',1),(7006,'estilista',1)");
        $accounts=[];
        foreach ([['6.7','Sueldos y Salarios','gasto','deudora','6',2],['2.1.5','Retenciones por Pagar (INSS/IR)','pasivo','acreedora','2.1',3]] as [$code,$name,$type,$nature,$parent,$level]) {
            $p=\App\Models\CuentaContable::where('codigo',$parent)->firstOrFail();
            $a=\App\Models\CuentaContable::create(['codigo'=>$code,'nombre'=>$name,'tipo'=>$type,'naturaleza'=>$nature,'cuenta_padre_id'=>$p->id,'nivel'=>$level,'permite_movimiento'=>true,'activa'=>true,'is_system_account'=>true]); $accounts[$code]=$a->id;
        }
        $structures=[];
        foreach (['standard','reversed','invalid_type','duplicate_calculator','insufficient'] as $label) {
            $s=\App\Models\EstructuraSalarial::create(['nombre'=>LabW07::RUN.'-'.$label,'descripcion'=>LabW07::RUN.' synthetic integration structure','activa'=>true]); $structures[$label]=$s->id;
            $defs=match($label) {
                'standard'=>[['SAL_BASE','ingreso','salario_base',10],['INSS','deduccion','inss',100],['IR','deduccion','ir',110]],
                'reversed'=>[['SAL_BASE','ingreso','salario_base',900],['INSS','deduccion','inss',1],['IR','deduccion','ir',2]],
                'invalid_type'=>[['SAL_BASE','deduccion','salario_base',10]],
                'duplicate_calculator'=>[['SAL_BASE','ingreso','salario_base',10],['SAL_BASE_AGAIN','ingreso','salario_base',20]],
                'insufficient'=>[['SAL_BASE','ingreso','salario_base',10],['INSS','deduccion','inss',100],['SIN_GOCE','deduccion','sin_goce',120]],
            };
            foreach ($defs as [$code,$type,$calculator,$order]) {
                $s->detalles()->create(['codigo'=>$code,'nombre'=>LabW07::RUN.' '.$code,'tipo'=>$type,'calculadora'=>$calculator,'valor'=>'0.0000','orden'=>$order,'activo'=>true]);
            }
        }
        $employees=[]; $user=7002;
        foreach (['ordinary'=>'reversed','invalid'=>'invalid_type','duplicate'=>'duplicate_calculator','insufficient'=>'insufficient','rollback'=>'reversed'] as $label=>$structure) {
            $e=\App\Models\Empleado::create(['user_id'=>$user++,'codigo_empleado'=>'W07-'.strtoupper($label),'salary_structure_id'=>$structures[$structure],'tipo_contrato'=>'indefinido','fecha_ingreso'=>'2026-12-01','estado_laboral'=>'activo','salario_base'=>'1000.00','periodicidad_pago'=>'mensual','notas'=>LabW07::RUN.' '.$label]); $employees[$label]=$e->id;
        }
        $type=\App\Models\TipoAusencia::create(['codigo'=>'W07-SIN-GOCE','nombre'=>LabW07::RUN.' absence without pay','pagado'=>false,'requiere_documento'=>false,'activo'=>true]);
        $absence=\App\Models\Ausencia::create(['employee_id'=>$employees['insufficient'],'leave_type_id'=>$type->id,'fecha_inicio'=>'2026-12-01','fecha_fin'=>'2026-12-31','dias'=>'31.00','motivo'=>LabW07::RUN.' negative available-income fixture','estado'=>'aprobada','revisado_por'=>7001,'fecha_revision'=>now()]);
        return ['actor'=>7001,'employees'=>$employees,'structures'=>$structures,'accounts'=>$accounts,'absence'=>$absence->id,'absence_type'=>$type->id];
    });
    if ($runtime->inTransaction()||$connection->transactionLevel()!==0) { throw new RuntimeException('Preparation transaction left open'); }
    LabW07::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW07::RUN,'fixtures'=>$fixtures,'period'=>['inicio'=>'2026-12-01','fin'=>'2026-12-31'],'technical_defaults'=>config('salon.nomina'),'snapshot'=>LabW07::snapshot($observer),'historical_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w07-prepare-failure.json',json_encode($safe,JSON_PRETTY_PRINT)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
