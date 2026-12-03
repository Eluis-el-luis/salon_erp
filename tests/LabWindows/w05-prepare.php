<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
$stage='preparation_identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w05-schema.json')||file_exists(LabIdentity::ROOT.'/evidence/w05-prepared.json')) { throw new RuntimeException('Preparation state rejected'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW05::tables()); LabW05::historical($observer);
    $snapshot=LabW05::snapshot($observer); $expected=LabW05::evidence(); $expected['pagos_proveedor']=[]; ksort($expected);
    if ($snapshot!==$expected) { throw new RuntimeException('Historical full baseline changed'); }
    labW05Application($runtime,5001,'prepare');
    $stage='new_accounts_and_actors'; $runtime->exec('INSERT INTO users(id) VALUES (5001),(5002)');
    $parent=\App\Models\CuentaContable::where('codigo','1.1')->firstOrFail();
    $cash=\App\Models\CuentaContable::create(['codigo'=>'1.1.1','nombre'=>'Caja General / Caja Chica','tipo'=>'activo','naturaleza'=>'deudora','cuenta_padre_id'=>$parent->id,'nivel'=>3,'permite_movimiento'=>true,'activa'=>true,'is_system_account'=>true]);
    $banks=\App\Models\CuentaContable::create(['codigo'=>'1.1.2','nombre'=>'Bancos','tipo'=>'activo','naturaleza'=>'deudora','cuenta_padre_id'=>$parent->id,'nivel'=>3,'permite_movimiento'=>false,'activa'=>true,'is_system_account'=>true]);
    $lafise=\App\Models\CuentaContable::create(['codigo'=>'1.1.2.1','nombre'=>'Banco Lafise','tipo'=>'activo','naturaleza'=>'deudora','cuenta_padre_id'=>$banks->id,'nivel'=>4,'permite_movimiento'=>true,'activa'=>true,'is_system_account'=>true]);
    $provider=\App\Models\Proveedor::create(['name'=>LabW05::RUN.' synthetic supplier','notes'=>LabW05::RUN,'credit_days'=>30,'is_active'=>true]);
    $cases=[];
    foreach (['ordinary'=>200,'incompatible'=>100,'valid'=>200,'payment_first'=>100,'cancellation_first'=>100,'rollback'=>200,'repeated'=>100] as $label=>$amount) {
        $stage='fixture_'.$label; $code=LabW05::RUN.'-'.strtoupper($label);
        (new \App\Http\Controllers\InventarioController)->store(\Illuminate\Http\Request::create('/inventario','POST',[
            'codigo'=>$code,'producto'=>$code.' synthetic resale units','type'=>'producto_venta','precio_c'=>'99.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
        ]));
        $q=$observer->prepare('SELECT id FROM items WHERE codigo=?'); $q->execute([$code]); $item=(int)$q->fetchColumn();
        $invoice=(new \App\Services\CompraService)->registrarFactura([
            'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>$code,'fecha_factura'=>'2026-12-02','requiere_aprobacion'=>false,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW05::RUN.' H09 synthetic obligation',
            'articulos'=>[['id'=>$item,'cantidad'=>$amount/20,'costo'=>'20.000000','impuesto_porcentaje'=>0,'lote'=>$code.'-LOT','fecha_vencimiento'=>'2027-12-02']],
        ],5001);
        $cases[$label]=['item'=>$item,'invoice'=>$invoice->id,'ap'=>(int)$invoice->cuenta_por_pagar_id,'original'=>number_format($amount,2,'.',''),'quantity'=>$amount/20];
    }
    if ($runtime->inTransaction()) { throw new RuntimeException('Preparation left transaction open'); }
    LabW05::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW05::RUN,'actor_a'=>5001,'actor_b'=>5002,'provider'=>$provider->id,'account_fixtures'=>['cash'=>$cash->id,'banks'=>$banks->id,'lafise'=>$lafise->id],'cases'=>$cases,'snapshot'=>LabW05::snapshot($observer),'historical_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode(),'type'=>get_class($e)]); exit(1); }
