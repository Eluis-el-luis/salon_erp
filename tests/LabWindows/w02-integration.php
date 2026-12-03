<?php
// LAB-W02 selected integration; never included by a support/bootstrap file.
declare(strict_types=1);
$stage='bootstrap'; $checks=[]; $milestones=[];
try {
    require __DIR__.'/bootstrap-w02.php';
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $keys=array_keys($input); sort($keys);
    if ($keys!==['observer','runtime']) { throw new RuntimeException('Only runtime/observer accepted'); }
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW02::tables()); $h01=LabW02::original($observer);
    $initial=LabW02::snapshot($observer);
    $assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
    $runtimeId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($runtimeId!==$observerId,'independent_connection_ids');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction(),'no_outer_transaction');
    $assert((int)$runtime->query('SELECT @@autocommit')->fetchColumn()===1&&(int)$observer->query('SELECT @@autocommit')->fetchColumn()===1,'both_autocommit');
    foreach (['purchase_invoices','lotes','stock_ledger_entries','asientos_contables','mermas','cuentas_contables','monedas','users'] as $table) {
        $assert($initial[$table]===[],'clean_w02_start_'.$table);
    }
    $run='LAB-W02-0001'; $actor=2001;
    [$connection,$session]=labW02Application($runtime,$actor);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-02 12:00:00','America/Managua'));
    $assert(!\App\Services\CapturaConsumoService::activa(),'h03_gate_closed');
    $assert(config('salon.shared_services.enabled')===false&&config('salon.shared_services.sql_verified')===false,'h06_gate_closed');
    $stage='fixtures';
    $runtime->exec('INSERT INTO users(id) VALUES (2001)');
    \App\Models\Proveedor::create(['name'=>$run.' synthetic supplier','credit_days'=>30,'is_active'=>true,'notes'=>$run]);
    $provider=(int)$runtime->lastInsertId();
    $runtime->exec("INSERT INTO monedas(codigo,nombre,es_base) VALUES ('NIO','Cordoba sintetico LAB-W02',1)");
    $accounts=[
        ['1','ACTIVO','activo','deudora',null,1,false],
        ['1.1','Activo Corriente','activo','deudora','1',2,false],
        ['1.1.4','Inventario de Productos','activo','deudora','1.1',3,true],
        ['2','PASIVO','pasivo','acreedora',null,1,false],
        ['2.1','Pasivo Corriente','pasivo','acreedora','2',2,false],
        ['2.1.1','Cuentas por Pagar Proveedores','pasivo','acreedora','2.1',3,true],
        ['6','Gastos Operativos','gasto','deudora',null,1,false],
        ['6.8','Mermas y Desperdicios de Inventario','gasto','deudora','6',2,true],
    ];
    $accountIds=[];
    foreach ($accounts as [$code,$name,$type,$nature,$parent,$level,$postable]) {
        $account=\App\Models\CuentaContable::create(['codigo'=>$code,'nombre'=>$name,'tipo'=>$type,'naturaleza'=>$nature,'cuenta_padre_id'=>$parent?$accountIds[$parent]:null,'nivel'=>$level,'permite_movimiento'=>$postable,'activa'=>true,'is_system_account'=>true]);
        $accountIds[$code]=$account->id;
    }
    $response=(new \App\Http\Controllers\InventarioController)->store(\Illuminate\Http\Request::create('/inventario','POST',[
        'codigo'=>$run.'-UNITS','producto'=>$run.' synthetic resale units','type'=>'producto_venta','precio_c'=>'99.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider,
    ]));
    $itemId=(int)$observer->query("SELECT id FROM items WHERE codigo='LAB-W02-0001-UNITS'")->fetchColumn();
    $assert($response->getStatusCode()===200&&$itemId>1,'real_catalogue_creation');
    $one=static function(PDO $db,string $table,int $id):array {
        $s=$db->prepare("SELECT * FROM `$table` WHERE id=?"); $s->execute([$id]); $r=$s->fetch(PDO::FETCH_ASSOC); if (!$r) { throw new RuntimeException('Expected row absent'); } return $r;
    };
    $assert((int)$one($observer,'items',$itemId)['existencia_actual']===0,'new_item_starts_empty');
    $fixtureBaseline=LabW02::snapshot($observer);
    $data=[
        'provider_id'=>$provider,'condicion_pago'=>'credito','numero_documento'=>$run.'-PURCHASE','fecha_factura'=>'2026-12-02','descuento'=>0,'gastos_envio'=>0,'requiere_aprobacion'=>true,'notas'=>$run.' synthetic documented purchase',
        'articulos'=>[['id'=>$itemId,'cantidad'=>10,'costo'=>'20.000000','impuesto_porcentaje'=>0,'lote'=>$run.'-LOT','fecha_vencimiento'=>'2027-12-02']],
    ];
    $stage='pending_purchase';
    $purchase=(new \App\Services\CompraService)->registrarFactura($data,$actor);
    $pending=LabW02::snapshot($observer);
    $assert($one($observer,'purchase_invoices',$purchase->id)['estado']==='pendiente_aprobacion','pending_document_persisted');
    $assert(count($pending['purchase_invoice_lines'])===1,'pending_document_line_persisted');
    foreach (['items','lotes','stock_ledger_entries','cuentas_por_pagar','asientos_contables','detalle_asientos','periodos_contables'] as $table) { $assert($pending[$table]===$fixtureBaseline[$table],'no_pending_effect_'.$table); }
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'pending_committed');
    $milestones['pending']=$pending;
    $stage='purchase_approval';
    $approved=(new \App\Services\AprobacionService)->aprobarCompra($purchase->id,$actor);
    $afterBuy=LabW02::snapshot($observer);
    $document=$one($observer,'purchase_invoices',$purchase->id);
    $item=$one($observer,'items',$itemId);
    $lot=$afterBuy['lotes'][0]; $ledger=$afterBuy['stock_ledger_entries'][0];
    $ap=$afterBuy['cuentas_por_pagar'][0]; $entry=$afterBuy['asientos_contables'][0];
    $assert($approved->estado==='registrada'&&$document['estado']==='registrada','approved_state_persisted');
    $assert((int)$document['aprobada_por']===$actor&&$document['aprobada_at']!==null,'approver_trace');
    $assert($document['subtotal']==='200.00'&&$document['total']==='200.00'&&$document['impuestos']==='0.00','purchase_total_200');
    $assert((int)$item['existencia_actual']===10&&$item['current_volume']==='0.00','stock_10_no_open_volume');
    $assert($item['costo_promedio']==='20.000000'&&$item['precio_c']==='99.00','cost_20_distinct_from_sale_price');
    $assert(count($afterBuy['lotes'])===1&&$lot['cantidad_entrada']==='10.0000'&&$lot['cantidad_disponible']==='10.0000'&&$lot['costo_unitario']==='20.000000','one_lot_10_at_20');
    $line=$afterBuy['purchase_invoice_lines'][0];
    $assert((int)$lot['purchase_invoice_line_id']===(int)$line['id']&&(int)$line['purchase_invoice_id']===$purchase->id,'lot_line_document_trace');
    $assert($line['costo_unitario_final']==='20.000000'&&$line['valor_neto']==='200.00','landed_cost_without_adjustments');
    $assert(count($afterBuy['stock_ledger_entries'])===1&&$ledger['origen']==='compra'&&$ledger['movimiento']==='entrada'&&$ledger['cantidad']==='10.0000','documented_ledger_entry');
    $assert($ledger['referencia_tipo']==='factura_compra'&&(int)$ledger['referencia_id']===$purchase->id&&(int)$ledger['usuario_id']===$actor,'ledger_purchase_actor_trace');
    $assert($ledger['valor']==='200.00'&&$ledger['saldo_cantidad']==='10.0000'&&$ledger['saldo_valor']==='200.00'&&$ledger['costo_promedio']==='20.000000','ledger_balance_10_value_200');
    $assert((int)$document['cuenta_por_pagar_id']===(int)$ap['id']&&(int)$ap['purchase_invoice_id']===$purchase->id&&$ap['saldo_pendiente']==='200.00'&&$ap['fecha_vencimiento']==='2027-01-01','ap_200_due_30_days');
    $assert((int)$document['asiento_contable_id']===(int)$entry['id']&&$entry['numero_asiento']==='COM-'.str_pad((string)$purchase->id,5,'0',STR_PAD_LEFT)&&(int)$entry['referencia_id']===$purchase->id,'journal_document_link');
    $assert(count($afterBuy['periodos_contables'])===1&&(int)$afterBuy['periodos_contables'][0]['generado_automaticamente']===1,'real_auto_open_period');
    $journal=static function(PDO $db,int $id):array {
        $s=$db->prepare('SELECT c.codigo,d.debe,d.haber,d.moneda_id FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id WHERE d.asiento_id=? ORDER BY c.codigo'); $s->execute([$id]); return $s->fetchAll(PDO::FETCH_ASSOC);
    };
    $buyLines=$journal($observer,(int)$entry['id']);
    $assert(count($buyLines)===2&&$buyLines[0]['codigo']==='1.1.4'&&$buyLines[0]['debe']==='200.00'&&$buyLines[0]['haber']==='0.00'&&$buyLines[1]['codigo']==='2.1.1'&&$buyLines[1]['haber']==='200.00'&&$buyLines[1]['debe']==='0.00','purchase_journal_exact_double_entry');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'purchase_committed_zero_level');
    $milestones['purchase']=$afterBuy;
    $stage='duplicate_approval'; $duplicateRejected=false;
    try { (new \App\Services\AprobacionService)->aprobarCompra($purchase->id,$actor); }
    catch (\Exception $e) { $duplicateRejected=str_contains($e->getMessage(),'no está pendiente'); }
    $assert($duplicateRejected,'second_approval_contract_rejects');
    $assert(LabW02::snapshot($observer)===$afterBuy,'no_duplicate_effects_all_tables');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'duplicate_no_transaction_left');

    // Sentinel AFTER actual SQL INSERTs, dispatched by the real Laravel connection.
    $armed=null; $lineCount=0; $hit=[]; $sentinelBaseline=[];
    $connection->listen(static function(\Illuminate\Database\Events\QueryExecuted $event)use(&$armed,&$lineCount,&$hit,&$sentinelBaseline,$runtime,$observer,$itemId,$connection,$one):void {
        if ($armed===null||!preg_match('/^insert into `detalle_asientos`/i',$event->sql)) { return; }
        $lineCount++;
        if ($lineCount!==2) { return; }
        $label=$armed; $armed=null;
        $hit[$label]=[
            'reached_after_two_journal_inserts'=>true,'transaction_level'=>$connection->transactionLevel(), 'runtime_in_transaction'=>$runtime->inTransaction(),
            'runtime_item'=>$one($runtime,'items',$itemId), 'runtime_snapshot'=>LabW02::snapshot($runtime),
            'observer_still_baseline'=>LabW02::snapshot($observer)===$sentinelBaseline,
        ];
        throw new RuntimeException('LAB_W02_SENTINEL_AFTER_JOURNAL_LINES');
    });
    $stage='purchase_rollback'; $sentinelBaseline=$afterBuy; $armed='purchase'; $lineCount=0;
    $failureData=$data; $failureData['requiere_aprobacion']=false; $failureData['numero_documento']=$run.'-ROLLBACK';
    $sentinelThrown=false;
    try { (new \App\Services\CompraService)->registrarFactura($failureData,$actor); }
    catch (RuntimeException $e) { $sentinelThrown=$e->getMessage()==='LAB_W02_SENTINEL_AFTER_JOURNAL_LINES'; }
    $assert($sentinelThrown&&isset($hit['purchase']),'purchase_post_write_sentinel_reached');
    $assert((int)$hit['purchase']['runtime_item']['existencia_actual']===20,'purchase_uncommitted_stock_20_observed_on_writer');
    $assert(count($hit['purchase']['runtime_snapshot']['purchase_invoices'])===2&&count($hit['purchase']['runtime_snapshot']['lotes'])===2&&count($hit['purchase']['runtime_snapshot']['stock_ledger_entries'])===2,'purchase_uncommitted_document_lot_ledger_existed');
    $assert(count($hit['purchase']['runtime_snapshot']['detalle_asientos'])===4&&count($hit['purchase']['runtime_snapshot']['cuentas_por_pagar'])===2,'purchase_uncommitted_ap_journal_existed');
    $assert($hit['purchase']['transaction_level']===2&&$hit['purchase']['runtime_in_transaction']&&$hit['purchase']['observer_still_baseline'],'purchase_sentinel_inside_nested_transaction_isolated');
    $assert(LabW02::snapshot($observer)===$afterBuy,'purchase_real_rollback_all_rows_original_documents_unchanged');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'purchase_failure_zero_transaction_level');

    $mermaRequest=static fn($quantity,$suffix)=>\Illuminate\Http\Request::create('/mermas','POST',['item_id'=>$itemId,'fecha'=>'2026-12-02','tipo'=>'unidad','cantidad'=>$quantity,'motivo'=>$run.' synthetic damage '.$suffix]);
    $stage='merma_success'; $session->forget('errors');
    $response=(new \App\Http\Controllers\MermaController)->store($mermaRequest(2,'two unusable units'));
    $afterMerma=LabW02::snapshot($observer);
    $assert($response->getStatusCode()===302&&$session->has('success')&&!$session->has('errors'),'real_merma_controller_success');
    $assert(count($afterMerma['mermas'])===1,'one_persisted_merma_document');
    $merma=$afterMerma['mermas'][0]; $out=$afterMerma['stock_ledger_entries'][1];
    $assert($merma['cantidad']==='2.0000'&&$merma['valor']==='40.00'&&(int)$merma['user_id']===$actor,'merma_2_value_40_actor');
    $assert((int)$one($observer,'items',$itemId)['existencia_actual']===8&&$one($observer,'items',$itemId)['costo_promedio']==='20.000000','merma_stock_8_cost_20');
    $assert($afterMerma['lotes'][0]['cantidad_disponible']==='8.0000'&&$afterMerma['lotes'][0]['cantidad_entrada']==='10.0000','fifo_lot_8_original_entry_10');
    $assert($out['origen']==='merma'&&$out['movimiento']==='salida'&&$out['referencia_tipo']==='merma'&&(int)$out['referencia_id']===(int)$merma['id'],'merma_ledger_origin_link');
    $assert($out['cantidad']==='-2.0000'&&$out['valor']==='-40.00'&&$out['costo_unitario']==='20.000000'&&$out['saldo_cantidad']==='8.0000'&&$out['saldo_valor']==='160.00','merma_cost_and_running_balance');
    $assert($afterMerma['stock_ledger_entries'][0]===$ledger,'purchase_ledger_immutable_after_merma');
    $mermaEntry=$afterMerma['asientos_contables'][1];
    $assert($mermaEntry['modulo_origen']==='mermas'&&(int)$mermaEntry['referencia_id']===(int)$merma['id'],'merma_journal_reference');
    $mermaLines=$journal($observer,(int)$mermaEntry['id']);
    $assert(count($mermaLines)===2&&$mermaLines[0]['codigo']==='1.1.4'&&$mermaLines[0]['haber']==='40.00'&&$mermaLines[0]['debe']==='0.00'&&$mermaLines[1]['codigo']==='6.8'&&$mermaLines[1]['debe']==='40.00'&&$mermaLines[1]['haber']==='0.00','merma_journal_exact_double_entry');
    $assert($afterMerma['purchase_invoices']===$afterBuy['purchase_invoices']&&$afterMerma['cuentas_por_pagar']===$afterBuy['cuentas_por_pagar'],'merma_preserves_purchase_and_ap');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'merma_committed_zero_level');
    $milestones['merma']=$afterMerma;
    $stage='merma_rollback'; $session->forget('errors'); $sentinelBaseline=$afterMerma; $armed='merma'; $lineCount=0;
    $response=(new \App\Http\Controllers\MermaController)->store($mermaRequest(1,'sentinel rollback'));
    $assert(isset($hit['merma'])&&$session->has('errors'),'merma_post_write_sentinel_caught_by_controller');
    $assert((int)$hit['merma']['runtime_item']['existencia_actual']===7&&count($hit['merma']['runtime_snapshot']['mermas'])===2&&count($hit['merma']['runtime_snapshot']['detalle_asientos'])===6,'merma_uncommitted_stock_document_journal_existed');
    $assert($hit['merma']['transaction_level']===2&&$hit['merma']['observer_still_baseline'],'merma_sentinel_nested_and_isolated');
    $assert(LabW02::snapshot($observer)===$afterMerma,'merma_real_rollback_all_rows_preserved');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'merma_failure_zero_transaction_level');
    $stage='excess_merma'; $session->forget('errors');
    $response=(new \App\Http\Controllers\MermaController)->store($mermaRequest(9,'exceeds eight units'));
    $assert($session->has('errors'),'excess_merma_rejected');
    $assert(LabW02::snapshot($observer)===$afterMerma,'excess_merma_no_orphans_no_negative_stock');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'excess_no_transaction_left');
    $assert(LabW02::original($observer)===$h01,'h01_original_still_identical');
    $stage='final_identity';
    $result=['status'=>'passed','run'=>$run,'assertions'=>count($checks),'checks'=>$checks,'scenarios'=>['pending_purchase','approved_purchase','duplicate_approval','purchase_post_write_rollback','merma','merma_post_write_rollback','excess_merma'], 'runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'connection_ids'=>['runtime'=>$runtimeId,'observer'=>$observerId],'h01_unchanged'=>true,'item_id'=>$itemId,'purchase_id'=>$purchase->id,'merma_id'=>$merma['id'],'purchase_journal'=>$buyLines,'merma_journal'=>$mermaLines,'milestones'=>$milestones,'rollback'=>$hit,'final_snapshot'=>LabW02::snapshot($observer),'foreign_keys_enforced'=>(int)$runtime->query('SELECT @@foreign_key_checks')->fetchColumn()===1];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'failed','stage'=>$stage,'code'=>(int)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks)];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    if (isset($connection)) { $safe['transaction_level']=$connection->transactionLevel(); }
    if (isset($runtime)) { $safe['pdo_in_transaction']=$runtime->inTransaction(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w02-safe-failure.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode($safe); exit(1);
}
