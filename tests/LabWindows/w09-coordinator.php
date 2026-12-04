<?php
declare(strict_types=1);
require __DIR__.'/W09Support.php';
$stage='identity'; $children=[]; $checks=[]; $results=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W09-0001.json')) { throw new RuntimeException('W09 replay refused'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR); $keys=array_keys($input); sort($keys);
    if ($keys!==['observer','runtime']) { throw new RuntimeException('Only limited credentials accepted'); }
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']);
    LabIdentity::tables($observer,LabW09::tables());
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w09-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $preflight=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w09-preflight.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW09::snapshot($observer)===$prepared['snapshot'],'complete_prepared_baseline_preserved');
    $assert(LabW09::historical($observer),'W01_W08_rows_preserved_before_races');
    $assert(LabW09::artifactHashes()===$preflight['artifact_hashes'],'W01_W08_evidence_hashes_preserved_before_races');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction(),'no_coordinator_outer_transaction');
    $monitorId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($monitorId!==$observerId,'observer_and_monitor_independent');
    $spawn=static function(string $scenario,string $role)use($input,&$children):array {
        $command=[PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1','-d','max_execution_time=45','-d','memory_limit=128M',__DIR__.'/w09-worker.php'];
        $p=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,null,['bypass_shell'=>true,'create_process_group'=>true,'create_new_console'=>false]);
        if (!is_resource($p)) { throw new RuntimeException('Own worker launch failed'); } $s=proc_get_status($p); $key=$scenario.'-'.$role;
        $children[$key]=['process'=>$p,'pipes'=>$pipes,'pid'=>$s['pid'],'exit'=>null];
        fwrite($pipes[0],json_encode(['runtime'=>$input['runtime'],'scenario'=>$scenario,'role'=>$role,'parent_pid'=>getmypid()],JSON_THROW_ON_ERROR)); fclose($pipes[0]);
        return ['pid'=>$s['pid'],'parent_pid'=>getmypid(),'script'=>__DIR__.'/w09-worker.php'];
    };
    $checkChildren=static function()use(&$children):void {
        foreach ($children as $key=>&$child) {
            if (!is_resource($child['process'])) { continue; } $s=proc_get_status($child['process']);
            if (!$s['running']&&$child['exit']===null) { $child['exit']=$s['exitcode']; }
            if (!$s['running']&&$child['exit']!==0) { throw new RuntimeException('Own worker exited unexpectedly: '.$key); }
        }
    };
    $until=static function(callable $condition,float $seconds=20)use($checkChildren):mixed {
        $deadline=microtime(true)+$seconds;
        do { clearstatcache(); $checkChildren(); if ($v=$condition()) { return $v; } usleep(10000); } while (microtime(true)<$deadline);
        throw new RuntimeException('Coordinator barrier timeout');
    };
    $saleCheck=static function(array $snapshot,array $case,string $role,int $saleId,int $runningStock,string $name)use($observer,$assert):array {
        $intent=$case['intents'][$role]; $qty=(int)$case['sale_quantity']; $gross=number_format($qty*100,2,'.',''); $cost=number_format($qty*20,2,'.',''); $discount=$intent['request']['discount']; $net=$intent['request']['payments'][0]['monto'];
        $sale=LabW09::row($observer,'sales',$saleId);
        $assert($sale['status']==='pagada'&&(int)$sale['cashier_id']===(int)$intent['actor']&&$sale['client_id']===null&&$sale['appointment_id']===null,$name.'_document_actor_paid_anonymous');
        $assert($sale['subtotal']===$gross&&$sale['discount']===$discount&&$sale['total']===$net&&$sale['currency']==='nio'&&$sale['payment_method']==='efectivo',$name.'_exact_commercial_totals');
        $details=LabW09::rows($snapshot,'sale_details','sale_id',$saleId);
        $assert(count($details)===1&&(int)$details[0]['item_id']===(int)$case['item']&&(int)$details[0]['quantity']===$qty&&$details[0]['unit_price']==='100.00'&&$details[0]['service_id']===null&&$details[0]['stylist_id']===null&&$details[0]['service_variant_id']===null,$name.'_one_exact_product_detail_no_services');
        $payments=LabW09::rows($snapshot,'pagos','venta_id',$saleId);
        $assert(count($payments)===1&&$payments[0]['monto']===$net&&$payments[0]['valor_nio']===$net&&$payments[0]['metodo']==='efectivo'&&$payments[0]['moneda']==='nio'&&$payments[0]['tasa']==='1.000000'&&$payments[0]['tipo']==='pago',$name.'_one_exact_payment_no_change');
        $moves=array_values(array_filter($snapshot['stock_ledger_entries'],static fn($r)=>$r['origen']==='venta'&&$r['referencia_tipo']==='venta'&&(int)$r['referencia_id']===$saleId));
        $assert(count($moves)===1&&(int)$moves[0]['item_id']===(int)$case['item']&&$moves[0]['cantidad']===number_format(-$qty,4,'.','')&&$moves[0]['valor']==='-'.$cost&&$moves[0]['movimiento']==='salida',$name.'_one_exact_ledger_exit');
        $assert($moves[0]['costo_unitario']==='20.000000'&&$moves[0]['costo_promedio']==='20.000000'&&$moves[0]['saldo_cantidad']===number_format($runningStock,4,'.','')&&$moves[0]['saldo_valor']===number_format($runningStock*20,2,'.','')&&(int)$moves[0]['usuario_id']===(int)$intent['actor'],$name.'_ledger_cost_running_balance_and_actor');
        $entries=array_values(array_filter($snapshot['asientos_contables'],static fn($r)=>in_array($r['modulo_origen'],['ventas','inventario'],true)&&(int)$r['referencia_id']===$saleId));
        $assert(count($entries)===2,$name.'_exactly_income_and_COGS_journals'); $journals=[];
        foreach (['ING-'=>'ventas','CMV-'=>'inventario'] as $prefix=>$module) {
            $number=$prefix.str_pad((string)$saleId,5,'0',STR_PAD_LEFT); $found=array_values(array_filter($entries,static fn($r)=>$r['numero_asiento']===$number));
            $assert(count($found)===1&&$found[0]['modulo_origen']===$module&&$found[0]['estado']==='contabilizado'&&(int)$found[0]['usuario_id']===(int)$intent['actor'],$name.'_'.$prefix.'origin_state_actor');
            $lines=LabW05::journal($observer,(int)$found[0]['id']);
            $expected=$prefix==='ING-'?[['codigo'=>'1.1.1','debe'=>$net,'haber'=>'0.00'],['codigo'=>'4.4','debe'=>'0.00','haber'=>$gross]]:[['codigo'=>'1.1.4','debe'=>'0.00','haber'=>$cost],['codigo'=>'5.1','debe'=>$cost,'haber'=>'0.00']];
            if ($prefix==='ING-'&&$discount!=='0.00') { $expected[]=['codigo'=>'4.5','debe'=>$discount,'haber'=>'0.00']; }
            $assert($lines===$expected,$name.'_'.$prefix.'exact_accounts_and_amounts');
            $d=0; $h=0; foreach ($lines as $line) { $d+=(int)round((float)$line['debe']*100); $h+=(int)round((float)$line['haber']*100); } $assert($d===$h,$name.'_'.$prefix.'balanced_exact_cents');
            $journals[]=['entry'=>$found[0],'lines'=>$lines];
        }
        return ['intent'=>$intent,'sale'=>$sale,'details'=>$details,'payment'=>$payments,'ledger'=>$moves,'journals'=>$journals];
    };
    foreach (['insufficient','sufficient'] as $scenario) {
        $stage=$scenario.'_spawn'; $case=$prepared['cases'][$scenario]; $item=(int)$case['item']; $before=LabW09::snapshot($observer); $qty=(int)$case['sale_quantity'];
        if (LabW09::exists($scenario.'-A.identity.json')||LabW09::exists($scenario.'-B.identity.json')) { throw new RuntimeException('Commercial replay refused'); }
        $statusBefore=LabW09::status($runtime); $assert($statusBefore['Innodb_row_lock_current_waits']===0,$scenario.'_no_preexisting_row_wait');
        $processA=$spawn($scenario,'A'); $processB=$spawn($scenario,'B');
        $until(static fn()=>LabW09::exists($scenario.'-A.ready.json')&&LabW09::exists($scenario.'-B.ready.json'));
        $a=LabW09::read($scenario.'-A.identity.json'); $b=LabW09::read($scenario.'-B.identity.json');
        $assert($a['pid']!==$b['pid']&&$a['pid']===$processA['pid']&&$b['pid']===$processB['pid'],$scenario.'_two_real_owned_PHP_processes');
        $assert(count(array_unique([$a['connection_id'],$b['connection_id'],$observerId,$monitorId]))===4,$scenario.'_four_distinct_PDO_connections');
        $assert($a['isolation']==='REPEATABLE-READ'&&$b['isolation']==='REPEATABLE-READ',$scenario.'_real_InnoDB_repeatable_read');
        $assert($a['intent']['intent_id']!==$b['intent']['intent_id']&&$a['intent']['actor']!==$b['intent']['actor']&&$a['intent']['request_sha256']!==$b['intent']['request_sha256'],$scenario.'_distinct_commercial_intents');
        $assert(LabW09::read($scenario.'-A.ready.json')['level']===1&&LabW09::read($scenario.'-B.ready.json')['level']===1,$scenario.'_both_real_transactions_started');
        LabW09::put($scenario.'-A.go.json',['utc'=>LabW09::clock(),'coordinator_pid'=>getmypid()]); $until(static fn()=>LabW09::exists($scenario.'-A.locked.json'));
        $assert(!LabW09::exists($scenario.'-A.committed.json'),$scenario.'_A_holds_real_item_mutex_before_commit');
        LabW09::put($scenario.'-B.go.json',['utc'=>LabW09::clock(),'coordinator_pid'=>getmypid()]); $until(static fn()=>LabW09::exists($scenario.'-B.attempt.json'));
        $stage=$scenario.'_observe_wait';
        $witness=$until(static function()use($runtime,$a,$b,$scenario):array|false {
            $status=LabW09::status($runtime); $blocked=null; $holder=null;
            foreach ($runtime->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC) as $row) { if ((int)$row['Id']===$b['connection_id']) { $blocked=$row; } if ((int)$row['Id']===$a['connection_id']) { $holder=$row; } }
            if ($status['Innodb_row_lock_current_waits']<1||!$blocked||$blocked['db']!==LabIdentity::SCHEMA||stripos((string)$blocked['Info'],'from `items`')===false||stripos((string)$blocked['Info'],'for update')===false||LabW09::exists($scenario.'-B.locked.json')) { return false; }
            return ['utc'=>LabW09::clock(),'status'=>$status,'blocked_worker'=>$blocked,'holder_thread'=>$holder,'A_locked'=>LabW09::read($scenario.'-A.locked.json'),'B_attempt'=>LabW09::read($scenario.'-B.attempt.json')];
        },8);
        $assert($witness['status']['Innodb_row_lock_current_waits']>$statusBefore['Innodb_row_lock_current_waits'],$scenario.'_InnoDB_row_wait_observed');
        $assert(!LabW09::exists($scenario.'-A.committed.json')&&!LabW09::exists($scenario.'-B.locked.json'),$scenario.'_overlap_observed_before_progress');
        $assert(LabW09::snapshot($observer)===$before,$scenario.'_observer_unchanged_while_B_waits');
        LabW09::put($scenario.'.wait-witness.json',$witness); LabW09::put($scenario.'.release-A.json',['utc'=>LabW09::clock(),'wait_saved'=>true]);
        $stage=$scenario.'_first_commit'; $until(static fn()=>LabW09::exists($scenario.'-A.committed.json')&&LabW09::exists($scenario.'-B.locked.json'));
        $afterA=LabW09::snapshot($observer); $afterAStock=(int)$case['initial_stock']-$qty;
        $assert((int)LabW09::row($observer,'items',$item)['existencia_actual']===$afterAStock&&!LabW09::exists($scenario.'-B.committed.json'),$scenario.'_observer_sees_only_first_committed_sale');
        $assert(count($afterA['sales'])===count($before['sales'])+1&&count($afterA['pagos'])===count($before['pagos'])+1,$scenario.'_one_sale_and_payment_after_A_commit');
        LabW09::put($scenario.'.after-A.json',['utc'=>LabW09::clock(),'snapshot'=>$afterA]); LabW09::put($scenario.'.continue-B.json',['utc'=>LabW09::clock(),'after_A_saved'=>true]);
        $stage=$scenario.'_observe_B_document_before_effects'; $until(static fn()=>LabW09::exists($scenario.'-B.document.json'));
        $document=LabW09::read($scenario.'-B.document.json');
        $assert($document['level']===1&&$document['pdo_in_transaction']&&$document['writer_sale']['status']==='pagada'&&(int)$document['writer_sale']['cashier_id']===9002,$scenario.'_B_wrote_real_uncommitted_header');
        $assert((int)$document['writer_detail']['item_id']===$item&&(int)$document['writer_detail']['quantity']===$qty,$scenario.'_B_wrote_real_uncommitted_detail');
        $duringB=LabW09::snapshot($observer); $assert($duringB===$afterA,$scenario.'_observer_cannot_see_B_uncommitted_document');
        LabW09::put($scenario.'.during-B.json',['utc'=>LabW09::clock(),'writer_document'=>$document,'observer_snapshot'=>$duringB]); LabW09::put($scenario.'.release-document-B.json',['utc'=>LabW09::clock(),'observer_snapshot_saved'=>true]);
        $stage=$scenario.'_results'; $until(static fn()=>LabW09::exists($scenario.'-A.result.json')&&LabW09::exists($scenario.'-B.result.json'));
        $ra=LabW09::read($scenario.'-A.result.json'); $rb=LabW09::read($scenario.'-B.result.json');
        $assert($ra['status']==='finished'&&$rb['status']==='finished'&&$ra['outcome']==='committed',$scenario.'_real_controller_returns_finished');
        $assert($rb['outcome']===($scenario==='insufficient'?'rejected_insufficient_stock':'committed'),$scenario.'_B_coherent_business_outcome');
        foreach (['A'=>$ra,'B'=>$rb] as $role=>$r) {
            $assert($r['transaction_level']===0&&!$r['pdo_in_transaction'],$scenario.'_'.$role.'_no_open_transaction');
            $assert($r['sql_errors']===[],$scenario.'_'.$role.'_no_SQLSTATE_errors');
            $begins=array_values(array_filter($r['trace'],static fn($e)=>$e['event']==='transaction_begin'&&$e['level']===1)); $assert(count($begins)===1,$scenario.'_'.$role.'_no_commercial_retry');
            $assert(count($r['created_sale_ids'])===1,$scenario.'_'.$role.'_one_real_header_insert');
        }
        $lockedReads=array_values(array_filter($rb['trace'],static fn($e)=>$e['event']==='item_row_hydrated'&&$e['after_for_update']));
        $catalogReads=array_values(array_filter($rb['trace'],static fn($e)=>$e['event']==='item_row_hydrated'&&!$e['after_for_update']));
        $assert(count($lockedReads)>=1&&$lockedReads[0]['existencia_actual']===$afterAStock,$scenario.'_B_rehydrated_updated_row_from_real_locking_read');
        $assert(count($catalogReads)>=1&&$catalogReads[0]['existencia_actual']===(int)$case['initial_stock'],$scenario.'_B_catalog_snapshot_before_A_commit_recorded');
        $after=LabW09::snapshot($observer); $aId=(int)$ra['business']['response']['sale_id']; $bId=(int)$document['sale_id'];
        $assert($aId!==$bId&&$ra['created_sale_ids']===[$aId]&&$rb['created_sale_ids']===[$bId],$scenario.'_distinct_header_ids_correlated_to_intents');
        $observedSales=['A'=>$saleCheck($after,$case,'A',$aId,$afterAStock,$scenario.'_A')];
        if ($scenario==='insufficient') {
            $assert($rb['business']['response_status']===422&&str_contains($rb['business']['response']['error'],'Existencias insuficientes'),$scenario.'_B_domain_rejection_422');
            $assert(LabW09::exists($scenario.'-B.rolled-back.json')&&!LabW09::exists($scenario.'-B.committed.json'),$scenario.'_B_real_outer_rollback_without_commit');
            $assert($after===$afterA,$scenario.'_rollback_restores_every_table_to_after_A_commit');
            $assert(count(LabW09::rows($after,'sales','id',$bId))===0&&count(LabW09::rows($after,'sale_details','sale_id',$bId))===0&&count(LabW09::rows($after,'pagos','venta_id',$bId))===0,$scenario.'_rejected_header_detail_and_payment_absent');
            $saleCount=1; $journalCount=2; $journalLines=4;
        } else {
            $assert($rb['business']['response_status']===201&&(int)$rb['business']['response']['sale_id']===$bId,$scenario.'_B_distinct_confirmed_document');
            $assert(LabW09::exists($scenario.'-B.committed.json')&&!LabW09::exists($scenario.'-B.rolled-back.json'),$scenario.'_B_real_outer_commit');
            $observedSales['B']=$saleCheck($after,$case,'B',$bId,4,$scenario.'_B'); $saleCount=2; $journalCount=4; $journalLines=9;
        }
        $stock=LabW09::row($observer,'items',$item); $lots=LabW09::rows($after,'lotes','item_id',$item); $ledger=LabW09::rows($after,'stock_ledger_entries','item_id',$item); $expectedStock=(int)$case['expected_final_stock'];
        $assert((int)$stock['existencia_actual']===$expectedStock&&$stock['current_volume']==='0.00'&&$stock['costo_promedio']==='20.000000'&&$stock['precio_c']==='100.00',$scenario.'_final_stock_average_and_catalog_price');
        $assert(count($lots)===1&&$lots[0]['cantidad_entrada']===number_format((int)$case['initial_stock'],4,'.','')&&$lots[0]['cantidad_disponible']===number_format($expectedStock,4,'.','')&&$lots[0]['costo_unitario']==='20.000000',$scenario.'_one_documented_lot_exact_remaining_units');
        $line=LabW09::row($observer,'purchase_invoice_lines',(int)$lots[0]['purchase_invoice_line_id']);
        $assert((int)$line['purchase_invoice_id']===(int)$case['invoice']&&(int)$line['item_id']===$item,$scenario.'_lot_purchase_origin_preserved');
        $assert(count($ledger)===$saleCount+1&&$ledger[0]===LabW09::rows($before,'stock_ledger_entries','item_id',$item)[0],$scenario.'_only_purchase_and_confirmed_sale_movements');
        $assert($ledger[1]===LabW09::rows($afterA,'stock_ledger_entries','item_id',$item)[1]&&(int)$ledger[1]['referencia_id']===$aId,$scenario.'_first_commit_ledger_entry_immutable');
        $assert(end($ledger)['saldo_cantidad']===number_format($expectedStock,4,'.','')&&end($ledger)['saldo_valor']===number_format($expectedStock*20,2,'.',''),$scenario.'_physical_and_valued_balances_consistent');
        if ($scenario==='sufficient') { $assert((int)$ledger[2]['referencia_id']===$bId&&$ledger[2]['valor']==='-60.00',$scenario.'_ledger_order_A_then_B_and_correct_B_cost'); }
        $assert(count($after['sales'])===count($before['sales'])+$saleCount&&count($after['sale_details'])===count($before['sale_details'])+$saleCount&&count($after['pagos'])===count($before['pagos'])+$saleCount,$scenario.'_no_duplicate_or_orphan_commercial_documents');
        $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+$journalCount&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+$journalLines,$scenario.'_no_partial_or_orphan_accounting_effects');
        $statusAfter=LabW09::status($runtime); $assert($statusAfter['Innodb_row_lock_current_waits']===0&&$statusAfter['Innodb_row_lock_waits']>$statusBefore['Innodb_row_lock_waits'],$scenario.'_wait_counter_increased_and_cleared');
        $assert(LabW09::historical($observer),$scenario.'_all_W01_W08_rows_preserved');
        $results[$scenario]=['spawned'=>['A'=>$processA,'B'=>$processB],'identities'=>['A'=>$a,'B'=>$b],'workers'=>['A'=>$ra,'B'=>$rb],'wait_before'=>$statusBefore,'wait_witness'=>$witness,'wait_after'=>$statusAfter,'snapshot_before'=>$before,'snapshot_after_A'=>$afterA,'B_uncommitted_document'=>$document,'observer_snapshot_during_B'=>$duringB,'snapshot_final'=>$after,'observed_sales'=>$observedSales,'B_locked_row_reads'=>$lockedReads,'B_catalog_row_reads'=>$catalogReads,'item'=>$stock,'lots'=>$lots,'ledger'=>$ledger];
        foreach ([$scenario.'-A',$scenario.'-B'] as $key) {
            $until(static function()use(&$children,$key):bool { $s=proc_get_status($children[$key]['process']); if (!$s['running']&&$children[$key]['exit']===null) { $children[$key]['exit']=$s['exitcode']; } return !$s['running']; });
            $stdout=stream_get_contents($children[$key]['pipes'][1]); $stderr=stream_get_contents($children[$key]['pipes'][2]); fclose($children[$key]['pipes'][1]); fclose($children[$key]['pipes'][2]);
            $closed=proc_close($children[$key]['process']); $children[$key]['process']=null;
            $assert($stderr===''&&($children[$key]['exit']===0||$closed===0),$key.'_clean_process_exit');
            $summary=json_decode($stdout,true,512,JSON_THROW_ON_ERROR); $assert($summary['status']==='finished'&&$summary['pid']===$children[$key]['pid'],$key.'_reported_pid_matches_owned_process');
        }
    }
    $stage='final_preservation'; $final=LabW09::snapshot($observer);
    foreach (array_diff(LabW09::tables(),['items','lotes','stock_ledger_entries','sales','sale_details','pagos','asientos_contables','detalle_asientos']) as $t) { $assert($final[$t]===$prepared['snapshot'][$t],'no_unrelated_changes_'.$t); }
    foreach ($results as $scenario=>$r) { $item=(int)$prepared['cases'][$scenario]['item']; $assert(LabW09::row($observer,'items',$item)===$r['item']&&LabW09::rows($final,'lotes','item_id',$item)===$r['lots']&&LabW09::rows($final,'stock_ledger_entries','item_id',$item)===$r['ledger'],$scenario.'_preserved_after_both_races'); }
    $assert(count(array_filter($final['items'],static fn($r)=>(int)$r['existencia_actual']<0))===0,'no_negative_stock_any_lab_item');
    $assert((int)$runtime->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'foreign_keys_remained_enabled');
    $assert(LabW09::historical($observer),'all_W01_W08_rows_preserved_final');
    $assert(LabW09::artifactHashes()===$preflight['artifact_hashes'],'all_W01_W08_reports_and_evidence_preserved_final');
    $assert(!$observer->inTransaction()&&!$runtime->inTransaction(),'monitor_observer_no_transaction_left');
    echo json_encode(['status'=>'passed','run'=>LabW09::RUN,'assertions'=>count($checks),'failed_assertions'=>0,'checks'=>$checks,'coordinator_pid'=>getmypid(),'monitor_connection_id'=>$monitorId,'observer_connection_id'=>$observerId,'runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'scenarios'=>$results,'final_snapshot'=>$final,'prior_artifact_hashes'=>$preflight['artifact_hashes'],'historical_unchanged'=>true,'no_automatic_retries'=>true,'http_kernel_exercised'=>false],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    if (!LabW09::exists('abort.json')) { LabW09::put('abort.json',['utc'=>LabW09::clock(),'stage'=>$stage]); }
    $failure=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'checks'=>$checks,'completed_scenarios'=>$results];
    if (get_class($e)===RuntimeException::class) { $failure['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w09-failure.json',json_encode($failure,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR)); echo json_encode(['stage'=>$stage,'code'=>0]); $failed=true;
} finally {
    // Only handles created by this coordinator. No SQL KILL or unrelated PID.
    foreach ($children as &$child) {
        if (is_resource($child['process'])) {
            $s=proc_get_status($child['process']); if ($s['running']&&$s['pid']===$child['pid']) { proc_terminate($child['process']); }
            foreach ([1,2] as $n) { if (is_resource($child['pipes'][$n])) { fclose($child['pipes'][$n]); } } proc_close($child['process']);
        }
    }
}
if ($failed??false) { exit(1); }
