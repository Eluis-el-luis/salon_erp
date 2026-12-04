<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w13-r2.php';
use App\Services\{UnitInventoryGate,UnitInventoryService};
use App\Contracts\UnitInventoryAuthorization;
use App\Support\InventoryDecimal as D;

$phase='input';$stage='input';$runtime=null;$observer=null;$connection=null;$pinInstalled=false;$active=null;$traces=[];$documents=[];$results=[];$pin=null;$provider=null;$pre=null;
try{
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$input['phase'];$os=$input['os'];
    W13R2::check(in_array($phase,['preflight','principal','negatives','rollback'],true),'phase_allowlist');
    W13R2::check($os['uuid']===W13R1Contract::UUID&&$os['bind']==='127.0.0.1'&&$os['port']===3317,'OS_approved_identity');
    $stage='SQL_identity';$runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$input['observer']);unset($input);
    $identities=['runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer')];
    $connections=['writer'=>(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(),'observer'=>(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn()];W13R2::check($connections['writer']!==$connections['observer'],'independent_PDOs');
    $hashes=W13R2::hashes();$schema=LabW13::metadata($observer);
    $r1b=dirname(__DIR__,2).'/docs/lab-w13-r1b/verify.json';
    W13R2::check(strtoupper(hash_file('sha256',$r1b))==='4B94E32088AE16DC965080FBF5FDD1FA460768F0567FDC36CCA62DB772E05212'&&hash_file('sha256',$r1b)===hash_file('sha256',LabIdentity::ROOT.'/evidence/w13-r1b-verify.json'),'R1B_final_evidence_pinned_local_external');
    $installed=json_decode(file_get_contents($r1b),true,512,JSON_THROW_ON_ERROR);W13R2::check($schema===$installed['metadata'],'all_schema_definitions_match_R1B');
    [$connection,$session,$logger]=labW13R2Application($runtime);
    $free=static fn()=>!$runtime->inTransaction()&&!$observer->inTransaction()&&$connection->transactionLevel()===0;
    $connection->beforeExecuting(static function($sql,$bindings,$db)use(&$active,&$traces):void{if($active!==null)$traces[$active]['attempts'][]=['sql'=>$sql,'level'=>$db->transactionLevel(),'PDO_in_transaction'=>$db->getPdo()->inTransaction()];});
    $connection->listen(static function($event)use(&$active,&$traces):void{if($active!==null)$traces[$active]['executed'][]=['sql'=>$event->sql,'level'=>$event->connection->transactionLevel(),'PDO_in_transaction'=>$event->connection->getPdo()->inTransaction(),'milliseconds'=>$event->time];});
    foreach([\Illuminate\Database\Events\TransactionBeginning::class=>'begin',\Illuminate\Database\Events\TransactionCommitted::class=>'commit',\Illuminate\Database\Events\TransactionRolledBack::class=>'rollback']as$event=>$label)$connection->getEventDispatcher()->listen($event,static function($e)use(&$active,&$traces,$label):void{if($active!==null)$traces[$active]['transactions'][]=['event'=>$label,'level'=>$e->connection->transactionLevel(),'PDO_in_transaction'=>$e->connection->getPdo()->inTransaction(),'utc'=>gmdate('c')];});
    $start=static function(string$label)use(&$active,&$traces,$session,$logger):void{$active=$label;$traces[$label]=['attempts'=>[],'executed'=>[],'transactions'=>[]];$session->forget(['success','error','errors']);$logger->clear();};
    if($phase==='preflight'){
        $stage='complete_schema_and_history';$baseline=W13R2::snapshot($observer);
        W13R1::state($observer,W13R1Contract::build(),20,json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w13/inspection.json'),true,512,JSON_THROW_ON_ERROR)['metadata']);
        W13R2::history($observer,$baseline);W13R2::check(count($baseline)===42&&!$baseline['stock_unit_movements']&&!$baseline['stock_unit_lot_allocations'],'42_tables_and_empty_unit_trace');
        W13R2::check(!in_array(W13R2::ACTOR,array_column($baseline['users'],'id'),true),'new_actor_ID_free');
        $stage='closed_gate_and_capability_probes';$before=W13R2::snapshot($observer);$start('gate_closed');$connection->beginTransaction();
        try{$closed=false;try{app(UnitInventoryGate::class)->assertAvailable();}catch(\App\Exceptions\ContabilidadException){$closed=true;}W13R2::check($closed,'default_closed_gate_domain_rejection');}finally{$connection->rollBack();}
        $provider=new LabUnitInventoryAuthorization($runtime,$connection,$schema,$os,$hashes);app()->instance(UnitInventoryAuthorization::class,$provider);config(['salon.unit_inventory.enabled'=>true]);
        $connection->beginTransaction();try{
            $provider->assertFor($connection);W13R2::check($provider->calls===1,'typed_capability_real_SQL_identity_and_schema');
            $other=new \Illuminate\Database\MySqlConnection($observer,'salon_lab_core','',['name'=>'unbound','driver'=>'mysql']);$rejected=false;try{$provider->assertFor($other);}catch(RuntimeException){$rejected=true;}W13R2::check($rejected,'capability_rejects_other_connection');
            $rejected=false;try{app('db')->connection('mysql');}catch(RuntimeException){$rejected=true;}W13R2::check($rejected,'alternative_configuration_rejected');
            $rejected=false;try{$connection->reconnect();}catch(RuntimeException){$rejected=true;}W13R2::check($rejected&&$connection->getPdo()===$runtime,'reconnection_forbidden_without_PDO_change');
        }finally{$connection->rollBack();config(['salon.unit_inventory.enabled'=>false]);app()->forgetInstance(UnitInventoryAuthorization::class);}
        W13R2::check(W13R2::snapshot($observer)===$before&&$free(),'capability_probes_zero_writes_and_zero_transactions');
        $result=['status'=>'passed','phase'=>$phase,'baseline_snapshot'=>$baseline,'artifact_hashes'=>$hashes,'metadata'=>$schema,'show_create'=>W13R1::show($observer),'identities'=>$identities,'connections'=>$connections,'os'=>$os,'capability_calls'=>$provider->calls,'business_operations'=>0,'historical_unchanged'=>true,'expectations'=>['before'=>['units'=>8,'value_cents'=>31000,'average'=>'38.750000','lots'=>['3.0000','5.0000'],'CMV_cents'=>4000,'GL_cents'=>31000],'after'=>['units'=>10,'value_cents'=>35000,'average'=>'35.000000','lots'=>['5.0000','5.0000'],'CMV_reverse_cents'=>4000,'GL_cents'=>35000,'difference_cents'=>0]]];
    }else{
        $pre=W13R2::load('preflight');W13R2::check($pre['status']==='passed'&&$pre['artifact_hashes']===$hashes,'preflight_and_historical_hash_seal');W13R2::history($observer,$pre['baseline_snapshot']);
        $provider=new LabUnitInventoryAuthorization($runtime,$connection,$schema,$os,$hashes);app()->instance(UnitInventoryAuthorization::class,$provider);config(['salon.unit_inventory.enabled'=>true]);
        if($phase==='principal'){
            $stage='prepare_new_fixtures';W13R2::check(W13R2::snapshot($observer)===$pre['baseline_snapshot'],'principal_pristine_preflight_snapshot');
            $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (13201,'alvaro',1)");
            \App\Models\SesionCaja::create(['user_id'=>W13R2::ACTOR,'fecha_apertura'=>'2027-01-07 12:00:00','monto_apertura'=>'0.00','estado'=>'abierta']);
            $supplier=\App\Models\Proveedor::create(['name'=>W13R2::RUN.' synthetic supplier','notes'=>W13R2::RUN,'credit_days'=>30,'is_active'=>true]);$documents['provider']=$supplier->id;
            $start('article');app(\App\Http\Controllers\InventarioController::class)->store(\Illuminate\Http\Request::create('/inventario','POST',['codigo'=>W13R2::RUN,'producto'=>W13R2::RUN.' ordinary product','type'=>'producto_venta','precio_c'=>'100.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$supplier->id]));
            $q=$observer->prepare('SELECT id FROM items WHERE codigo=?');$q->execute([W13R2::RUN]);$item=(int)$q->fetchColumn();$documents['item']=$item;
            $empty=LabW11::row($observer,'items',$item);W13R2::check((int)$empty['existencia_actual']===0&&$empty['current_volume']==='0.00','real_item_initially_empty');
            $stage='initial_real_purchase';$start('initial_purchase');$initial=W13R2::purchase($supplier->id,$item,'INITIAL','20.000000','2027-01-07');$documents['initial_invoice']=$initial->id;
            W13R2::check((int)LabW11::row($observer,'items',$item)['existencia_actual']===5,'real_purchase_five_units');
            $stage='prospective_real_sale';$start('prospective_sale');$response=app(\App\Http\Controllers\VentaController::class)->store(W13R2::saleRequest($item));$body=$response->getData(true);$results['sale_response']=['status'=>$response->getStatusCode(),'body'=>$body];
            W13R2::check($response->getStatusCode()===201&&isset($body['sale_id']),'prospective_store_success_201');$sale=(int)$body['sale_id'];$documents['sale']=$sale;
            $sold=W13R2::snapshot($observer);$source=array_values(array_filter($sold['stock_unit_movements'],fn($r)=>(int)$r['sale_id']===$sale));$allocation=array_values(array_filter($sold['stock_unit_lot_allocations'],fn($r)=>(int)$r['sale_id']===$sale));
            W13R2::check(count($source)===1&&count($allocation)===1,'one_original_movement_and_allocation');
            $detail=LabW11::rows($sold,'sale_details','sale_id',$sale);$ledger=LabW11::rows($sold,'stock_ledger_entries','item_id',$item);$lots=LabW11::rows($sold,'lotes','item_id',$item);
            W13R2::check(count($detail)===1&&count($ledger)===2&&$ledger[1]['valor']==='-40.00'&&(int)$source[0]['stock_ledger_entry_id']===(int)$ledger[1]['id']&&(int)$source[0]['sale_detail_id']===(int)$detail[0]['id']&&(int)$source[0]['quantity_delta']===-2&&$source[0]['value_delta']==='-40.00','exact_source_detail_ledger_quantity_and_value');
            W13R2::check((int)$allocation[0]['unit_movement_id']===(int)$source[0]['id']&&(int)$allocation[0]['lote_id']===(int)$lots[0]['id']&&(int)$allocation[0]['units_before']===5&&(int)$allocation[0]['units_after']===3&&$allocation[0]['value_delta']==='-40.00','source_FIFO_lot_and_value_recorded');
            $paid=LabW11::row($observer,'sales',$sale);$payments=LabW11::rows($sold,'pagos','venta_id',$sale);
            W13R2::check($paid['status']==='pagada'&&(int)$paid['unit_inventory_version']===1&&count($payments)===1&&$payments[0]['valor_nio']==='200.00'&&$payments[0]['moneda']==='nio','paid_NIO_prospective_document_and_payment');
            $stage='later_real_purchase';\Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-08 12:00:00','America/Managua'));$start('later_purchase');$later=W13R2::purchase($supplier->id,$item,'LATER','50.000000','2027-01-08');$documents['later_invoice']=$later->id;
            $purchaseIds=[(int)$initial->asiento_contable_id,(int)$later->asiento_contable_id];$journalIds=W13R2::journalIds($observer,$sale,$purchaseIds);$before=W13R2::position($observer,$item,$journalIds);$beforeSnapshot=W13R2::snapshot($observer);$results['before_annul']=$before;
            W13R2::check((int)$before['item']['existencia_actual']===8&&$before['item']['costo_promedio']==='38.750000'&&end($before['ledger'])['saldo_valor']==='310.00'&&$before['GL_cents']===31000,'before_annul_eight_310_average38_75_and_GL310');
            W13R2::check(array_column($before['lots'],'cantidad_disponible')===['3.0000','5.0000'],'before_annul_FIFO_lots_three_five');
            $stage='install_ephemeral_synthetic_PIN';$pin=(string)random_int(100000,999999);$q=$runtime->prepare('UPDATE users SET pin_seguridad=? WHERE id=?');$q->execute([\Illuminate\Support\Facades\Hash::make($pin),W13R2::ACTOR]);$pinInstalled=true;
            $stage='real_prospective_annul';\Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-09 12:00:00','America/Managua'));$start('annul');$response=app(\App\Http\Controllers\VentaController::class)->anular(W13R2::annulRequest($sale,$pin),$sale);$results['annul_response']=['status'=>$response->getStatusCode(),'success'=>$session->get('success'),'error'=>$session->get('error'),'errors'=>$session->get('errors')?->toArray()];
            W13R2::check($session->has('success')&&!$session->has('error'),'real_annul_controller_success');
            $afterSnapshot=W13R2::snapshot($observer);$after=W13R2::position($observer,$item,W13R2::journalIds($observer,$sale,$purchaseIds));$results['after_annul']=$after;
            W13R2::check((int)$after['item']['existencia_actual']===10&&$after['item']['costo_promedio']==='35.000000'&&end($after['ledger'])['saldo_valor']==='350.00'&&$after['GL_cents']===35000,'after_annul_ten_350_average35_GL350');
            W13R2::check(array_column($after['lots'],'cantidad_disponible')===['5.0000','5.0000'],'returned_to_original_lot_five_five');
            $inverse=array_values(array_filter($afterSnapshot['stock_unit_movements'],fn($r)=>(int)$r['sale_id']===$sale&&$r['reverses_movement_id']!==null));$inverseA=array_values(array_filter($afterSnapshot['stock_unit_lot_allocations'],fn($r)=>(int)$r['sale_id']===$sale&&$r['reverses_allocation_id']!==null));
            W13R2::check(count($inverse)===1&&count($inverseA)===1&&(int)$inverse[0]['reverses_movement_id']===(int)$source[0]['id']&&$inverse[0]['value_delta']==='40.00'&&(int)$inverse[0]['quantity_delta']===2&&(int)$inverseA[0]['reverses_allocation_id']===(int)$allocation[0]['id']&&(int)$inverseA[0]['lote_id']===(int)$allocation[0]['lote_id'],'exact_inverse_source_lot_quantity_value');
            $annulled=LabW11::row($observer,'sales',$sale);$evidence=json_decode($annulled['unit_return_evidence'],true,512,JSON_THROW_ON_ERROR);W13R2::check($annulled['status']==='anulada'&&$evidence['version']===1&&$evidence['refund_disbursed']===false&&$evidence['supervisor_id']===W13R2::ACTOR,'persisted_versioned_receipt_no_refund_disbursement');
            foreach(['pagos','sale_details']as$t)W13R2::check($afterSnapshot[$t]===$beforeSnapshot[$t],'original_'.$t.'_unchanged');
            foreach(['stock_ledger_entries','stock_unit_movements','stock_unit_lot_allocations','asientos_contables','detalle_asientos']as$t)foreach($beforeSnapshot[$t]as$row){$match=array_values(array_filter($afterSnapshot[$t],fn($r)=>$r['id']===$row['id']));W13R2::check($match===[$row],'original_row_preserved_'.$t.'_'.$row['id']);}
            $results['sources']=$source;$results['allocations']=$allocation;$results['inverses']=$inverse;$results['inverse_allocations']=$inverseA;$results['receipt']=$evidence;
            $auth=[];foreach($logger->getRecords()as$record)if($record->message==='Acción crítica autorizada con PIN de supervisor')$auth[]=array_intersect_key($record->context,array_flip(['usuario_accion','autorizado_por','rol_autorizador','modo']));W13R2::check(count($auth)===1,'real_supervisor_PIN_authorization_logged');$results['PIN_authorization']=$auth;
        }else{
            $principal=W13R2::load('principal');W13R2::check($principal['status']==='passed','principal_passed_before_later_stage');
            if($phase==='rollback'){W13R2::check(W13R2::load('negatives')['status']==='passed','negatives_passed_before_rollback');}
            \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2027-01-09 18:00:00','America/Managua'));
            $pin=(string)random_int(100000,999999);$q=$runtime->prepare('UPDATE users SET pin_seguridad=? WHERE id=?');$q->execute([\Illuminate\Support\Facades\Hash::make($pin),W13R2::ACTOR]);$pinInstalled=true;
            if($phase==='negatives')require __DIR__.'/w13-r2-negatives.php';
            else require __DIR__.'/w13-r2-rollback.php';
        }
        $stage='cleanup_and_preservation';if($pinInstalled){$q=$runtime->prepare('UPDATE users SET pin_seguridad=NULL WHERE id=?');$q->execute([W13R2::ACTOR]);$pinInstalled=false;}$pin=null;
        W13R2::check($free(),'Laravel_and_both_PDO_transaction_level_zero');W13R2::history($observer,$pre['baseline_snapshot']);W13R2::check(W13R2::hashes()===$hashes,'all_protected_hashes_unchanged');
        $result=['status'=>'passed','phase'=>$phase,'documents'=>$documents,'results'=>$results,'final_snapshot'=>W13R2::snapshot($observer),'artifact_hashes'=>$hashes,'identities'=>$identities,'connections'=>$connections,'os'=>$os,'capability_calls'=>$provider->calls,'historical_unchanged'=>true];
    }
    config(['salon.unit_inventory.enabled'=>false]);app()->forgetInstance(UnitInventoryAuthorization::class);
    $result+=['run'=>W13R2::RUN,'capability_disabled_at_exit'=>true,'assertions_passed'=>count(array_filter(W13R2::$checks,fn($r)=>$r['passed'])),'assertions_failed'=>0,'checks'=>W13R2::$checks,'traces'=>$traces];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable$e){
    if($connection)try{while($connection->transactionLevel()>0)$connection->rollBack();}catch(Throwable){}if($runtime&&$runtime->inTransaction())try{$runtime->rollBack();}catch(Throwable){}
    if($pinInstalled&&$runtime)try{$q=$runtime->prepare('UPDATE users SET pin_seguridad=NULL WHERE id=?');$q->execute([W13R2::ACTOR]);$pinInstalled=false;}catch(Throwable){}
    $pin=null;if($connection){config(['salon.unit_inventory.enabled'=>false]);app()->forgetInstance(UnitInventoryAuthorization::class);}
    $failure=['status'=>'stopped','phase'=>$phase,'stage'=>$stage,'type'=>get_class($e),'reason'=>$e instanceof \Illuminate\Database\QueryException?'SQL operation failed; sanitized driver evidence below':$e->getMessage(),'SQLSTATE'=>$e instanceof PDOException||$e instanceof \Illuminate\Database\QueryException?($e->errorInfo[0]??null):null,'driver_code'=>$e instanceof PDOException||$e instanceof \Illuminate\Database\QueryException?($e->errorInfo[1]??null):null,'source'=>basename($e->getFile()),'line'=>$e->getLine(),'documents'=>$documents,'results'=>$results,'connections'=>$connections??null,'capability_calls'=>$provider?->calls,'checks'=>W13R2::$checks,'traces'=>$traces,'PIN_removed'=>!$pinInstalled,'assertions_passed'=>count(array_filter(W13R2::$checks,fn($r)=>$r['passed'])),'assertions_failed'=>1];
    if($observer)try{$failure['actual_snapshot']=W13R2::snapshot($observer);$failure['identity']=LabIdentity::verify($observer,'lab_w01_observer');$failure['metadata']=LabW13::metadata($observer);$failure['transactions']=['writer'=>$runtime?->inTransaction(),'observer'=>$observer->inTransaction(),'Laravel'=>$connection?->transactionLevel()];if($pre){W13R2::history($observer,$pre['baseline_snapshot']);$failure['historical_unchanged']=true;}$failure['artifact_hashes']=W13R2::hashes();}catch(Throwable$secondary){$failure['inspection_error_type']=get_class($secondary);}
    echo json_encode($failure,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}
