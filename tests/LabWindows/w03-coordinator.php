<?php
declare(strict_types=1);
require __DIR__.'/W03Support.php';
$stage='input'; $children=[]; $checks=[]; $results=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W03-0001.json')) { throw new RuntimeException('Run already completed'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $keys=array_keys($input); sort($keys); if ($keys!==['observer','runtime']) { throw new RuntimeException('Only limited credentials accepted'); }
    LabW03::evidence();
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$input['observer']);
    LabIdentity::tables($observer,LabW02::tables());
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w03-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW02::snapshot($observer)===$prepared['snapshot'],'prepared_snapshot_preserved');
    $assert(LabW03::historical($observer),'historical_rows_preserved_before_concurrency');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction(),'coordinator_has_no_outer_transaction');
    $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $monitorId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($observerId!==$monitorId,'observer_and_monitor_independent');
    $spawn=static function(string $scenario,string $role)use($input,&$children):array {
        $command=[PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1','-d','max_execution_time=45','-d','memory_limit=128M',__DIR__.'/w03-worker.php'];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,null,['bypass_shell'=>true,'create_process_group'=>true,'create_new_console'=>false]);
        if (!is_resource($process)) { throw new RuntimeException('Worker launch failed'); }
        $status=proc_get_status($process);
        $key=$scenario.'-'.$role;
        $children[$key]=['process'=>$process,'pipes'=>$pipes,'pid'=>$status['pid'],'exit'=>null];
        fwrite($pipes[0],json_encode(['runtime'=>$input['runtime'],'scenario'=>$scenario,'role'=>$role,'parent_pid'=>getmypid()],JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        return ['pid'=>$status['pid'],'script'=>__DIR__.'/w03-worker.php','parent_pid'=>getmypid()];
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
    foreach (['merma','income'] as $scenario) {
        $stage=$scenario.'_spawn'; $before=LabW02::snapshot($observer);
        $item=(int)$prepared[$scenario==='merma'?'merma_item':'income_item'];
        if (LabW03::exists($scenario.'-A.identity.json')||LabW03::exists($scenario.'-B.identity.json')) { throw new RuntimeException('Scenario cannot be commercially retried'); }
        $statusBefore=LabW03::status($runtime);
        $assert($statusBefore['Innodb_row_lock_current_waits']===0,$scenario.'_no_preexisting_row_wait');
        $processA=$spawn($scenario,'A'); $processB=$spawn($scenario,'B');
        $until(static fn()=>LabW03::exists($scenario.'-A.ready.json')&&LabW03::exists($scenario.'-B.ready.json'));
        $a=LabW03::read($scenario.'-A.identity.json'); $b=LabW03::read($scenario.'-B.identity.json');
        $assert($a['pid']!==$b['pid']&&$a['pid']===$processA['pid']&&$b['pid']===$processB['pid'],$scenario.'_two_real_php_processes');
        $assert($a['connection_id']!==$b['connection_id']&&!in_array($observerId,[$a['connection_id'],$b['connection_id']],true),$scenario.'_distinct_worker_and_observer_connections');
        $assert(LabW03::read($scenario.'-A.ready.json')['level']===1&&LabW03::read($scenario.'-B.ready.json')['level']===1,$scenario.'_both_real_transactions_started');
        LabW03::put($scenario.'-A.go.json',['utc'=>LabW03::clock(),'coordinator_pid'=>getmypid()]);
        $until(static fn()=>LabW03::exists($scenario.'-A.locked.json'));
        $assert(!LabW03::exists($scenario.'-A.committed.json'),$scenario.'_a_holds_mutex_inside_transaction');
        LabW03::put($scenario.'-B.go.json',['utc'=>LabW03::clock(),'coordinator_pid'=>getmypid()]);
        $until(static fn()=>LabW03::exists($scenario.'-B.attempt.json'));
        $stage=$scenario.'_observe_innodb_wait';
        $witness=$until(static function()use($runtime,$b,$a,$scenario):array|false {
            $status=LabW03::status($runtime);
            $threads=$runtime->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC);
            $thread=null; $holder=null;
            foreach ($threads as $row) {
                if ((int)$row['Id']===$b['connection_id']) { $thread=$row; }
                if ((int)$row['Id']===$a['connection_id']) { $holder=$row; }
            }
            if ($status['Innodb_row_lock_current_waits']<1||!$thread||$thread['db']!==LabIdentity::SCHEMA||stripos((string)$thread['Info'],'from `items`')===false||stripos((string)$thread['Info'],'for update')===false||LabW03::exists($scenario.'-B.locked.json')) { return false; }
            return ['utc'=>LabW03::clock(),'status'=>$status,'blocked_worker'=>$thread,'holder_thread'=>$holder,'a_locked'=>LabW03::read($scenario.'-A.locked.json'),'b_attempt'=>LabW03::read($scenario.'-B.attempt.json')];
        },8);
        $assert($witness['status']['Innodb_row_lock_current_waits']>$statusBefore['Innodb_row_lock_current_waits'],$scenario.'_innodb_row_wait_observed');
        $assert(!LabW03::exists($scenario.'-A.committed.json')&&!LabW03::exists($scenario.'-B.locked.json'),$scenario.'_overlap_observed_before_either_progresses');
        $assert(LabW02::snapshot($observer)===$before,$scenario.'_observer_unchanged_during_contention');
        LabW03::put($scenario.'.wait-witness.json',$witness);
        LabW03::put($scenario.'.release-A.json',['utc'=>LabW03::clock(),'wait_proof_saved'=>true]);
        $stage=$scenario.'_observe_first_commit';
        $until(static fn()=>LabW03::exists($scenario.'-A.committed.json')&&LabW03::exists($scenario.'-B.locked.json'));
        $afterA=LabW02::snapshot($observer);
        LabW03::put($scenario.'.after-A.json',['utc'=>LabW03::clock(),'snapshot'=>$afterA]);
        $assert(!LabW03::exists($scenario.'-B.committed.json'),$scenario.'_b_paused_after_acquiring_mutex');
        $assert((int)LabW03::row($observer,'items',$item)['existencia_actual']===($scenario==='merma'?3:5),$scenario.'_observer_sees_only_first_commit');
        LabW03::put($scenario.'.continue-B.json',['utc'=>LabW03::clock(),'after_a_observation_saved'=>true]);
        $until(static fn()=>LabW03::exists($scenario.'-A.result.json')&&LabW03::exists($scenario.'-B.result.json'));
        $ra=LabW03::read($scenario.'-A.result.json'); $rb=LabW03::read($scenario.'-B.result.json');
        $assert($ra['status']==='finished'&&$rb['status']==='finished',$scenario.'_both_operations_finished');
        $assert($ra['outcome']==='committed'&&$rb['outcome']===($scenario==='merma'?'rejected_insufficient_stock':'committed'),$scenario.'_coherent_business_results');
        foreach (['A'=>$ra,'B'=>$rb] as $role=>$r) {
            $assert($r['transaction_level']===0&&!$r['pdo_in_transaction'],$scenario.'_'.$role.'_zero_transaction_level');
            $assert($r['sql_errors']===[],$scenario.'_'.$role.'_no_sqlstate_errors');
            $starts=array_values(array_filter($r['trace'],static fn($e)=>$e['event']==='transaction_begin'&&$e['level']===1));
            $assert(count($starts)===1,$scenario.'_'.$role.'_no_commercial_retry');
        }
        $after=LabW02::snapshot($observer); $stock=LabW03::row($observer,'items',$item);
        $ledger=$rowsFor($after,'stock_ledger_entries','item_id',$item);
        $lots=$rowsFor($after,'lotes','item_id',$item);
        if ($scenario==='merma') {
            $assert((int)$stock['existencia_actual']===3&&$stock['costo_promedio']==='20.000000'&&$stock['current_volume']==='0.00','merma_final_3_units_cost_20');
            $assert(count($lots)===1&&$lots[0]['cantidad_disponible']==='3.0000'&&$lots[0]['cantidad_entrada']==='8.0000','merma_fifo_no_lost_update');
            $assert(count($ledger)===2&&$ledger[1]['origen']==='merma'&&$ledger[1]['cantidad']==='-5.0000'&&$ledger[1]['valor']==='-100.00'&&$ledger[1]['saldo_cantidad']==='3.0000'&&$ledger[1]['saldo_valor']==='60.00','merma_one_valid_exit_100_balance_60');
            $assert($ledger[0]===$rowsFor($before,'stock_ledger_entries','item_id',$item)[0],'merma_initial_ledger_immutable');
            $mermas=$rowsFor($after,'mermas','item_id',$item);
            $assert(count($mermas)===1&&(int)$mermas[0]['user_id']===3001&&$mermas[0]['cantidad']==='5.0000'&&$mermas[0]['valor']==='100.00','merma_only_committed_document');
            $assert((int)$ledger[1]['referencia_id']===(int)$mermas[0]['id']&&$ledger[1]['referencia_tipo']==='merma','merma_ledger_document_link');
            $entries=array_values(array_filter($after['asientos_contables'],static fn($e)=>$e['modulo_origen']==='mermas'&&(int)$e['referencia_id']===(int)$mermas[0]['id']));
            $assert(count($entries)===1,'merma_one_journal');
            $lines=$journal($observer,(int)$entries[0]['id']);
            $assert(count($lines)===2&&$lines[0]===['codigo'=>'1.1.4','debe'=>'0.00','haber'=>'100.00']&&$lines[1]===['codigo'=>'6.8','debe'=>'100.00','haber'=>'0.00'],'merma_exact_double_entry_100');
            $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+1&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+2,'merma_no_rejected_journal_or_lines');
            $assert($after['purchase_invoices']===$before['purchase_invoices']&&$after['cuentas_por_pagar']===$before['cuentas_por_pagar'],'merma_preserves_purchases_and_ap');
            $assert($after===$afterA,'merma_rejected_b_changed_no_rows');
        } else {
            $assert((int)$stock['existencia_actual']===12&&$stock['costo_promedio']==='21.666667'&&$stock['current_volume']==='0.00','income_12_units_weighted_average_21_666667');
            $assert(count($lots)===2&&$lots[0]['cantidad_disponible']==='5.0000'&&$lots[0]['costo_unitario']==='10.000000'&&$lots[1]['cantidad_disponible']==='7.0000'&&$lots[1]['costo_unitario']==='30.000000','income_two_distinct_lots');
            $assert(count($ledger)===2&&$ledger[0]['cantidad']==='5.0000'&&$ledger[0]['valor']==='50.00'&&$ledger[1]['cantidad']==='7.0000'&&$ledger[1]['valor']==='210.00','income_both_valid_entries_retained');
            $assert($ledger[1]['saldo_cantidad']==='12.0000'&&$ledger[1]['saldo_valor']==='260.00'&&$ledger[1]['costo_promedio']==='21.666667','income_running_balance_260');
            $assert($ledger[0]===$rowsFor($afterA,'stock_ledger_entries','item_id',$item)[0]&&(int)$ledger[0]['id']<(int)$ledger[1]['id'],'income_ledger_matches_observed_commit_order');
            foreach (['A'=>['approval_a','50.00',3001],'B'=>['approval_b','210.00',3002]] as $role=>[$key,$amount,$actor]) {
                $doc=LabW03::row($observer,'purchase_invoices',(int)$prepared[$key]);
                $assert($doc['estado']==='registrada'&&(int)$doc['aprobada_por']===$actor,'income_'.$role.'_approved_document');
                $ap=LabW03::row($observer,'cuentas_por_pagar',(int)$doc['cuenta_por_pagar_id']);
                $assert($ap['saldo_pendiente']===$amount&&(int)$ap['purchase_invoice_id']===(int)$doc['id'],'income_'.$role.'_complete_ap');
                $lines=$journal($observer,(int)$doc['asiento_contable_id']);
                $assert(count($lines)===2&&$lines[0]===['codigo'=>'1.1.4','debe'=>$amount,'haber'=>'0.00']&&$lines[1]===['codigo'=>'2.1.1','debe'=>'0.00','haber'=>$amount],'income_'.$role.'_exact_journal');
                $movement=array_values(array_filter($ledger,static fn($l)=>(int)$l['referencia_id']===(int)$doc['id']));
                $assert(count($movement)===1&&$movement[0]['referencia_tipo']==='factura_compra'&&$movement[0]['origen']==='compra','income_'.$role.'_ledger_document_link');
            }
            $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+2&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+4,'income_both_journals_complete');
        }
        $statusAfter=LabW03::status($runtime);
        $assert($statusAfter['Innodb_row_lock_current_waits']===0&&$statusAfter['Innodb_row_lock_waits']>$statusBefore['Innodb_row_lock_waits'],$scenario.'_wait_counter_increased_and_cleared');
        $assert(LabW03::historical($observer),$scenario.'_historical_documents_identical');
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
    $assert(count(array_filter($final['items'],static fn($r)=>(int)$r['existencia_actual']<0))===0,'no_negative_stock_any_lab_item');
    $assert((int)$runtime->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'foreign_keys_remained_enabled');
    $assert(LabW03::historical($observer),'w01_w02_rows_identical_final');
    $assert(!$observer->inTransaction()&&!$runtime->inTransaction(),'monitor_observer_no_transaction_left');
    echo json_encode(['status'=>'passed','run'=>LabW03::RUN,'assertions'=>count($checks),'checks'=>$checks,'coordinator_pid'=>getmypid(),'monitor_connection_id'=>$monitorId,'observer_connection_id'=>$observerId,'runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'scenarios'=>$results,'final_snapshot'=>$final,'historical_unchanged'=>true,'no_automatic_retries'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    if (!LabW03::exists('abort.json')) { LabW03::put('abort.json',['utc'=>LabW03::clock(),'stage'=>$stage]); }
    $failure=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'completed_scenarios'=>$results];
    if (get_class($e)===RuntimeException::class) { $failure['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w03-failure.json',json_encode($failure,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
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
