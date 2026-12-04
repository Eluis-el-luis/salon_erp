<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w09.php';
$stage='preparation_identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w09-preflight.json')||file_exists(LabIdentity::ROOT.'/evidence/w09-prepared.json')||LabW09::exists('preparation-started.json')) { throw new RuntimeException('Preparation replay refused'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW09::tables());
    if (LabW09::snapshot($observer)!==LabW09::evidence()) { throw new RuntimeException('W08 full baseline changed'); }
    LabW09::put('preparation-started.json',['run'=>LabW09::RUN]);
    $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (9001,'alvaro',1),(9002,'alvaro',1)");
    [$connection]=labW09Application($runtime,9001,'prepare');
    foreach ([9001,9002] as $actor) { \App\Models\SesionCaja::create(['user_id'=>$actor,'fecha_apertura'=>'2026-12-31 16:00:00','monto_apertura'=>'0.00','estado'=>'abierta']); }
    $provider=\App\Models\Proveedor::create(['name'=>LabW09::RUN.' synthetic supplier','notes'=>LabW09::RUN,'credit_days'=>30,'is_active'=>true]); $cases=[];
    foreach (['insufficient'=>[8,5],'sufficient'=>[10,3]] as $label=>[$stock,$quantity]) {
        $stage='prepare_'.$label; $code=LabW09::RUN.'-'.$label;
        app(\App\Http\Controllers\InventarioController::class)->store(\Illuminate\Http\Request::create('/inventario','POST',[
            'codigo'=>$code,'producto'=>$code.' synthetic product','type'=>'producto_venta','precio_c'=>'100.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
        ]));
        $q=$observer->prepare('SELECT * FROM items WHERE codigo=?'); $q->execute([$code]); $empty=$q->fetch(PDO::FETCH_ASSOC);
        if (!$empty||(int)$empty['existencia_actual']!==0||$empty['current_volume']!=='0.00') { throw new RuntimeException('Article not initially empty'); } $item=(int)$empty['id'];
        $invoice=app(\App\Services\CompraService::class)->registrarFactura([
            'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>$code.'-PURCHASE','fecha_factura'=>'2026-12-31','requiere_aprobacion'=>false,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW09::RUN.' documented stock',
            'articulos'=>[['id'=>$item,'cantidad'=>$stock,'costo'=>'20.000000','impuesto_porcentaje'=>0,'lote'=>$code.'-LOT','fecha_vencimiento'=>'2027-12-31']],
        ],9001);
        $intents=[];
        foreach (['A'=>9001,'B'=>9002] as $role=>$actor) {
            $discount=$role==='A'?'0.00':'10.00'; $net=number_format($quantity*100-(float)$discount,2,'.','');
            $request=['cart'=>[['id'=>$item,'type'=>'producto','quantity'=>$quantity,'precio_c'=>'100.00']],'discount'=>$discount,'action'=>'pagar','payments'=>[['metodo'=>'efectivo','moneda'=>'nio','monto'=>$net,'tasa'=>'1.000000']]];
            $intents[$role]=['intent_id'=>$code.'-'.$role,'actor'=>$actor,'request'=>$request,'request_sha256'=>hash('sha256',json_encode($request,JSON_THROW_ON_ERROR))];
        }
        $observed=LabW09::row($observer,'items',$item);
        if ((int)$observed['existencia_actual']!==$stock||$observed['costo_promedio']!=='20.000000') { throw new RuntimeException('Real purchase stock/cost rejected'); }
        $cases[$label]=['item'=>$item,'initial_stock'=>$stock,'sale_quantity'=>$quantity,'invoice'=>$invoice->id,'ap'=>$invoice->cuenta_por_pagar_id,'empty_article'=>$empty,'intents'=>$intents,'expected_final_stock'=>$label==='insufficient'?3:4];
    }
    if ($connection->transactionLevel()!==0||$runtime->inTransaction()) { throw new RuntimeException('Preparation left transaction open'); }
    LabW09::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW09::RUN,'provider'=>$provider->id,'actors'=>['A'=>9001,'B'=>9002],'cases'=>$cases,'snapshot'=>LabW09::snapshot($observer),'historical_unchanged'=>true,'DDL_executed'=>false,'accounts_added'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()]; if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w09-prepare-failure.json',json_encode($safe,JSON_PRETTY_PRINT)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
