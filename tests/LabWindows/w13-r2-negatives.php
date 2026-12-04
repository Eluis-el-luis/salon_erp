<?php
declare(strict_types=1);
// Included only after principal success; all invalid mutations are own-fixture and rolled back.
$stage='negative_fixture_preparation';$start('negative_fixture_preparation');
$unit=W13R2::fixture($observer,(int)$principal['documents']['provider'],'NEG-UNIT');
$legacy=W13R2::fixture($observer,(int)$principal['documents']['provider'],'NEG-LEGACY',false);
$documents=['unit'=>$unit,'legacy'=>$legacy];
$negative=static function(string$name,Closure$operation,?Closure$setup=null)use($connection,$runtime,$observer,$start,&$results,&$stage):void{
    $stage='negative_'.$name;$before=W13R2::snapshot($observer);$start($name);$connection->beginTransaction();
    try{
        if($setup)$setup();$writerBefore=W13R2::snapshot($runtime);$outcome=$operation();
        W13R2::check($outcome['rejected']===true,$name.'_rejected');
        W13R2::check(W13R2::snapshot($runtime)===$writerBefore,$name.'_no_partial_business_writes');
        W13R2::check(W13R2::snapshot($observer)===$before,$name.'_observer_unchanged_during_transaction');
        $results[$name]=$outcome;
    }finally{while($connection->transactionLevel()>0)$connection->rollBack();}
    W13R2::check(W13R2::snapshot($observer)===$before&&!$runtime->inTransaction()&&!$observer->inTransaction(),$name.'_rollback_no_residue');
};
$annul=static function(int$sale,array$extra=[],?string$alternatePin=null)use($pin,$session):array{
    try{$response=app(\App\Http\Controllers\VentaController::class)->anular(W13R2::annulRequest($sale,$alternatePin??$pin,$extra),$sale);return ['rejected'=>$session->has('error')||$session->has('errors'),'status'=>$response->getStatusCode(),'error'=>$session->get('error'),'errors'=>$session->get('errors')?->toArray()];}
    catch(\Illuminate\Validation\ValidationException$e){return ['rejected'=>true,'type'=>get_class($e),'validation_fields'=>array_keys($e->errors())];}
};
$negative('F1a_legacy',fn()=>$annul($legacy['sale']));
$negative('incomplete_allocation',fn()=>$annul($unit['sale']),static function()use($runtime,$unit):void{$q=$runtime->prepare('UPDATE stock_unit_lot_allocations SET units_delta=-1,units_after=4 WHERE sale_id=?');$q->execute([$unit['sale']]);});
$negative('CMV_monetary_mismatch',fn()=>$annul($unit['sale']),static function()use($runtime,$unit):void{
    foreach(['UPDATE stock_unit_movements SET value_delta=-30.00 WHERE sale_id=?','UPDATE stock_unit_lot_allocations SET value_delta=-30.00 WHERE sale_id=?','UPDATE stock_ledger_entries SET valor=-30.00 WHERE referencia_tipo=\'venta\' AND referencia_id=? AND origen=\'venta\'']as$sql){$q=$runtime->prepare($sql);$q->execute([$unit['sale']]);}
});
$negative('incomplete_physical_evidence',fn()=>$annul($unit['sale'],['verification_reference'=>'']));
$wrong=$pin==='999999'?'100000':(string)((int)$pin+1);$negative('invalid_PIN',fn()=>$annul($unit['sale'],[],$wrong));unset($wrong);
$negative('repeat_annul',fn()=>$annul((int)$principal['documents']['sale']));
$negative('client_selected_origin',fn()=>$annul($unit['sale'],['lote_id'=>1,'cost'=>'0.01','amount'=>'0.01']));
$negative('capability_closed',static function()use($annul,$unit):array{config(['salon.unit_inventory.enabled'=>false]);try{return $annul($unit['sale']);}finally{config(['salon.unit_inventory.enabled'=>true]);}});
$negative('capability_other_connection',static function()use($annul,$unit,$provider,$runtime,$schema,$os,$hashes):array{
    $other=new \Illuminate\Database\MySqlConnection($runtime,'salon_lab_core','',['name'=>'lab','driver'=>'mysql']);$unbound=new LabUnitInventoryAuthorization($runtime,$other,$schema,$os,$hashes);app()->instance(\App\Contracts\UnitInventoryAuthorization::class,$unbound);
    try{return $annul($unit['sale']);}finally{app()->instance(\App\Contracts\UnitInventoryAuthorization::class,$provider);}
});
$negative('unrepresentable_mixed_part',static function()use($unit):array{
    $request=W13R2::saleRequest($unit['item']);$cart=$request->input('cart');$line=$cart[0];$line['stylist_id']=W13R2::ACTOR;$request->merge(['cart'=>[$cart[0],$line]]);
    $response=app(\App\Http\Controllers\VentaController::class)->store($request);return ['rejected'=>$response->getStatusCode()===422,'status'=>$response->getStatusCode(),'body'=>$response->getData(true)];
});
$sqlNegative=static function(string$sql,array$params,string$state,int$code)use($runtime):array{
    try{$q=$runtime->prepare($sql);$q->execute($params);return ['rejected'=>false];}catch(PDOException$e){return ['rejected'=>($e->errorInfo[0]??null)===$state&&(int)($e->errorInfo[1]??0)===$code,'SQLSTATE'=>$e->errorInfo[0]??null,'driver_code'=>$e->errorInfo[1]??null,'constraint_message'=>$e->errorInfo[2]??null];}
};
$negative('CHECK_effective',fn()=>$sqlNegative('UPDATE stock_unit_lot_allocations SET units_delta=0 WHERE sale_id=?',[$unit['sale']],'HY000',3819));
$negative('FK_cross_item_effective',fn()=>$sqlNegative('UPDATE stock_unit_lot_allocations SET item_id=? WHERE sale_id=?',[(int)$principal['documents']['item'],$unit['sale']],'23000',1452));
$negative('UNIQUE_source_effective',fn()=>$sqlNegative('INSERT INTO stock_unit_movements (stock_ledger_entry_id,sale_id,sale_detail_id,item_id,quantity_delta,value_delta,inventory_account_id,reverses_movement_id,created_at,updated_at) SELECT stock_ledger_entry_id,sale_id,sale_detail_id,item_id,quantity_delta,value_delta,inventory_account_id,reverses_movement_id,created_at,updated_at FROM stock_unit_movements WHERE sale_id=?',[$unit['sale']],'23000',1062));
$results['commission_paid']=['executed'=>false,'reason'=>'Ordinary product fixtures have no paid commission; generating payroll or fabricating a paid commission is outside this focalized preparation. Existing guard not bypassed.'];
