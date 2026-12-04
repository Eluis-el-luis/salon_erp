<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w10.php';
$stage='preparation_identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w10-schema.json')||file_exists(LabIdentity::ROOT.'/evidence/w10-prepared.json')||file_exists(LabIdentity::ROOT.'/evidence/w10-prepare-started.json')) { throw new RuntimeException('Preparation replay refused'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW10::tables()); LabW10::historical($observer);
    $expected=LabW10::evidence(); $expected['comisiones_generadas']=[]; ksort($expected);
    if (LabW10::snapshot($observer)!==$expected) { throw new RuntimeException('Full preparation baseline changed'); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w10-prepare-started.json',json_encode(['run'=>LabW10::RUN]));
    $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (10001,'alvaro',1),(10002,'recepcion',1)");
    [$connection]=labW10Application($runtime);
    foreach ([10001,10002] as $actor) { \App\Models\SesionCaja::create(['user_id'=>$actor,'fecha_apertura'=>'2026-12-31 17:00:00','monto_apertura'=>'0.00','estado'=>'abierta']); }
    $provider=\App\Models\Proveedor::create(['name'=>LabW10::RUN.' synthetic supplier','notes'=>LabW10::RUN,'credit_days'=>30,'is_active'=>true]); $cases=[];
    foreach (['held','applied','rollback'] as $label) {
        $stage='fixture_'.$label; labW10Actor($runtime,10001); $code=LabW10::RUN.'-'.$label;
        app(\App\Http\Controllers\InventarioController::class)->store(\Illuminate\Http\Request::create('/inventario','POST',[
            'codigo'=>$code,'producto'=>$code.' synthetic product','type'=>'producto_venta','precio_c'=>'100.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
        ]));
        $q=$observer->prepare('SELECT * FROM items WHERE codigo=?'); $q->execute([$code]); $empty=$q->fetch(PDO::FETCH_ASSOC);
        if (!$empty||(int)$empty['existencia_actual']!==0||$empty['current_volume']!=='0.00') { throw new RuntimeException('New article not empty'); } $item=(int)$empty['id'];
        $purchase=app(\App\Services\CompraService::class)->registrarFactura([
            'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>$code.'-PURCHASE','fecha_factura'=>'2026-12-31','requiere_aprobacion'=>false,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW10::RUN.' documented synthetic stock',
            'articulos'=>[['id'=>$item,'cantidad'=>5,'costo'=>'20.000000','impuesto_porcentaje'=>0,'lote'=>$code.'-LOT','fecha_vencimiento'=>'2027-12-31']],
        ],10001);
        $held=$label==='held'; labW10Actor($runtime,$held?10002:10001);
        $response=app(\App\Http\Controllers\VentaController::class)->store(labW10SaleRequest($item,$held)); $body=$response->getData(true);
        if ($response->getStatusCode()!==201||!isset($body['sale_id'])||($held&&($body['pendiente_aprobacion']??false)!==true)) { throw new RuntimeException('Real sale preparation rejected'); }
        $sale=LabW10::row($observer,'sales',(int)$body['sale_id']); $stock=LabW10::row($observer,'items',$item);
        if ($sale['status']!==($held?'pendiente_aprobacion':'pagada')||(int)$stock['existencia_actual']!==($held?5:3)) { throw new RuntimeException('Prepared sale/stock state rejected'); }
        $declaration=$held?null:['scope'=>'synthetic_lab_only','reference'=>$code.'-PHYSICAL-RETURN','units'=>2,'declared_physically_returned'=>true,'description'=>'For this laboratory fixture only, the two sold units are declared physically returned. This is not business evidence.','historical_lot_identity_claimed'=>false,'H04_B_enabled'=>false];
        $cases[$label]=['item'=>$item,'invoice'=>$purchase->id,'ap'=>$purchase->cuenta_por_pagar_id,'sale'=>$sale['id'],'original_sale'=>$sale,'empty_article'=>$empty,'physical_return_fixture'=>$declaration];
    }
    if ($connection->transactionLevel()!==0||$runtime->inTransaction()) { throw new RuntimeException('Preparation transaction left open'); }
    if ((int)$observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn()!==0) { throw new RuntimeException('Unexpected PIN credential before tests'); }
    LabW10::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW10::RUN,'provider'=>$provider->id,'supervisor'=>10001,'cashier'=>10002,'cases'=>$cases,'snapshot'=>LabW10::snapshot($observer),'historical_unchanged'=>true,'commission_rows_created'=>false,'PIN_created_in_preparation'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()]; if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w10-prepare-failure.json',json_encode($safe,JSON_PRETTY_PRINT)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
