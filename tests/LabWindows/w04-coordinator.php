<?php
declare(strict_types=1);
require __DIR__.'/W04Support.php';
$stage='input'; $children=[]; $checks=[]; $results=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W04-0001.json')) { throw new RuntimeException('Run already completed'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $keys=array_keys($input); sort($keys); if ($keys!==['observer','runtime']) { throw new RuntimeException('Only limited credentials accepted'); }
    LabW04::evidence();
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$input['observer']);
    LabIdentity::tables($observer,LabW02::tables());
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w04-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW02::snapshot($observer)===$prepared['snapshot'],'prepared_snapshot_preserved');
    $assert(LabW04::historical($observer),'historical_rows_preserved_before_concurrency');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction(),'coordinator_has_no_outer_transaction');
    $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $monitorId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($observerId!==$monitorId,'observer_and_monitor_independent');
    $spawn=static function(string $scenario,string $role)use($input,&$children):array {
        $command=[PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1','-d','max_execution_time=45','-d','memory_limit=128M',__DIR__.'/w04-worker.php'];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,null,['bypass_shell'=>true,'create_process_group'=>true,'create_new_console'=>false]);
        if (!is_resource($process)) { throw new RuntimeException('Worker launch failed'); }
        $status=proc_get_status($process);
        $key=$scenario.'-'.$role;
        $children[$key]=['process'=>$process,'pipes'=>$pipes,'pid'=>$status['pid'],'exit'=>null];
        fwrite($pipes[0],json_encode(['runtime'=>$input['runtime'],'scenario'=>$scenario,'role'=>$role,'parent_pid'=>getmypid()],JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        return ['pid'=>$status['pid'],'script'=>__DIR__.'/w04-worker.php','parent_pid'=>getmypid()];
    };
    $checkChildren=static function()use(&$children):void {
        foreach ($children as $key=>&$child) {
            if (!is_resource($child['process'])) { continue; }
            $status=proc_get_status($child['process']);
            if (!$status['running']&&$child['exit']===null) { $child['exit']=$status['exitcode']; }
            if (!$status['running']&&$child['exit']!==0) { throw new RuntimeException('Own worker exited unexpectedly: '.$key); }
        }
    };
    $until=static function(callable $condition,float $seconds=20)use($checkChildren):mixed {
        $deadline=microtime(true)+$seconds;
        do {
            clearstatcache(); $checkChildren();
            if ($value=$condition()) { return $value; }
            usleep(10000);
        } while (microtime(true)<$deadline);
        throw new RuntimeException('Coordinator barrier timeout');
    };
    $rowsFor=static function(array $snapshot,string $table,string $column,int $id):array { return array_values(array_filter($snapshot[$table],static fn($r)=>(int)$r[$column]===$id)); };
    $journal=static function(PDO $db,int $entry):array {
        $q=$db->prepare('SELECT c.codigo,d.debe,d.haber FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id WHERE d.asiento_id=? ORDER BY c.codigo'); $q->execute([$entry]); return $q->fetchAll(PDO::FETCH_ASSOC);
    };
    foreach (['merma_first','purchase_first'] as $scenario) {
        $stage=$scenario.'_spawn'; $before=LabW02::snapshot($observer);
        $item=(int)$prepared[$scenario.'_item'];
        if (LabW04::exists($scenario.'-A.identity.json')||LabW04::exists($scenario.'-B.identity.json')) { throw new RuntimeException('Scenario cannot be commercially retried'); }
        $statusBefore=LabW04::status($runtime);
        $assert($statusBefore['Innodb_row_lock_current_waits']===0,$scenario.'_no_preexisting_row_wait');
        $processA=$spawn($scenario,'A'); $processB=$spawn($scenario,'B');
        $until(static fn()=>LabW04::exists($scenario.'-A.ready.json')&&LabW04::exists($scenario.'-B.ready.json'));
        $a=LabW04::read($scenario.'-A.identity.json'); $b=LabW04::read($scenario.'-B.identity.json');
        $assert($a['pid']!==$b['pid']&&$a['pid']===$processA['pid']&&$b['pid']===$processB['pid'],$scenario.'_two_real_php_processes');
        $assert($a['connection_id']!==$b['connection_id']&&!in_array($observerId,[$a['connection_id'],$b['connection_id']],true),$scenario.'_distinct_worker_and_observer_connections');
        $assert(LabW04::read($scenario.'-A.ready.json')['level']===1&&LabW04::read($scenario.'-B.ready.json')['level']===1,$scenario.'_both_real_transactions_started');
        LabW04::put($scenario.'-A.go.json',['utc'=>LabW04::clock(),'coordinator_pid'=>getmypid()]);
        $until(static fn()=>LabW04::exists($scenario.'-A.locked.json'));
        $assert(!LabW04::exists($scenario.'-A.committed.json'),$scenario.'_a_holds_mutex_inside_transaction');
        LabW04::put($scenario.'-B.go.json',['utc'=>LabW04::clock(),'coordinator_pid'=>getmypid()]);
        $until(static fn()=>LabW04::exists($scenario.'-B.attempt.json'));
        $stage=$scenario.'_observe_innodb_wait';
        $witness=$until(static function()use($runtime,$b,$a,$scenario):array|false {
            $status=LabW04::status($runtime);
            $threads=$runtime->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC);
            $thread=null; $holder=null;
            foreach ($threads as $row) {
                if ((int)$row['Id']===$b['connection_id']) { $thread=$row; }
                if ((int)$row['Id']===$a['connection_id']) { $holder=$row; }
            }
            if ($status['Innodb_row_lock_current_waits']<1||!$thread||$thread['db']!==LabIdentity::SCHEMA||stripos((string)$thread['Info'],'from `items`')===false||stripos((string)$thread['Info'],'for update')===false||LabW04::exists($scenario.'-B.locked.json')) { return false; }
            return ['utc'=>LabW04::clock(),'status'=>$status,'blocked_worker'=>$thread,'holder_thread'=>$holder,'a_locked'=>LabW04::read($scenario.'-A.locked.json'),'b_attempt'=>LabW04::read($scenario.'-B.attempt.json')];
        },8);
        $assert($witness['status']['Innodb_row_lock_current_waits']>$statusBefore['Innodb_row_lock_current_waits'],$scenario.'_innodb_row_wait_observed');
        $assert(!LabW04::exists($scenario.'-A.committed.json')&&!LabW04::exists($scenario.'-B.locked.json'),$scenario.'_overlap_observed_before_either_progresses');
        $assert(LabW02::snapshot($observer)===$before,$scenario.'_observer_unchanged_during_contention');
        LabW04::put($scenario.'.wait-witness.json',$witness);
        LabW04::put($scenario.'.release-A.json',['utc'=>LabW04::clock(),'wait_proof_saved'=>true]);
        $stage=$scenario.'_observe_first_commit';
        $until(static fn()=>LabW04::exists($scenario.'-A.committed.json')&&LabW04::exists($scenario.'-B.locked.json'));
        $afterA=LabW02::snapshot($observer);
        LabW04::put($scenario.'.after-A.json',['utc'=>LabW04::clock(),'snapshot'=>$afterA]);
        $assert(!LabW04::exists($scenario.'-B.committed.json'),$scenario.'_b_paused_after_acquiring_mutex');
        $assert((int)LabW04::row($observer,'items',$item)['existencia_actual']===($scenario==='merma_first'?3:12),$scenario.'_observer_sees_only_first_commit');
        LabW04::put($scenario.'.continue-B.json',['utc'=>LabW04::clock(),'after_a_observation_saved'=>true]);
        $until(static fn()=>LabW04::exists($scenario.'-A.result.json')&&LabW04::exists($scenario.'-B.result.json'));
        $ra=LabW04::read($scenario.'-A.result.json'); $rb=LabW04::read($scenario.'-B.result.json');
        $assert($ra['status']==='finished'&&$rb['status']==='finished',$scenario.'_both_operations_finished');
        $assert($ra['outcome']==='committed'&&$rb['outcome']==='committed',$scenario.'_coherent_business_results');
        foreach (['A'=>$ra,'B'=>$rb] as $role=>$r) {
            $assert($r['transaction_level']===0&&!$r['pdo_in_transaction'],$scenario.'_'.$role.'_zero_transaction_level');
            $assert($r['sql_errors']===[],$scenario.'_'.$role.'_no_sqlstate_errors');
            $starts=array_values(array_filter($r['trace'],static fn($e)=>$e['event']==='transaction_begin'&&$e['level']===1));
            $assert(count($starts)===1,$scenario.'_'.$role.'_no_commercial_retry');
        }
        $after=LabW02::snapshot($observer); $stock=LabW04::row($observer,'items',$item);
        $ledger=$rowsFor($after,'stock_ledger_entries','item_id',$item);
        $lots=$rowsFor($after,'lotes','item_id',$item);
        $expected=$prepared['expectations'][$scenario];
        $assert($prepared['expectations']===LabW04::expectations(),'expectations_fixed_before_'.$scenario);
        $assert($ra['operation']===($scenario==='merma_first'?'merma':'purchase')&&$rb['operation']===($scenario==='merma_first'?'purchase':'merma'),$scenario.'_correct_operation_order');
        $assert((int)$stock['existencia_actual']===$expected['final_quantity']&&$stock['current_volume']==='0.00',$scenario.'_seven_units_no_lost_update');
        $assert($stock['costo_promedio']===$expected['final_average'],$scenario.'_article_average_matches_contract');
        $assert(count($lots)===2,$scenario.'_two_documented_lots');
        $assert($lots[0]['fecha_entrada']==='2026-12-01'&&$lots[1]['fecha_entrada']==='2026-12-02',$scenario.'_fifo_dates_explicit');
        $assert($lots[0]['cantidad_entrada']==='8.0000'&&$lots[0]['cantidad_disponible']==='3.0000'&&$lots[0]['costo_unitario']==='20.000000',$scenario.'_old_fifo_lot_consumed_five');
        $assert($lots[1]['cantidad_entrada']==='4.0000'&&$lots[1]['cantidad_disponible']==='4.0000'&&$lots[1]['costo_unitario']==='50.000000',$scenario.'_new_lot_untouched');
        $assert(count($ledger)===3&&$ledger[0]===$rowsFor($before,'stock_ledger_entries','item_id',$item)[0],$scenario.'_three_ledger_rows_original_immutable');
        $mermaIndex=$scenario==='merma_first'?1:2; $purchaseIndex=$scenario==='merma_first'?2:1;
        $out=$ledger[$mermaIndex]; $in=$ledger[$purchaseIndex];
        $assert($ledger[1]['origen']===($scenario==='merma_first'?'merma':'compra')&&$ledger[2]['origen']===($scenario==='merma_first'?'compra':'merma'),$scenario.'_ledger_order_matches_commits');
        $assert($ledger[1]['saldo_cantidad']===number_format($expected['after_first_quantity'],4,'.','')&&$ledger[1]['saldo_valor']===$expected['after_first_value'],$scenario.'_intermediate_ledger_balance');
        $assert($ledger[1]===$rowsFor($afterA,'stock_ledger_entries','item_id',$item)[1],$scenario.'_observed_first_commit_remains_immutable');
        $assert($out['movimiento']==='salida'&&$out['cantidad']==='-5.0000'&&$out['costo_unitario']===$expected['merma_cost']&&$out['valor']==='-'.$expected['merma_value'],$scenario.'_merma_valued_at_current_moving_average');
        $assert($in['movimiento']==='entrada'&&$in['cantidad']==='4.0000'&&$in['costo_unitario']==='50.000000'&&$in['valor']==='200.00',$scenario.'_purchase_quantity_cost_value');
        $assert($ledger[2]['saldo_cantidad']==='7.0000'&&$ledger[2]['saldo_valor']===$expected['final_value']&&$ledger[2]['costo_promedio']===$expected['final_average'],$scenario.'_final_valued_ledger_balance');
        $mermas=$rowsFor($after,'mermas','item_id',$item);
        $mermaActor=$scenario==='merma_first'?4001:4002; $purchaseActor=$scenario==='merma_first'?4002:4001;
        $assert(count($mermas)===1&&$mermas[0]['cantidad']==='5.0000'&&$mermas[0]['valor']===$expected['merma_value']&&(int)$mermas[0]['user_id']===$mermaActor,$scenario.'_one_merma_document_correct_value_actor');
        $assert($out['referencia_tipo']==='merma'&&(int)$out['referencia_id']===(int)$mermas[0]['id'],$scenario.'_merma_reference');
        $document=(int)$prepared[$scenario.'_purchase']; $doc=LabW04::row($observer,'purchase_invoices',$document);
        $assert($doc['estado']==='registrada'&&(int)$doc['aprobada_por']===$purchaseActor&&$doc['aprobada_at']!==null&&$doc['total']==='200.00',$scenario.'_one_approved_purchase');
        $assert($in['referencia_tipo']==='factura_compra'&&(int)$in['referencia_id']===$document,$scenario.'_purchase_ledger_reference');
        $ap=LabW04::row($observer,'cuentas_por_pagar',(int)$doc['cuenta_por_pagar_id']);
        $assert((int)$ap['purchase_invoice_id']===$document&&$ap['monto_original']==='200.00'&&$ap['saldo_pendiente']==='200.00'&&$ap['estado']==='pendiente',$scenario.'_complete_ap_200');
        foreach ($lots as $lot) {
            $line=LabW04::row($observer,'purchase_invoice_lines',(int)$lot['purchase_invoice_line_id']);
            $assert((int)$line['item_id']===$item&&(int)$line['purchase_invoice_id']===((int)$lot['id']===(int)$lots[0]['id']?(int)$prepared[$scenario.'_initial_purchase']:$document),$scenario.'_lot_'.$lot['id'].'_line_document_fk_trace');
        }
        $buyLines=$journal($observer,(int)$doc['asiento_contable_id']);
        $assert(count($buyLines)===2&&$buyLines[0]===['codigo'=>'1.1.4','debe'=>'200.00','haber'=>'0.00']&&$buyLines[1]===['codigo'=>'2.1.1','debe'=>'0.00','haber'=>'200.00'],$scenario.'_purchase_journal_exact');
        $entries=array_values(array_filter($after['asientos_contables'],static fn($e)=>$e['modulo_origen']==='mermas'&&(int)$e['referencia_id']===(int)$mermas[0]['id']));
        $assert(count($entries)===1,$scenario.'_one_merma_journal');
        $mermaLines=$journal($observer,(int)$entries[0]['id']);
        $assert(count($mermaLines)===2&&$mermaLines[0]===['codigo'=>'1.1.4','debe'=>'0.00','haber'=>$expected['merma_value']]&&$mermaLines[1]===['codigo'=>'6.8','debe'=>$expected['merma_value'],'haber'=>'0.00'],$scenario.'_merma_journal_exact');
        $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+2&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+4,$scenario.'_no_duplicate_or_orphan_journal_lines');
        $assert(count($after['mermas'])===count($before['mermas'])+1&&count($after['lotes'])===count($before['lotes'])+1&&count($after['cuentas_por_pagar'])===count($before['cuentas_por_pagar'])+1,$scenario.'_no_duplicate_documents_lots_or_ap');
        $assert(count($after['purchase_invoices'])===count($before['purchase_invoices'])&&count($after['purchase_invoice_lines'])===count($before['purchase_invoice_lines']),$scenario.'_approval_reuses_original_document_and_line');
        // Acquisition cost tags of surviving FIFO lots are not the average-cost ledger.
        $historicalLotCents=3*2000+4*5000;
        $assert((int)$lots[0]['cantidad_disponible']*2000+(int)$lots[1]['cantidad_disponible']*5000===$historicalLotCents,$scenario.'_fifo_historical_lot_costs_260_recorded_separately');
        $statusAfter=LabW04::status($runtime);
        $assert($statusAfter['Innodb_row_lock_current_waits']===0&&$statusAfter['Innodb_row_lock_waits']>$statusBefore['Innodb_row_lock_waits'],$scenario.'_wait_counter_increased_and_cleared');
        $assert(LabW04::historical($observer),$scenario.'_historical_documents_identical');
        $results[$scenario]=['workers'=>['A'=>$ra,'B'=>$rb],'spawned'=>['A'=>$processA,'B'=>$processB],'wait_before'=>$statusBefore,'wait_witness'=>$witness,'wait_after'=>$statusAfter,'snapshot_before'=>$before,'snapshot_after_a'=>$afterA,'snapshot_final'=>$after,'ledger'=>$ledger,'lots'=>$lots,'item'=>$stock];
        foreach ([$scenario.'-A',$scenario.'-B'] as $key) {
            $until(static function()use(&$children,$key):bool { $s=proc_get_status($children[$key]['process']); if (!$s['running']&&$children[$key]['exit']===null) { $children[$key]['exit']=$s['exitcode']; } return !$s['running']; });
            $stdout=stream_get_contents($children[$key]['pipes'][1]); $stderr=stream_get_contents($children[$key]['pipes'][2]);
            fclose($children[$key]['pipes'][1]); fclose($children[$key]['pipes'][2]);
            $closed=proc_close($children[$key]['process']); $children[$key]['process']=null;
            $assert($stderr===''&&($children[$key]['exit']===0||$closed===0),$key.'_clean_process_exit');
            $summary=json_decode($stdout,true,512,JSON_THROW_ON_ERROR);
            $assert($summary['status']==='finished'&&$summary['pid']===$children[$key]['pid'],$key.'_reported_pid_matches_spawned_process');
        }
    }
    $stage='final_integrity'; $final=LabW02::snapshot($observer);
    foreach ($results as $scenario=>$result) {
        $item=(int)$prepared[$scenario.'_item'];
        $assert(LabW04::row($observer,'items',$item)===$result['item']&&$rowsFor($final,'lotes','item_id',$item)===$result['lots']&&$rowsFor($final,'stock_ledger_entries','item_id',$item)===$result['ledger'],$scenario.'_preserved_after_both_scenarios');
    }
    $assert($results['merma_first']['item']['costo_promedio']==='37.142857'&&$results['purchase_first']['item']['costo_promedio']==='30.000000','different_orders_have_different_valuation_as_expected');
    $assert(count(array_filter($final['items'],static fn($r)=>(int)$r['existencia_actual']<0))===0,'no_negative_stock_any_lab_item');
    $assert((int)$runtime->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'foreign_keys_remained_enabled');
    $assert(LabW04::historical($observer),'w01_w02_w03_rows_identical_final');
    $assert(!$observer->inTransaction()&&!$runtime->inTransaction(),'monitor_observer_no_transaction_left');
    echo json_encode(['status'=>'passed','run'=>LabW04::RUN,'assertions'=>count($checks),'checks'=>$checks,'coordinator_pid'=>getmypid(),'monitor_connection_id'=>$monitorId,'observer_connection_id'=>$observerId,'runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'expectations'=>$prepared['expectations'],'scenarios'=>$results,'final_snapshot'=>$final,'historical_unchanged'=>true,'no_automatic_retries'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    if (!LabW04::exists('abort.json')) { LabW04::put('abort.json',['utc'=>LabW04::clock(),'stage'=>$stage]); }
    $failure=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'completed_scenarios'=>$results];
    if (get_class($e)===RuntimeException::class) { $failure['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w04-failure.json',json_encode($failure,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['stage'=>$stage,'code'=>0]); $failed=true;
} finally {
    // Only process handles created here. Never SQL KILL or unrelated PID termination.
    foreach ($children as &$child) {
        if (is_resource($child['process'])) {
            $status=proc_get_status($child['process']);
            if ($status['running']&&$status['pid']===$child['pid']) { proc_terminate($child['process']); }
            foreach ([1,2] as $n) { if (is_resource($child['pipes'][$n])) { fclose($child['pipes'][$n]); } }
            proc_close($child['process']);
        }
    }
}
if ($failed??false) { exit(1); }
