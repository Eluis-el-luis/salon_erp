<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w11.php';
$stage='identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w11-preflight.json')||file_exists(LabIdentity::ROOT.'/evidence/w11-prepared.json')||file_exists(LabIdentity::ROOT.'/evidence/w11-expectations.json')) { throw new RuntimeException('Preparation replay refused'); }
    $preflight=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w11-preflight.json'),true,512,JSON_THROW_ON_ERROR);
    $planPath=__DIR__.'/w11-expectations.json'; $planHash=hash_file('sha256',$planPath);
    if ($planHash!==$preflight['expectations_sha256']) { throw new RuntimeException('Preflight expectations changed'); }
    $plan=json_decode(file_get_contents($planPath),true,512,JSON_THROW_ON_ERROR);
    if ($plan['run']!==LabW11::RUN||$plan['correction_authorized']!==false) { throw new RuntimeException('Plan scope rejected'); }
    if (!copy($planPath,LabIdentity::ROOT.'/evidence/w11-expectations.json')) { throw new RuntimeException('Expectation sealing failed'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW11::tables());
    if (LabW11::snapshot($observer)!==LabW11::evidence()) { throw new RuntimeException('W10 full baseline changed'); }
    LabW11::historical($observer); $globalBaseline=LabW11::inventoryGL($observer); $stage='new_fixtures';
    $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (11001,'alvaro',1)");
    [$connection]=labW11Application($runtime,'prepare');
    \App\Models\SesionCaja::create(['user_id'=>11001,'fecha_apertura'=>'2026-12-30 12:00:00','monto_apertura'=>'0.00','estado'=>'abierta']);
    $provider=\App\Models\Proveedor::create(['name'=>LabW11::RUN.' synthetic supplier','notes'=>LabW11::RUN,'credit_days'=>30,'is_active'=>true]);
    app(\App\Http\Controllers\InventarioController::class)->store(\Illuminate\Http\Request::create('/inventario','POST',[
        'codigo'=>LabW11::RUN,'producto'=>LabW11::RUN.' synthetic nonfractional product','type'=>'producto_venta','precio_c'=>'100.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
    ]));
    $q=$observer->prepare('SELECT * FROM items WHERE codigo=?'); $q->execute([LabW11::RUN]); $empty=$q->fetch(PDO::FETCH_ASSOC);
    if (!$empty||(int)$empty['existencia_actual']!==0||$empty['current_volume']!=='0.00') { throw new RuntimeException('Article not initially empty'); } $item=(int)$empty['id'];
    $purchase=static function(string $label,string $date,string $cost)use($provider,$item):\App\Models\FacturaCompra {
        return app(\App\Services\CompraService::class)->registrarFactura([
            'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>LabW11::RUN.'-'.$label,'fecha_factura'=>$date,'requiere_aprobacion'=>false,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW11::RUN.' synthetic valuation origin',
            'articulos'=>[['id'=>$item,'cantidad'=>5,'costo'=>$cost,'impuesto_porcentaje'=>0,'lote'=>LabW11::RUN.'-LOT-'.$label,'fecha_vencimiento'=>'2027-12-31']],
        ],11001);
    };
    $stage='initial_real_purchase'; $initial=$purchase('INITIAL','2026-12-30','20.000000'); $afterInitial=LabW11::snapshot($observer);
    if ((int)LabW11::row($observer,'items',$item)['existencia_actual']!==5||LabW11::inventoryGL($observer)-$globalBaseline!==10000) { throw new RuntimeException('Initial purchase state rejected'); }
    $stage='real_sale'; \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-30 13:00:00','America/Managua'));
    $response=app(\App\Http\Controllers\VentaController::class)->store(\Illuminate\Http\Request::create('/ventas','POST',[
        'cart'=>[['id'=>$item,'type'=>'producto','quantity'=>2,'precio_c'=>'100.00']],'discount'=>'0.00','action'=>'pagar',
        'payments'=>[['metodo'=>'efectivo','moneda'=>'nio','monto'=>'200.00','tasa'=>'1.000000']],
    ],[],[],['HTTP_ACCEPT'=>'application/json'])); $body=$response->getData(true);
    if ($response->getStatusCode()!==201||!isset($body['sale_id'])||isset($body['pendiente_aprobacion'])) { throw new RuntimeException('Real sale did not commit'); } $sale=(int)$body['sale_id']; $afterSale=LabW11::snapshot($observer);
    if ((int)LabW11::row($observer,'items',$item)['existencia_actual']!==3||LabW11::inventoryGL($observer)-$globalBaseline!==6000) { throw new RuntimeException('Sale physical/accounting state rejected'); }
    $stage='later_real_purchase'; \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-31 12:00:00','America/Managua'));
    $later=$purchase('LATER','2026-12-31','50.000000'); $snapshot=LabW11::snapshot($observer); $stock=LabW11::row($observer,'items',$item); $ledger=LabW11::rows($snapshot,'stock_ledger_entries','item_id',$item); $lots=LabW11::rows($snapshot,'lotes','item_id',$item);
    if ((int)$stock['existencia_actual']!==8||$stock['costo_promedio']!=='38.750000'||count($ledger)!==3||$ledger[2]['saldo_valor']!=='310.00'||LabW11::inventoryGL($observer)-$globalBaseline!==31000) { throw new RuntimeException('Before-cancellation values differ from sealed hypothesis'); }
    $originals=array_values(array_filter($snapshot['asientos_contables'],static fn($r)=>(int)$r['referencia_id']===$sale&&in_array($r['modulo_origen'],['ventas','inventario'],true)&&!str_starts_with($r['numero_asiento'],'REV-')));
    $entryIds=[(int)$initial->asiento_contable_id,(int)$later->asiento_contable_id]; $journals=[];
    foreach ($originals as $e) { $entryIds[]=(int)$e['id']; $journals[]=['entry'=>$e,'lines'=>LabW05::journal($observer,(int)$e['id'])]; }
    if (count($originals)!==2||LabW11::inventoryGL($observer,$entryIds)!==31000) { throw new RuntimeException('Attributed inventory GL does not reconcile before cancellation'); }
    if ($connection->transactionLevel()!==0||$runtime->inTransaction()) { throw new RuntimeException('Preparation left transaction open'); }
    if ((int)$observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn()!==0) { throw new RuntimeException('Unexpected persistent PIN'); }
    LabW11::historical($observer);
    echo json_encode(['status'=>'prepared_before_cancellation','run'=>LabW11::RUN,'expectations_sha256'=>$planHash,'expectations'=>$plan,'supervisor'=>11001,'provider'=>$provider->id,'item'=>$item,'sale'=>$sale,'initial_invoice'=>$initial->id,'later_invoice'=>$later->id,'entry_ids_before_cancellation'=>$entryIds,'original_sale_journals'=>$journals,'empty_article'=>$empty,'global_inventory_GL_baseline_cents'=>$globalBaseline,'attributed_inventory_GL_before_cents'=>LabW11::inventoryGL($observer,$entryIds),'before_item'=>$stock,'before_lots'=>$lots,'before_ledger'=>$ledger,'snapshot_after_initial'=>$afterInitial,'snapshot_after_sale'=>$afterSale,'snapshot'=>$snapshot,'historical_unchanged'=>true,'DDL_executed'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()]; if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w11-prepare-failure.json',json_encode($safe,JSON_PRETTY_PRINT)); echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
