<?php
declare(strict_types=1);
final class W13R2Sentinel extends RuntimeException {}
$target=null;$hit=null;$baseline=null;$fixture=null;
$observe=static function(string$point)use(&$hit,&$target,&$baseline,&$fixture,$runtime,$observer,$connection):void{
    if($target!==$point)return;
    $writer=W13R2::snapshot($runtime);$outside=W13R2::snapshot($observer);
    $hit=['point'=>$point,'writer_snapshot'=>$writer,'observer_snapshot'=>$outside,'writer_changed'=>$writer!==$baseline,'observer_unchanged'=>$outside===$baseline,'Laravel_level'=>$connection->transactionLevel(),'writer_in_transaction'=>$runtime->inTransaction(),'observer_in_transaction'=>$observer->inTransaction()];
    $target=null;throw new W13R2Sentinel('LAB-W13-R2 sentinel '.$point);
};
$connection->listen(static function($event)use(&$target,$observe):void{
    if($target==='A'&&preg_match('/^insert into `stock_unit_lot_allocations`/i',$event->sql))$observe('A');
});
$connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitted::class,static function($event)use(&$target,$observe):void{
    // reversarVenta releases its nested level; the exterior PDO transaction is still open.
    if($target==='B'&&$event->connection->transactionLevel()===1&&$event->connection->getPdo()->inTransaction())$observe('B');
});
$connection->getEventDispatcher()->listen(\Illuminate\Database\Events\TransactionCommitting::class,static function($event)use(&$target,$observe):void{
    if($target==='C'&&$event->connection->transactionLevel()===1)$observe('C');
});
foreach(['A','B','C']as$point){
    $stage='rollback_prepare_'.$point;$start('prepare_rollback_'.$point);$fixture=W13R2::fixture($observer,(int)$principal['documents']['provider'],'RB-'.$point);$documents[$point]=$fixture;
    $baseline=W13R2::snapshot($observer);$target=$point;$hit=null;$stage='rollback_sentinel_'.$point;$start('rollback_'.$point);
    $response=app(\App\Http\Controllers\VentaController::class)->anular(W13R2::annulRequest($fixture['sale'],$pin),$fixture['sale']);$target=null;
    W13R2::check($hit!==null,'rollback_'.$point.'_sentinel_reached');
    W13R2::check($hit['writer_changed']&&$hit['observer_unchanged']&&$hit['writer_in_transaction']&&!$hit['observer_in_transaction']&&$hit['Laravel_level']===1,'rollback_'.$point.'_real_isolation_observed');
    $writerInverse=array_values(array_filter($hit['writer_snapshot']['stock_unit_lot_allocations'],fn($r)=>(int)$r['sale_id']===$fixture['sale']&&$r['reverses_allocation_id']!==null));
    W13R2::check(count($writerInverse)===1,'rollback_'.$point.'_inverse_allocation_was_written');
    if(in_array($point,['B','C'],true)){
        $revs=array_values(array_filter($hit['writer_snapshot']['asientos_contables'],fn($r)=>(int)$r['referencia_id']===$fixture['sale']&&str_starts_with($r['numero_asiento'],'REV-')));
        W13R2::check(count($revs)===2,'rollback_'.$point.'_two_REV_headers_written');
    }
    if($point==='C'){$sale=array_values(array_filter($hit['writer_snapshot']['sales'],fn($r)=>(int)$r['id']===$fixture['sale']))[0];W13R2::check($sale['status']==='anulada'&&$sale['unit_return_evidence']!==null,'rollback_C_state_and_evidence_written');}
    W13R2::check(W13R2::snapshot($observer)===$baseline&&W13R2::snapshot($runtime)===$baseline,'rollback_'.$point.'_full_snapshot_restored');
    W13R2::check($connection->transactionLevel()===0&&!$runtime->inTransaction()&&!$observer->inTransaction(),'rollback_'.$point.'_all_transactions_zero');
    $results[$point]=['hit'=>$hit,'response_status'=>$response->getStatusCode(),'controller_error'=>$session->get('error'),'complete_rollback'=>true];
}
