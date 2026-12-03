<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w05.php';
$stage='identity'; $checks=[];
$assert=static function(bool $ok,string $name)use(&$checks):void { if (!$ok) { throw new RuntimeException('Assertion: '.$name); } $checks[]=$name; };
try {
    if (file_exists(LabIdentity::ROOT.'/evidence/w05-sequential.json')) { throw new RuntimeException('Sequential replay refused'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW05::tables()); LabW05::historical($observer);
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w05-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $assert(LabW05::snapshot($observer)===$prepared['snapshot'],'prepared_baseline_preserved');
    [$connection,$session]=labW05Application($runtime,5001,'sequential');
    $assert(!$runtime->inTransaction()&&!$observer->inTransaction(),'no_outer_transaction');
    $writerId=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(); $observerId=(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn();
    $assert($writerId!==$observerId,'independent_observer_connection');
    $service=app(\App\Services\PagoProveedorService::class);
    $stage='ordinary_controller'; $before=LabW05::snapshot($observer); $ap=$prepared['cases']['ordinary']['ap'];
    $response=(new \App\Http\Controllers\CuentaPorPagarController)->store(\Illuminate\Http\Request::create('/cuentas-por-pagar/abonar','POST',['cuenta_por_pagar_id'=>$ap,'monto'=>'80.00','forma_pago'=>'banco']),$service);
    $after=LabW05::snapshot($observer);
    $assert($response->getStatusCode()===302&&$session->has('success')&&!$session->has('errors'),'ordinary_controller_success');
    $ordinary=LabW05::paymentCheck($observer,$after,$ap,'120.00',1,'80.00');
    $assert($ordinary['receipts'][0]['receipt']['forma_pago']==='banco','ordinary_bank_method');
    $assert(LabW05::physical($after)===LabW05::physical($before),'ordinary_no_physical_effects');
    $assert(count($after['asientos_contables'])===count($before['asientos_contables'])+1&&count($after['detalle_asientos'])===count($before['detalle_asientos'])+2,'ordinary_only_one_complete_journal');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'ordinary_zero_transaction_level');
    $stage='same_request_repeated'; $ap=$prepared['cases']['repeated']['ap']; $beforeRepeat=$after;
    $r1=$service->registrar($ap,'20.00','efectivo',5001); $r2=$service->registrar($ap,'20.00','efectivo',5001);
    $afterRepeat=LabW05::snapshot($observer);
    $repeated=LabW05::paymentCheck($observer,$afterRepeat,$ap,'60.00',2,'40.00');
    $assert($r1->id!==$r2->id,'same_payload_creates_distinct_receipts');
    $assert($repeated['receipts'][0]['receipt']['fecha']===$repeated['receipts'][1]['receipt']['fecha'],'same_request_same_date');
    $assert($repeated['receipts'][0]['entry']['numero_asiento']!==$repeated['receipts'][1]['entry']['numero_asiento'],'same_second_unique_receipt_based_journal_numbers');
    $assert(LabW05::physical($afterRepeat)===LabW05::physical($beforeRepeat),'repeated_requests_no_physical_effects');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'repeated_zero_transaction_level');
    $stage='post_write_rollback'; $beforeFailure=$afterRepeat; $ap=$prepared['cases']['rollback']['ap']; $armed=true; $lineCount=0; $checkpoint=[];
    $connection->listen(static function(\Illuminate\Database\Events\QueryExecuted $event)use(&$armed,&$lineCount,&$checkpoint,$runtime,$observer,$connection,$beforeFailure,$ap):void {
        if (!$armed||!preg_match('/^insert into `detalle_asientos`/i',$event->sql)) { return; }
        if (++$lineCount!==2) { return; }
        $armed=false;
        $checkpoint=['reached'=>true,'transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'writer_snapshot'=>LabW05::snapshot($runtime),'writer_debt'=>LabW05::row($runtime,'cuentas_por_pagar',$ap),'observer_unchanged'=>LabW05::snapshot($observer)===$beforeFailure];
        throw new \Error('LAB_W05_POST_RECEIPT_BALANCE_JOURNAL_SENTINEL');
    });
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-02-10 15:00:00','America/Managua'));
    $caught=false;
    try { (new \App\Services\PagoProveedorService(new \App\Services\ContabilidadService))->registrar($ap,'80.00','efectivo',5001); }
    catch (\Error $e) { $caught=$e->getMessage()==='LAB_W05_POST_RECEIPT_BALANCE_JOURNAL_SENTINEL'; }
    finally { $armed=false; \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-02 15:00:00','America/Managua')); }
    $assert($caught&&($checkpoint['reached']??false),'post_write_error_sentinel_reached');
    $assert($checkpoint['transaction_level']===2&&$checkpoint['pdo_in_transaction'],'sentinel_inside_real_nested_transaction');
    $assert($checkpoint['writer_debt']['saldo_pendiente']==='120.00'&&$checkpoint['writer_debt']['estado']==='parcial','writer_saw_changed_balance');
    $assert(count($checkpoint['writer_snapshot']['pagos_proveedor'])===count($beforeFailure['pagos_proveedor'])+1,'writer_saw_inserted_receipt');
    $assert(count($checkpoint['writer_snapshot']['asientos_contables'])===count($beforeFailure['asientos_contables'])+1&&count($checkpoint['writer_snapshot']['detalle_asientos'])===count($beforeFailure['detalle_asientos'])+2,'writer_saw_journal_and_both_lines');
    $assert(count($checkpoint['writer_snapshot']['periodos_contables'])===count($beforeFailure['periodos_contables'])+1,'writer_saw_new_monthly_period');
    $assert($checkpoint['observer_unchanged'],'observer_saw_no_uncommitted_effects');
    $afterFailure=LabW05::snapshot($observer);
    $assert($afterFailure===$beforeFailure,'real_rollback_all_rows_including_period');
    $assert(LabW05::row($observer,'cuentas_por_pagar',$ap)['saldo_pendiente']==='200.00','rollback_original_balance_200');
    $assert($connection->transactionLevel()===0&&!$runtime->inTransaction(),'rollback_zero_transaction_level');
    $assert(LabW05::historical($observer),'w01_w04_unchanged');
    echo json_encode(['status'=>'passed','assertions'=>count($checks),'checks'=>$checks,'connections'=>['writer'=>$writerId,'observer'=>$observerId],'ordinary'=>$ordinary,'repeated_request_characterization'=>$repeated,'idempotency_supported'=>false,'rollback_checkpoint'=>$checkpoint,'final_snapshot'=>$afterFailure,'historical_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['status'=>'failed','stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine(),'assertions_completed'=>count($checks)];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w05-sequential-failure.json',json_encode($safe,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR));
    echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
