<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w08.php';
$stage='preparation_identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w08-schema.json')||file_exists(LabIdentity::ROOT.'/evidence/w08-prepared.json')||file_exists(LabIdentity::ROOT.'/evidence/w08-prepare-started.json')) { throw new RuntimeException('Preparation replay refused'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW08::tables()); LabW08::historical($observer);
    $expected=LabW08::evidence(); $expected['advances']=[]; $expected['adelanto_cuotas']=[]; ksort($expected);
    if (LabW08::snapshot($observer)!==$expected) { throw new RuntimeException('Full preparation baseline changed'); }
    [$connection]=labW08Application($runtime);
    file_put_contents(LabIdentity::ROOT.'/evidence/w08-prepare-started.json',json_encode(['run'=>LabW08::RUN,'purpose'=>'new synthetic fixtures only']));
    $stage='new_accounts_and_employees';
    $fixtures=$connection->transaction(static function()use($runtime):array {
        $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (8001,'alvaro',1),(8002,'estilista',1),(8003,'estilista',1),(8004,'estilista',1)");
        $p=\App\Models\CuentaContable::where('codigo','1.1')->firstOrFail();
        $a=\App\Models\CuentaContable::create(['codigo'=>'1.1.6','nombre'=>'Adelantos de Salario','tipo'=>'activo','naturaleza'=>'deudora','cuenta_padre_id'=>$p->id,'nivel'=>3,'permite_movimiento'=>true,'activa'=>true,'is_system_account'=>true]);
        $s=\App\Models\EstructuraSalarial::create(['nombre'=>LabW08::RUN,'descripcion'=>LabW08::RUN.' current-period instalments only','activa'=>true]);
        foreach ([['ADELANTOS','deduccion','adelantos',0],['SAL_BASE','ingreso','salario_base',900],['INSS','deduccion','inss',100],['IR','deduccion','ir',110]] as [$code,$type,$calculator,$order]) {
            $s->detalles()->create(['codigo'=>$code,'nombre'=>LabW08::RUN.' '.$code,'tipo'=>$type,'calculadora'=>$calculator,'valor'=>0,'orden'=>$order,'activo'=>true]);
        }
        $employees=[]; $user=8002;
        foreach (['ordinary','partial','rollback'] as $label) {
            $e=\App\Models\Empleado::create(['user_id'=>$user,'codigo_empleado'=>'W08-'.strtoupper($label),'salary_structure_id'=>$s->id,'tipo_contrato'=>'indefinido','fecha_ingreso'=>'2026-11-01','estado_laboral'=>'activo','salario_base'=>'1000.00','periodicidad_pago'=>'quincenal','notas'=>LabW08::RUN.' '.$label]);
            $employees[$label]=['employee'=>$e->id,'user'=>$user++];
        }
        return ['actor'=>8001,'account'=>$a->id,'structure'=>$s->id,'employees'=>$employees];
    });
    $origins=[]; $lastSecond=0;
    foreach (['ordinary'=>'700.00','partial'=>'1200.00','rollback'=>'300.00'] as $label=>$amount) {
        // Legacy CXC numbering uses time(), not document id. Separate real seconds;
        // do not change the service or fabricate a journal number.
        $deadline=microtime(true)+2.5;
        while (time()<=$lastSecond) { if (microtime(true)>$deadline) { throw new RuntimeException('CXC clock boundary timeout'); } usleep(10000); }
        $stage='real_advance_'.$label; $description=LabW08::RUN.'-'.$label;
        $response=app(\App\Http\Controllers\AdelantoController::class)->store(\Illuminate\Http\Request::create('/adelantos','POST',[
            'user_id'=>$fixtures['employees'][$label]['user'],'type'=>'debe','date'=>'2026-11-01','amount'=>$amount,'description'=>$description,
        ],[],[],['HTTP_ACCEPT'=>'application/json']));
        if ($response->getStatusCode()!==200) { throw new RuntimeException('Advance controller failed: '.$label); }
        $q=$observer->prepare('SELECT * FROM advances WHERE description=?'); $q->execute([$description]); $advance=$q->fetch(PDO::FETCH_ASSOC);
        if (!$advance||$advance['amount']!==$amount||$advance['type']!=='debe') { throw new RuntimeException('Advance persistence rejected'); }
        $q=$observer->prepare("SELECT * FROM asientos_contables WHERE modulo_origen='adelantos' AND referencia_id=? ORDER BY id"); $q->execute([$advance['id']]); $entries=$q->fetchAll(PDO::FETCH_ASSOC);
        if (count($entries)!==1||!preg_match('/^CXC-([0-9]+)$/D',$entries[0]['numero_asiento'],$m)) { throw new RuntimeException('Advance journal origin rejected'); }
        $lastSecond=(int)$m[1]; $lines=LabW05::journal($observer,(int)$entries[0]['id']);
        if ($lines!==[['codigo'=>'1.1.1','debe'=>'0.00','haber'=>$amount],['codigo'=>'1.1.6','debe'=>$amount,'haber'=>'0.00']]) { throw new RuntimeException('Advance journal accounts/amounts rejected'); }
        $origins[$label]=['advance'=>$advance,'entry'=>$entries[0],'lines'=>$lines,'controller_status'=>$response->getStatusCode()];
    }
    $stage='explicit_synthetic_instalment_schedule'; $quotas=[];
    foreach (['ordinary'=>[['old','2026-11-20','100.00'],['paid','2026-12-05','100.00'],['current','2026-12-20','200.00'],['future','2027-01-20','300.00']],'partial'=>[['current','2026-12-20','1200.00']],'rollback'=>[['current','2026-12-20','300.00']]] as $label=>$schedule) {
        $number=1;
        foreach ($schedule as [$name,$date,$amount]) {
            // The real advance registration does not generate schedules. These
            // new, explicitly selected lab terms are fixtures, not a new policy.
            $quota=\App\Models\AdelantoCuota::create(['adelanto_id'=>$origins[$label]['advance']['id'],'numero_cuota'=>$number++,'fecha_vencimiento'=>$date,'monto'=>$amount]);
            $quotas[$label][$name]=$quota->id;
        }
    }
    $beforePrior=LabW08::snapshot($observer); $stage='real_paid_quota_fixture';
    $service=app(\App\Services\NominaService::class);
    $prior=$service->procesar(LabW08::payroll((int)$fixtures['employees']['ordinary']['employee'],'2026-12-01','2026-12-15'));
    $paid=LabW08::row($observer,'adelanto_cuotas',(int)$quotas['ordinary']['paid']);
    if ($paid['estado']!=='pagada'||$paid['monto_pagado']!=='100.00'||$connection->transactionLevel()!==0||$runtime->inTransaction()) { throw new RuntimeException('Real paid quota preparation rejected'); }
    foreach ([['ordinary','old'],['ordinary','current'],['ordinary','future'],['partial','current'],['rollback','current']] as [$label,$name]) {
        $q=LabW08::row($observer,'adelanto_cuotas',(int)$quotas[$label][$name]);
        if ($q['estado']!=='pendiente'||$q['monto_pagado']!=='0.00') { throw new RuntimeException('Unrelated quota changed in preparation'); }
    }
    LabW08::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW08::RUN,'fixtures'=>$fixtures,'origins'=>$origins,'quotas'=>$quotas,'before_paid_fixture'=>$beforePrior,'paid_fixture_run'=>$prior->id,'paid_fixture_quota'=>$paid,'technical_defaults'=>config('salon.nomina'),'snapshot'=>LabW08::snapshot($observer),'historical_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w08-prepare-failure.json',json_encode($safe,JSON_PRETTY_PRINT)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
