<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
$stage='input'; $children=[]; $checks=[]; $results=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/LAB-W05-0001.json')) { throw new RuntimeException('Run already completed'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $keys=array_keys($input); sort($keys); if ($keys!==['observer','runtime']) { throw new RuntimeException('Only limited credentials accepted'); }
    LabW05::evidence();
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$input['observer']);
    LabIdentity::tables($observer,LabW05::tables());
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w05-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $sequential=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w05-sequential.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW05::snapshot($observer)===$sequential['final_snapshot'],'sequential_baseline_preserved');
    $assert(LabW05::historical($observer),'historical_rows_preserved_before_concurrency');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction(),'coordinator_has_no_outer_transaction');
    $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $monitorId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($observerId!==$monitorId,'observer_and_monitor_independent');
    $spawn=static function(string $scenario,string $role)use($input,&$children):array {
        $command=[PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1','-d','max_execution_time=45','-d','memory_limit=128M',__DIR__.'/w05-worker.php'];
        $process=proc_open($command,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,__DIR__,null,['bypass_shell'=>true,'create_process_group'=>true,'create_new_console'=>false]);
        if (!is_resource($process)) { throw new RuntimeException('Worker launch failed'); }
        $status=proc_get_status($process);
        $key=$scenario.'-'.$role;
        $children[$key]=['process'=>$process,'pipes'=>$pipes,'pid'=>$status['pid'],'exit'=>null];
        fwrite($pipes[0],json_encode(['runtime'=>$input['runtime'],'scenario'=>$scenario,'role'=>$role,'parent_pid'=>getmypid()],JSON_THROW_ON_ERROR));
        fclose($pipes[0]);
        return ['pid'=>$status['pid'],'script'=>__DIR__.'/w05-worker.php','parent_pid'=>getmypid()];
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
    foreach (['incompatible','valid','payment_first','cancellation_first'] as $scenario) {
        $stage=$scenario.'_spawn'; $before=LabW05::snapshot($observer);
        $case=$prepared['cases'][$scenario]; $item=(int)$case['ap'];
        if (LabW05::exists($scenario.'-A.identity.json')||LabW05::exists($scenario.'-B.identity.json')) { throw new RuntimeException('Scenario cannot be commercially retried'); }
        $statusBefore=LabW05::status($runtime);
        $assert($statusBefore['Innodb_row_lock_current_waits']===0,$scenario.'_no_preexisting_row_wait');
        $processA=$spawn($scenario,'A'); $processB=$spawn($scenario,'B');
        $until(static fn()=>LabW05::exists($scenario.'-A.ready.json')&&LabW05::exists($scenario.'-B.ready.json'));
        $a=LabW05::read($scenario.'-A.identity.json'); $b=LabW05::read($scenario.'-B.identity.json');
        $assert($a['pid']!==$b['pid']&&$a['pid']===$processA['pid']&&$b['pid']===$processB['pid'],$scenario.'_two_real_php_processes');
        $assert($a['connection_id']!==$b['connection_id']&&!in_array($observerId,[$a['connection_id'],$b['connection_id']],true),$scenario.'_distinct_worker_and_observer_connections');
        $assert(LabW05::read($scenario.'-A.ready.json')['level']===1&&LabW05::read($scenario.'-B.ready.json')['level']===1,$scenario.'_both_real_transactions_started');
        LabW05::put($scenario.'-A.go.json',['utc'=>LabW05::clock(),'coordinator_pid'=>getmypid()]);
        $until(static fn()=>LabW05::exists($scenario.'-A.locked.json'));
        $assert(!LabW05::exists($scenario.'-A.committed.json'),$scenario.'_a_holds_mutex_inside_transaction');
        LabW05::put($scenario.'-B.go.json',['utc'=>LabW05::clock(),'coordinator_pid'=>getmypid()]);
        $until(static fn()=>LabW05::exists($scenario.'-B.attempt.json'));
        $stage=$scenario.'_observe_innodb_wait';
        $witness=$until(static function()use($runtime,$b,$a,$scenario):array|false {
            $status=LabW05::status($runtime);
            $threads=$runtime->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC);
            $thread=null; $holder=null;
            foreach ($threads as $row) {
                if ((int)$row['Id']===$b['connection_id']) { $thread=$row; }
                if ((int)$row['Id']===$a['connection_id']) { $holder=$row; }
            }
            if ($status['Innodb_row_lock_current_waits']<1||!$thread||$thread['db']!==LabIdentity::SCHEMA||stripos((string)$thread['Info'],'from `cuentas_por_pagar`')===false||stripos((string)$thread['Info'],'for update')===false||LabW05::exists($scenario.'-B.locked.json')) { return false; }
            return ['utc'=>LabW05::clock(),'status'=>$status,'blocked_worker'=>$thread,'holder_thread'=>$holder,'a_locked'=>LabW05::read($scenario.'-A.locked.json'),'b_attempt'=>LabW05::read($scenario.'-B.attempt.json')];
        },8);
        $assert($witness['status']['Innodb_row_lock_current_waits']>$statusBefore['Innodb_row_lock_current_waits'],$scenario.'_innodb_row_wait_observed');
        $assert(!LabW05::exists($scenario.'-A.committed.json')&&!LabW05::exists($scenario.'-B.locked.json'),$scenario.'_overlap_observed_before_either_progresses');
        $assert(LabW05::snapshot($observer)===$before,$scenario.'_observer_unchanged_during_contention');
        LabW05::put($scenario.'.wait-witness.json',$witness);
        LabW05::put($scenario.'.release-A.json',['utc'=>LabW05::clock(),'wait_proof_saved'=>true]);
        $stage=$scenario.'_observe_first_commit';
        $until(static fn()=>LabW05::exists($scenario.'-A.committed.json')&&LabW05::exists($scenario.'-B.locked.json'));
        $afterA=LabW05::snapshot($observer);
        LabW05::put($scenario.'.after-A.json',['utc'=>LabW05::clock(),'snapshot'=>$afterA]);
        $assert(!LabW05::exists($scenario.'-B.committed.json'),$scenario.'_b_paused_after_acquiring_mutex');
                $expectedAfterA=$scenario==='cancellation_first'?'0.00':($scenario==='valid'?'120.00':'20.00');
        $assert(LabW05::row($observer,'cuentas_por_pagar',$item)['saldo_pendiente']===$expectedAfterA,$scenario.'_observer_sees_only_first_commit');
        LabW05::put($scenario.'.continue-B.json',['utc'=>LabW05::clock(),'after_a_observation_saved'=>true]);
        $until(static fn()=>LabW05::exists($scenario.'-A.result.json')&&LabW05::exists($scenario.'-B.result.json'));
        $ra=LabW05::read($scenario.'-A.result.json'); $rb=LabW05::read($scenario.'-B.result.json');
        $assert($ra['status']==='finished'&&$rb['status']==='finished',$scenario.'_both_operations_finished');
        $expectedB=match($scenario) {'incompatible'=>'rejected_overpayment','valid'=>'committed','payment_first'=>'rejected_has_payment','cancellation_first'=>'rejected_cancelled'};
        $assert($ra['outcome']==='committed'&&$rb['outcome']===$expectedB,$scenario.'_coherent_business_results');
        foreach (['A'=>$ra,'B'=>$rb] as $role=>$r) {
            $assert($r['transaction_level']===0&&!$r['pdo_in_transaction'],$scenario.'_'.$role.'_zero_transaction_level');
            $assert($r['sql_errors']===[],$scenario.'_'.$role.'_no_sqlstate_errors');
            $starts=array_values(array_filter($r['trace'],static fn($e)=>$e['event']==='transaction_begin'&&$e['level']===1));
            $assert(count($starts)===1,$scenario.'_'.$role.'_no_commercial_retry');
        }
        $after=LabW05::snapshot($observer);
        $assert($a['ap_id']===$item&&$b['ap_id']===$item,$scenario.'_same_cxp_mutex');
        $assert(count($after['purchase_invoices'])===count($before['purchase_invoices'])&&count($after['purchase_invoice_lines'])===count($before['purchase_invoice_lines']),$scenario.'_no_duplicate_purchase_documents');
        if ($scenario!=='cancellation_first') {
            $balance=$scenario==='valid'?'40.00':'20.00'; $count=$scenario==='valid'?2:1; $paid=$scenario==='valid'?'160.00':'80.00';
            $paymentAudit=LabW05::paymentCheck($observer,$after,$item,$balance,$count,$paid);
            $assert($paymentAudit['debt']['saldo_pendiente']===$balance,$scenario.'_correct_balance_after_current_read');
            $assert($paymentAudit['debt']['estado']==='parcial',$scenario.'_partial_state');
            $assert(count($paymentAudit['receipts'])===$count,$scenario.'_only_valid_receipts');
            $assert(count($after['pagos_proveedor'])===count($before['pagos_proveedor'])+$count,$scenario.'_no_extra_receipt');
            $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+$count&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+2*$count,$scenario.'_only_complete_payment_journals');
            $assert(LabW05::physical($after)===LabW05::physical($before),$scenario.'_payments_and_rejected_cancellation_do_not_change_inventory');
            if ($scenario==='valid') {
                $assert($paymentAudit['receipts'][0]['receipt']['id']!==$paymentAudit['receipts'][1]['receipt']['id'],'valid_distinct_receipt_ids');
                $assert($paymentAudit['receipts'][0]['entry']['numero_asiento']!==$paymentAudit['receipts'][1]['entry']['numero_asiento'],'valid_distinct_same_second_journal_numbers');
            } else {
                $assert($after===$afterA,$scenario.'_rejected_second_operation_changed_no_rows');
            }
        } else {
            $debt=LabW05::row($observer,'cuentas_por_pagar',$item); $doc=LabW05::row($observer,'purchase_invoices',(int)$case['invoice']);
            $assert($debt['estado']==='anulada'&&$debt['saldo_pendiente']==='0.00'&&$debt['monto_original']==='100.00','cancel_first_obligation_cancelled_not_resurrected');
            $assert($doc['estado']==='anulada','cancel_first_purchase_cancelled');
            $stock=LabW05::row($observer,'items',(int)$case['item']);
            $assert((int)$stock['existencia_actual']===0&&$stock['current_volume']==='0.00','cancel_first_stock_reversed');
            $lots=LabW05::rows($after,'lotes','item_id',(int)$case['item']);
            $assert(count($lots)===1&&$lots[0]['cantidad_disponible']==='0.0000'&&$lots[0]['cantidad_entrada']==='5.0000','cancel_first_lot_preserved_exhausted');
            $ledger=LabW05::rows($after,'stock_ledger_entries','item_id',(int)$case['item']);
            $assert(count($ledger)===2&&$ledger[0]===LabW05::rows($before,'stock_ledger_entries','item_id',(int)$case['item'])[0],'cancel_first_original_ledger_immutable');
            $assert($ledger[1]['origen']==='anulacion_compra'&&(int)$ledger[1]['referencia_id']===(int)$case['invoice']&&$ledger[1]['cantidad']==='-5.0000'&&$ledger[1]['valor']==='-100.00'&&$ledger[1]['saldo_cantidad']==='0.0000'&&$ledger[1]['saldo_valor']==='0.00','cancel_first_documented_reversal_zero_balance');
            $assert(LabW05::rows($after,'pagos_proveedor','cuenta_por_pagar_id',$item)===[],'cancel_first_no_payment_receipt');
            $assert($after['pagos_proveedor']===$before['pagos_proveedor'],'cancel_first_no_receipts_anywhere');
            $entries=array_values(array_filter($after['asientos_contables'],static fn($e)=>$e['numero_asiento']==='REINV-COM-'.str_pad((string)$case['invoice'],4,'0',STR_PAD_LEFT)));
            $assert(count($entries)===1,'cancel_first_one_reversal_journal');
            $lines=LabW05::journal($observer,(int)$entries[0]['id']);
            $assert($lines===[['codigo'=>'1.1.4','debe'=>'0.00','haber'=>'100.00'],['codigo'=>'2.1.1','debe'=>'100.00','haber'=>'0.00']],'cancel_first_exact_mirror_journal');
            $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+1&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+2,'cancel_first_no_payment_journal_or_orphans');
            $assert($after===$afterA,'cancel_first_rejected_payment_changed_no_rows');
            $paymentAudit=['debt'=>$debt,'purchase'=>$doc,'ledger'=>$ledger,'lots'=>$lots,'reversal'=>$entries[0],'lines'=>$lines];
        }
        $statusAfter=LabW05::status($runtime);
        $assert($statusAfter['Innodb_row_lock_current_waits']===0&&$statusAfter['Innodb_row_lock_waits']>$statusBefore['Innodb_row_lock_waits'],$scenario.'_wait_counter_increased_and_cleared');
        $assert(LabW05::historical($observer),$scenario.'_historical_documents_identical');
        $results[$scenario]=['workers'=>['A'=>$ra,'B'=>$rb],'spawned'=>['A'=>$processA,'B'=>$processB],'wait_before'=>$statusBefore,'wait_witness'=>$witness,'wait_after'=>$statusAfter,'snapshot_before'=>$before,'snapshot_after_a'=>$afterA,'snapshot_final'=>$after,'audit'=>$paymentAudit,'case'=>$case];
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
    $stage='final_integrity'; $final=LabW05::snapshot($observer);
    // Same body as the successful incompatible payment: rejected by current balance,
    // not by an idempotency key. Execute only this harmless rejected repeat.
    require_once __DIR__.'/bootstrap-w05.php';
    [$repeatConnection]=labW05Application($runtime,5001,'repeat-overpay');
    $beforeRepeat=$final; $overpayRejected=false;
    try { app(\App\Services\PagoProveedorService::class)->registrar((int)$prepared['cases']['incompatible']['ap'],'80.00','efectivo',5001); }
    catch (\App\Exceptions\ContabilidadException $e) { $overpayRejected=str_contains($e->getMessage(),'supera el saldo'); }
    $assert($overpayRejected,'repeated_80_request_rejected_by_balance_20');
    $assert(LabW05::snapshot($observer)===$beforeRepeat,'repeated_overpayment_changed_no_rows');
    $assert($repeatConnection->transactionLevel()===0&&!$runtime->inTransaction(),'repeated_overpayment_zero_level');
    LabW05::paymentCheck($observer,$final,(int)$prepared['cases']['ordinary']['ap'],'120.00',1,'80.00');
    LabW05::paymentCheck($observer,$final,(int)$prepared['cases']['repeated']['ap'],'60.00',2,'40.00');
    $assert(LabW05::row($observer,'cuentas_por_pagar',(int)$prepared['cases']['rollback']['ap'])['saldo_pendiente']==='200.00','rollback_obligation_still_untouched');
    $assert(count(array_filter($final['items'],static fn($r)=>(int)$r['existencia_actual']<0))===0,'no_negative_stock_any_lab_item');
    $assert((int)$runtime->query('SELECT @@foreign_key_checks')->fetchColumn()===1,'foreign_keys_remained_enabled');
    $assert(LabW05::historical($observer),'w01_w04_rows_identical_final');
    $assert(!$observer->inTransaction()&&!$runtime->inTransaction(),'monitor_observer_no_transaction_left');
    echo json_encode(['status'=>'passed','run'=>LabW05::RUN,'assertions'=>count($checks),'total_assertions'=>count($checks)+$sequential['assertions'],'checks'=>$checks,'coordinator_pid'=>getmypid(),'monitor_connection_id'=>$monitorId,'observer_connection_id'=>$observerId,'runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer'),'sequential_assertions'=>$sequential['assertions'],'idempotency_supported'=>false,'scenarios'=>$results,'final_snapshot'=>$final,'historical_unchanged'=>true,'no_automatic_retries'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    if (!LabW05::exists('abort.json')) { LabW05::put('abort.json',['utc'=>LabW05::clock(),'stage'=>$stage]); }
    $failure=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks),'completed_scenarios'=>$results];
    if (get_class($e)===RuntimeException::class) { $failure['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w05-failure.json',json_encode($failure,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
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
