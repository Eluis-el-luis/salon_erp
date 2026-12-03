<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w06.php';
$stage='identity'; $checks=[]; $milestones=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W06-0001.json')) { throw new RuntimeException('Integration replay refused'); }
    $resume=file_exists(LabIdentity::ROOT.'/evidence/w06-integration-started.json'); $previousFailure=null;
    if ($resume) {
        $previousFailure=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w06-integration-failure.json'),true,512,JSON_THROW_ON_ERROR);
        if ($previousFailure['stage']!=='retained_sale'||($previousFailure['reason']??'')!=='Assertion: retained_original_payment_payload'||$previousFailure['assertions_completed']!==26) { throw new RuntimeException('Unreviewed previous attempt; replay forbidden'); }
    }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW06::tables()); LabW06::historical($observer);
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w06-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $current=LabW06::snapshot($observer);
    if (!$resume) { $assert($current===$prepared['snapshot'],'prepared_full_baseline_preserved'); }
    else {
        $assert(count($current['sales'])===2&&count($current['sale_details'])===2&&count($current['pagos'])===1&&array_column($current['sales'],'status')===['pagada','pendiente_aprobacion'],'reviewed_resume_two_documents_no_replay');
        foreach (array_diff(LabW06::tables(),['sales','sale_details','pagos','items','lotes','stock_ledger_entries','asientos_contables','detalle_asientos','notifications']) as $t) { $assert($current[$t]===$prepared['snapshot'][$t],'resume_prepared_values_preserved_'.$t); }
    }
    [$connection]=labW06Application($runtime,6002,'integration'); $item=(int)$prepared['item'];
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction()&&$connection->transactionLevel()===0,'no_outer_test_transaction');
    $writerId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($writerId!==$observerId,'independent_observer_pdo');
    $assert(!\App\Services\CapturaConsumoService::activa()&&config('salon.shared_services.enabled')===false&&config('salon.shared_services.sql_verified')===false,'h03_h06_gates_closed');
    $assert(array_keys(config('database.connections'))===['lab']&&$connection->getPdo()===$runtime&&$connection->getReadPdo()===$runtime,'single_fixed_laravel_connection');
    $blocked=false; try { app('db')->connection('mysql'); } catch (RuntimeException $e) { $blocked=true; }
    $assert($blocked,'alternative_connection_rejected');
    if (!$resume) { file_put_contents(LabIdentity::ROOT.'/evidence/w06-integration-started.json',json_encode(['run'=>LabW06::RUN,'writer'=>$writerId,'observer'=>$observerId],JSON_PRETTY_PRINT)); }
    $saleCheck=static function(int $id,int $qty,string $discount,string $net,int $stock)use($observer,$item,$assert):array {
        $s=LabW06::snapshot($observer); $v=LabW06::row($observer,'sales',$id); $prefix='sale_'.$id.'_';
        $gross=number_format($qty*100,2,'.',''); $cost=number_format($qty*20,2,'.','');
        $assert($v['status']==='pagada'&&$v['subtotal']===$gross&&$v['discount']===$discount&&$v['total']===$net,$prefix.'state_gross_discount_net');
        $assert($v['client_id']===null&&$v['appointment_id']===null&&$v['currency']==='nio'&&$v['exchange_rate']==='1.00'&&$v['payment_method']==='efectivo',$prefix.'anonymous_nio_cash_no_cxc');
        $d=LabW06::rows($s,'sale_details','sale_id',$id);
        $assert(count($d)===1&&(int)$d[0]['item_id']===$item&&(int)$d[0]['quantity']===$qty&&$d[0]['unit_price']==='100.00',$prefix.'one_exact_frozen_detail');
        $assert($d[0]['service_id']===null&&$d[0]['service_variant_id']===null&&$d[0]['stylist_id']===null,$prefix.'no_service_variant_commission');
        $p=LabW06::rows($s,'pagos','venta_id',$id);
        $assert(count($p)===1&&$p[0]['monto']===$net&&$p[0]['valor_nio']===$net&&$p[0]['tasa']==='1.000000'&&$p[0]['tipo']==='pago'&&$p[0]['moneda']==='nio'&&$p[0]['metodo']==='efectivo',$prefix.'one_exact_payment_no_change');
        $a=LabW06::row($observer,'items',$item);
        $assert((int)$a['existencia_actual']===$stock&&$a['current_volume']==='0.00'&&$a['costo_promedio']==='20.000000'&&$a['precio_c']==='100.00',$prefix.'stock_cost_price_separate');
        $lots=LabW06::rows($s,'lotes','item_id',$item);
        $assert(count($lots)===1&&$lots[0]['cantidad_entrada']==='20.0000'&&$lots[0]['cantidad_disponible']===number_format($stock,4,'.','')&&$lots[0]['costo_unitario']==='20.000000',$prefix.'fifo_original_lot_depleted_exactly');
        $ledger=array_values(array_filter($s['stock_ledger_entries'],static fn($r)=>$r['origen']==='venta'&&$r['referencia_tipo']==='venta'&&(int)$r['referencia_id']===$id));
        $assert(count($ledger)===1&&(int)$ledger[0]['item_id']===$item&&$ledger[0]['movimiento']==='salida'&&$ledger[0]['cantidad']===number_format(-$qty,4,'.',''),$prefix.'one_documented_ledger_exit');
        $assert($ledger[0]['valor']==='-'.$cost&&$ledger[0]['costo_unitario']==='20.000000'&&$ledger[0]['saldo_cantidad']===number_format($stock,4,'.','')&&$ledger[0]['saldo_valor']===number_format($stock*20,2,'.','')&&$ledger[0]['costo_promedio']==='20.000000',$prefix.'ledger_cost_and_running_value');
        $entries=array_values(array_filter($s['asientos_contables'],static fn($r)=>(int)$r['referencia_id']===$id&&in_array($r['modulo_origen'],['ventas','inventario'],true)));
        $assert(count($entries)===2,$prefix.'exactly_two_journals'); $journals=[];
        foreach (['ING-'=>['modulo'=>'ventas','lines'=>[['codigo'=>'1.1.1','debe'=>$net,'haber'=>'0.00'],['codigo'=>'4.4','debe'=>'0.00','haber'=>$gross],['codigo'=>'4.5','debe'=>$discount,'haber'=>'0.00']]],'CMV-'=>['modulo'=>'inventario','lines'=>[['codigo'=>'1.1.4','debe'=>'0.00','haber'=>$cost],['codigo'=>'5.1','debe'=>$cost,'haber'=>'0.00']]]] as $num=>$expected) {
            $number=$num.str_pad((string)$id,5,'0',STR_PAD_LEFT); $found=array_values(array_filter($entries,static fn($r)=>$r['numero_asiento']===$number));
            $assert(count($found)===1&&$found[0]['modulo_origen']===$expected['modulo']&&$found[0]['estado']==='contabilizado',$prefix.$num.'identity');
            $lines=LabW05::journal($observer,(int)$found[0]['id']);
            $assert($lines===$expected['lines'],$prefix.$num.'exact_accounts_and_amounts');
            $debit=0; $credit=0; foreach ($lines as $line) { $debit+=(int)round((float)$line['debe']*100); $credit+=(int)round((float)$line['haber']*100); }
            $assert($debit===$credit,$prefix.$num.'balanced_exact_cents');
            $journals[]=['entry'=>$found[0],'lines'=>$lines];
        }
        return ['sale'=>$v,'details'=>$d,'payment'=>$p,'item'=>$a,'lots'=>$lots,'ledger'=>$ledger,'journals'=>$journals];
    };
    $stage='ordinary_discounted_sale'; $request=labW06Request($item,2,'20.00','180.00');
    if (!$resume) {
        $response=app(\App\Http\Controllers\VentaController::class)->store($request); $payload=$response->getData(true);
        $assert($response->getStatusCode()===201&&isset($payload['sale_id'])&&!isset($payload['pendiente_aprobacion']),'ordinary_controller_created');
    } else { $payload=$previousFailure['milestones']['ordinary']['response']; $assert(isset($payload['sale_id'])&&!isset($payload['pendiente_aprobacion']),'ordinary_original_controller_result_preserved'); }
    $ordinaryId=(int)$payload['sale_id'];
    $milestones['ordinary']=['request'=>$request->all(),'request_sha256'=>hash('sha256',json_encode($request->all(),JSON_THROW_ON_ERROR)),'response'=>$payload,'observed'=>$saleCheck($ordinaryId,2,'20.00','180.00',18)];
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'ordinary_committed_level_zero');
    $stage='retained_sale'; labW06Actor($runtime,6001); $before=LabW06::snapshot($observer);
    $request=labW06Request($item,3,'30.00','270.00',['requiere_aprobacion'=>true]);
    if (!$resume) {
        $response=app(\App\Http\Controllers\VentaController::class)->store($request); $payload=$response->getData(true);
        $assert($response->getStatusCode()===201&&($payload['pendiente_aprobacion']??false)===true,'retained_controller_created');
    } else {
        $payload=['sale_id'=>(int)$current['sales'][1]['id']];
        $assert($previousFailure['assertions_completed']===26,'retained_creation_previously_passed_before_json_assertion');
    }
    $heldId=(int)$payload['sale_id']; $held=LabW06::row($observer,'sales',$heldId); $after=LabW06::snapshot($observer);
    $assert($held['status']==='pendiente_aprobacion'&&$held['subtotal']==='300.00'&&$held['discount']==='30.00'&&$held['total']==='270.00','retained_document_totals');
    $saved=json_decode($held['payload_aprobacion'],true,512,JSON_THROW_ON_ERROR);
    $savedPayment=$saved['payments'][0]??[]; $sentPayment=$request->input('payments')[0];
    $assert(count($saved['payments'])===1&&count($savedPayment)===4&&array_map(static fn($k)=>$savedPayment[$k]??null,['metodo','moneda','monto','tasa'])===array_map(static fn($k)=>$sentPayment[$k],['metodo','moneda','monto','tasa'])&&array_key_exists('change_currency',$saved),'retained_original_payment_payload');
    $heldDetails=LabW06::rows($after,'sale_details','sale_id',$heldId);
    $assert(count($heldDetails)===1&&(int)$heldDetails[0]['quantity']===3&&$heldDetails[0]['unit_price']==='100.00','retained_frozen_detail');
    if ($resume) {
        $ordinary=$milestones['ordinary']['observed']; $prior=$prepared['snapshot'];
        foreach ($prior['items'] as &$r) { if ((int)$r['id']===$item) { $r=$ordinary['item']; } } unset($r);
        foreach ($prior['lotes'] as &$r) { if ((int)$r['item_id']===$item) { $r=$ordinary['lots'][0]; } } unset($r);
        $prior['stock_ledger_entries']=array_merge($prior['stock_ledger_entries'],$ordinary['ledger']);
        $prior['pagos']=$ordinary['payment'];
        $prior['asientos_contables']=array_merge($prior['asientos_contables'],array_column($ordinary['journals'],'entry'));
        foreach (['items','lotes','stock_ledger_entries','pagos','asientos_contables','cuentas_por_pagar','periodos_contables'] as $t) { $assert($after[$t]===$prior[$t],'retained_no_early_effect_'.$t); }
        $newLines=array_values(array_filter($after['detalle_asientos'],static fn($r)=>!in_array($r['id'],array_column($prepared['snapshot']['detalle_asientos'],'id'),true)));
        $ordinaryEntryIds=array_column(array_column($ordinary['journals'],'entry'),'id');
        $assert(count($newLines)===5&&count(array_filter($newLines,static fn($r)=>in_array($r['asiento_id'],$ordinaryEntryIds,true)))===5,'retained_no_early_effect_detalle_asientos');
    } else { foreach (['items','lotes','stock_ledger_entries','pagos','asientos_contables','detalle_asientos','cuentas_por_pagar','periodos_contables'] as $t) { $assert($after[$t]===$before[$t],'retained_no_early_effect_'.$t); } }
    $notes=array_values(array_filter($after['notifications'],static fn($r)=>(int)(json_decode($r['data'],true)['sale_id']??0)===$heldId));
    $assert(count($notes)===1&&(int)$notes[0]['user_id']===6002&&(int)$notes[0]['read']===0,'retained_real_supervisor_notification');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'retained_document_committed');
    $milestones['retained']=['request'=>$request->all(),'sale'=>$held,'details'=>$heldDetails,'notification'=>$notes,'physical_payment_accounting_unchanged'=>true];
    $stage='real_approval'; labW06Actor($runtime,6002);
    $approved=app(\App\Services\AprobacionService::class)->aprobarVenta($heldId,6002);
    $assert($approved->status==='pagada','approval_returned_paid_document');
    $milestones['approved']=$saleCheck($heldId,3,'30.00','270.00',15);
    $v=$milestones['approved']['sale'];
    $assert((int)$v['aprobada_por']===6002&&$v['aprobada_at']!==null&&$v['payload_aprobacion']===null,'approval_audit_and_payload_consumed');
    $afterApproval=LabW06::snapshot($observer); $notes=LabW06::rows($afterApproval,'notifications','user_id',6001);
    $assert(count($notes)===1&&$notes[0]['type']===\App\Services\NotificationService::TYPE_VENTA_APROBADA,'approval_cashier_notification_real');
    $supervisorNotes=LabW06::rows($afterApproval,'notifications','user_id',6002);
    $assert(count($supervisorNotes)===1&&(int)$supervisorNotes[0]['read']===1&&$supervisorNotes[0]['read_at']!==null,'pending_notification_marked_read');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'approval_committed_level_zero');
    $stage='reapproval'; $rejected=false; $rejection=null;
    try { app(\App\Services\AprobacionService::class)->aprobarVenta($heldId,6002); }
    catch (\App\Exceptions\ContabilidadException $e) { $rejected=true; $rejection=$e->getMessage(); }
    $assert($rejected,'reapproval_domain_rejection');
    $assert(LabW06::snapshot($observer)===$afterApproval,'reapproval_no_second_effect_any_table');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'reapproval_rolled_back_level_zero');
    $milestones['reapproval']=['rejected'=>true,'message'=>$rejection,'all_rows_unchanged'=>true];
    $stage='draft_quote'; $before=LabW06::snapshot($observer);
    $response=app(\App\Http\Controllers\VentaController::class)->store(labW06Request($item,1,'0.00','100.00',['action'=>'cotizar'])); $payload=$response->getData(true);
    $assert($response->getStatusCode()===201&&isset($payload['sale_id']),'quote_controller_created');
    $quote=LabW06::row($observer,'sales',(int)$payload['sale_id']); $after=LabW06::snapshot($observer);
    $assert($quote['status']==='borrador'&&$quote['subtotal']==='100.00'&&$quote['discount']==='0.00'&&$quote['total']==='100.00','quote_is_separate_unapplied_document');
    foreach (array_diff(LabW06::tables(),['sales','sale_details']) as $t) { $assert($after[$t]===$before[$t],'quote_no_effect_'.$t); }
    $milestones['quote']=['sale'=>$quote,'details'=>LabW06::rows($after,'sale_details','sale_id',(int)$quote['id']),'other_tables_unchanged'=>true];
    $stage='invalid_discount_and_price';
    foreach (['discount_over_gross'=>labW06Request($item,2,'201.00','1.00'),'tampered_price'=>labW06Request($item,2,'20.00','180.00',['cart'=>[['id'=>$item,'type'=>'producto','quantity'=>2,'precio_c'=>'99.00']]])] as $label=>$request) {
        $before=LabW06::snapshot($observer); $response=app(\App\Http\Controllers\VentaController::class)->store($request);
        $assert($response->getStatusCode()===422,$label.'_rejected_422');
        $assert(LabW06::snapshot($observer)===$before,$label.'_no_partial_effect_any_table');
        $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),$label.'_zero_transaction_level');
        $milestones[$label]=['request'=>$request->all(),'status'=>$response->getStatusCode(),'response'=>$response->getData(true),'all_rows_unchanged'=>true];
    }
    $stage='post_write_rollback'; $before=LabW06::snapshot($observer); $armed=true; $checkpoint=[];
    $connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class,static function($event)use(&$armed,&$checkpoint,$connection,$runtime,$observer,$before,$item):void {
        if (!$armed||$event->connection!==$connection||$connection->transactionLevel()!==1) { return; }
        $armed=false; $writer=LabW06::snapshot($runtime);
        $newSales=array_values(array_filter($writer['sales'],static fn($r)=>!in_array($r['id'],array_column($before['sales'],'id'),true)));
        $newId=(int)($newSales[0]['id']??0); $journals=[];
        foreach ($writer['asientos_contables'] as $entry) {
            if (in_array($entry['numero_asiento'],['ING-'.str_pad((string)$newId,5,'0',STR_PAD_LEFT),'CMV-'.str_pad((string)$newId,5,'0',STR_PAD_LEFT)],true)) {
                $journals[]=['entry'=>$entry,'lines'=>LabW05::journal($runtime,(int)$entry['id'])];
            }
        }
        $checkpoint=['reached'=>true,'point'=>'outer_transaction_committing_after_ING_CMV_validation','transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'writer_snapshot'=>$writer,'journals'=>$journals,'new_sales'=>$newSales,'writer_item'=>LabW06::row($runtime,'items',$item),'observer_unchanged'=>LabW06::snapshot($observer)===$before];
        throw new \Error('LAB_W06_POST_STOCK_PAYMENT_ING_CMV_SENTINEL');
    });
    $response=app(\App\Http\Controllers\VentaController::class)->store(labW06Request($item,2,'20.00','180.00')); $armed=false;
    $assert($response->getStatusCode()===500&&($checkpoint['reached']??false),'post_write_sentinel_real_controller_failure');
    $assert($checkpoint['transaction_level']===1&&$checkpoint['pdo_in_transaction'],'sentinel_before_outer_commit_inside_real_transaction');
    $assert(count($checkpoint['new_sales'])===1,'writer_saw_inserted_sale'); $failedId=(int)$checkpoint['new_sales'][0]['id']; $ws=$checkpoint['writer_snapshot'];
    $assert(count(LabW06::rows($ws,'sale_details','sale_id',$failedId))===1,'writer_saw_inserted_detail');
    $assert((int)$checkpoint['writer_item']['existencia_actual']===13,'writer_saw_physical_stock_13');
    $lots=LabW06::rows($ws,'lotes','item_id',$item); $assert(count($lots)===1&&$lots[0]['cantidad_disponible']==='13.0000','writer_saw_lot_13');
    $moves=array_values(array_filter($ws['stock_ledger_entries'],static fn($r)=>$r['referencia_tipo']==='venta'&&(int)$r['referencia_id']===$failedId));
    $assert(count($moves)===1&&$moves[0]['valor']==='-40.00'&&$moves[0]['saldo_valor']==='260.00','writer_saw_ledger_exit_40');
    $payments=LabW06::rows($ws,'pagos','venta_id',$failedId); $assert(count($payments)===1&&$payments[0]['valor_nio']==='180.00','writer_saw_payment_180');
    $entries=array_values(array_filter($ws['asientos_contables'],static fn($r)=>in_array($r['numero_asiento'],['ING-'.str_pad((string)$failedId,5,'0',STR_PAD_LEFT),'CMV-'.str_pad((string)$failedId,5,'0',STR_PAD_LEFT)],true)));
    $assert(count($entries)===2,'writer_saw_ING_and_CMV'); $lineCount=0; $journalEvidence=[];
    foreach ($checkpoint['journals'] as $journal) { $e=$journal['entry']; $lines=$journal['lines']; $lineCount+=count($lines); $d=0; $h=0; foreach ($lines as $line) { $d+=(int)round((float)$line['debe']*100); $h+=(int)round((float)$line['haber']*100); } $assert($d===$h,'rollback_writer_'.$e['numero_asiento'].'_balanced'); $journalEvidence[]=$journal; }
    // Evaluate evidence captured inside the writer before the actual rollback.
    $assert($lineCount===5,'writer_saw_all_five_accounting_lines');
    $assert($checkpoint['observer_unchanged'],'observer_did_not_see_uncommitted_writes');
    $assert(LabW06::snapshot($observer)===$before,'rollback_all_26_table_snapshots_restored');
    $assert(LabW06::snapshot($runtime)===$before,'writer_after_rollback_matches_observer');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'rollback_final_level_zero');
    $milestones['rollback']=['checkpoint'=>$checkpoint,'journals'=>$journalEvidence,'response_status'=>$response->getStatusCode(),'rolled_back_all_rows'=>true];
    $stage='final_integrity'; $final=LabW06::snapshot($observer);
    $assert(LabW06::historical($observer),'w01_w05_original_values_and_evidence_preserved');
    $assert($final['cuentas_por_pagar']===$prepared['snapshot']['cuentas_por_pagar']&&$final['purchase_invoices']===$prepared['snapshot']['purchase_invoices']&&$final['purchase_invoice_lines']===$prepared['snapshot']['purchase_invoice_lines'],'sales_do_not_modify_purchase_obligations');
    $assert(count($final['sales'])===3&&count($final['sale_details'])===3&&count($final['pagos'])===2,'only_two_paid_sales_and_one_quote');
    $assert(count($final['asientos_contables'])===count($prepared['snapshot']['asientos_contables'])+4&&count($final['detalle_asientos'])===count($prepared['snapshot']['detalle_asientos'])+10,'only_four_complete_sales_journals');
    $assert($final['clients']===[]&&$final['services']===[]&&$final['service_variants']===[]&&$final['appointments']===[],'technical_fk_anchors_empty');
    $assert((int)LabW06::row($observer,'items',$item)['existencia_actual']===15,'final_stock_15');
    $ledger=LabW06::rows($final,'stock_ledger_entries','item_id',$item); $assert(count($ledger)===3&&array_column($ledger,'valor')===['400.00','-40.00','-60.00'],'only_purchase_and_two_sale_movements');
    $assert(end($ledger)['saldo_valor']==='300.00','final_valued_stock_300');
    $assert(LabIdentity::verify($runtime,'lab_w01_runtime')['account']==='lab_w01_runtime@127.0.0.1'&&LabIdentity::verify($observer,'lab_w01_observer')['account']==='lab_w01_observer@127.0.0.1','final_identity_and_exact_grants');
    echo json_encode(['status'=>'passed','run'=>LabW06::RUN,'assertions'=>count($checks),'failed_assertions'=>0,'checks'=>$checks,'connections'=>['writer'=>$writerId,'observer'=>$observerId],'reviewed_resume'=>$resume,'previous_harness_failure'=>$previousFailure?array_intersect_key($previousFailure,array_flip(['stage','reason','assertions_completed'])):null,'milestones'=>$milestones,'final_snapshot'=>$final,'historical_unchanged'=>true,'transaction_level'=>$connection->transactionLevel(),'http_kernel_exercised'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'milestones'=>$milestones];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w06-integration-failure.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
