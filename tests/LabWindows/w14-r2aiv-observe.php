<?php
declare(strict_types=1);
require __DIR__.'/../Support/h04-f1a-bootstrap.php';
require __DIR__.'/../Support/CashDemoDoubles.php';
use App\Services\CashDemoDurable\{LaravelStore,ClosedContract};
use Illuminate\Database\MySqlConnection;
use Tests\Support\CashDemo\NoIoPdo;

final class CapturedDurableStatement extends RuntimeException{}
$c=new MySqlConnection(new NoIoPdo,'offline-capture','',['name'=>'capture','version'=>'8.4.3']);
$entries=[];$current='';$classification=[];$source=dirname(__DIR__,2).'/app/Services/CashDemoDurable/LaravelStore.php';
$c->beforeExecuting(function($sql,$bindings,$actual)use(&$entries,&$current,&$classification,$source):void{
    if($actual->transactionLevel()!==1||!$actual->getRawPdo()->inTransaction())throw new LogicException('Capture needs the simulated outer transaction');
    $method=null;
    foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)as$f)if(($f['class']??null)===LaravelStore::class&&in_array($f['function'],['read','insert','cas','serverUuid'],true)){$method=$f['function'];break;}
    $entries[]=['id'=>$current,'type'=>'query','status'=>'PENDING_SQL_ACREDITATION','operation'=>'CONTROL','sql'=>$sql,'normalized'=>ClosedContract::normalized($sql),
        'bindings'=>$bindings,'binding_types'=>array_map('get_debug_type',$bindings),'source'=>$source,'source_hash'=>hash_file('sha256',$source),'source_method'=>$method,
        'classification'=>$classification,'Laravel_level'=>$actual->transactionLevel(),'PDO_transaction'=>true,'transport_executed'=>false,
        'warning'=>'Observed actual LaravelStore emission with explicit synthetic IDs/values; no real target or permission.'];
    throw new CapturedDurableStatement;
});
$store=new LaravelStore($c,static function($conn,$verb,$table,$values,$where)use(&$classification):void{
    if(PDO::getAvailableDrivers()!==[]||$conn->getDatabaseName()!=='offline-capture')throw new LogicException('Offline capture only');
    $classification=['verb'=>$verb,'table'=>$table,'value_columns'=>array_keys($values),'predicate_columns'=>array_keys($where)];
});
$run=['run_uuid'=>'00000000-0000-4000-8000-000000000001','instance_uuid'=>'00000000-0000-4000-8000-000000000099','owner_id'=>7,'target_hash'=>str_repeat('a',64),
    'contract_hash'=>str_repeat('b',64),'protocol_version'=>2,'state'=>'PREPARED','generation'=>0,'cash_session_id'=>null,'pending_operation_id'=>null,'close_result'=>null];
$op=['operation_uuid'=>'00000000-0000-4000-8000-000000000002','run_id'=>101,'owner_id'=>7,'cash_session_id'=>null,'kind'=>'OPEN','claim_generation'=>1,
    'intent_hash'=>str_repeat('c',64),'target_hash'=>$run['target_hash'],'contract_hash'=>$run['contract_hash'],'state'=>'CLAIMED','result'=>null,'postconditions'=>null];
$runExpected=array_intersect_key($run,array_flip(['run_uuid','instance_uuid','owner_id','state','generation','pending_operation_id','cash_session_id','target_hash','contract_hash','protocol_version']));
$opExpected=array_intersect_key($op,array_flip(['state','run_id','owner_id','operation_uuid','claim_generation','intent_hash','target_hash','contract_hash']));
$calls=[
    'server-uuid'=>fn()=>$store->serverUuid(),'run-read'=>fn()=>$store->run(101),'run-lock'=>fn()=>$store->run(101,true),
    'run-PREPARE-insert'=>fn()=>$store->insertRun($run),
    'run-CLAIM-CAS'=>fn()=>$store->casRun(101,$runExpected,['generation'=>1,'pending_operation_id'=>202]),
    'run-OPEN-CAS'=>fn()=>$store->casRun(101,array_replace($runExpected,['generation'=>1,'pending_operation_id'=>202]),['state'=>'ARMED','cash_session_id'=>303,'generation'=>2,'pending_operation_id'=>null]),
    'run-DRAIN-CAS'=>fn()=>$store->casRun(101,array_replace($runExpected,['state'=>'ARMED','cash_session_id'=>303,'generation'=>2]),['state'=>'DRAINING','generation'=>3]),
    'operation-read'=>fn()=>$store->operation(202),'operation-lock'=>fn()=>$store->operation(202,true),'operation-CLAIM-insert'=>fn()=>$store->insertOperation($op),
    'operation-COMMITTED-CAS'=>fn()=>$store->casOperation(202,$opExpected,['state'=>'COMMITTED','cash_session_id'=>303,'sale_id'=>null,'refund_id'=>null,'result'=>['session_id'=>303],'postconditions'=>['version'=>2,'verified'=>true]]),
    'operation-recovery-CAS'=>fn()=>$store->casOperation(202,['state'=>'CLAIMED','run_id'=>101,'operation_uuid'=>$op['operation_uuid']],['state'=>'ROLLED_BACK']),
];
$c->beginTransaction();
foreach($calls as$name=>$call){$current=$name;try{$call();throw new LogicException('Uncaptured statement');}catch(CapturedDurableStatement){}}
$c->rollBack();
$p=dirname(__DIR__,2).'/docs/lab-w14-r2a-iv/control-observed.pending.json';if(file_exists($p))throw new RuntimeException('No evidence overwrite');
file_put_contents($p,json_encode(['protocol'=>2,'entries'=>$entries,'actual_backend_exercised'=>LaravelStore::class,'source_hash'=>hash_file('sha256',$source),
    'executed_SQL'=>0,'statement_capture'=>'Connection::beforeExecuting throws before query transport','authorized_entries'=>0,
    'not_covered'=>'Other control event field combinations, all commercial branches, live binds/constraints/perimeter remain pending.'],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(['observed_statements'=>count($entries),'transport_executed'=>0,'authorized_entries'=>0]);
