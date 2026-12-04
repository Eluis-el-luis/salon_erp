<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w09.php';
$stage='input'; $trace=[]; $sqlErrors=[]; $connection=null; $runtime=null; $createdSales=[];
$log=static function(string $event,array $data=[])use(&$trace):void { $trace[]=array_merge(['event'=>$event,'utc'=>LabW09::clock(),'monotonic_ns'=>hrtime(true)],$data); };
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $scenario=$input['scenario']; $role=$input['role'];
    if (!in_array($scenario,['insufficient','sufficient'],true)||!in_array($role,['A','B'],true)) { throw new RuntimeException('Worker identity rejected'); }
    $prefix=$scenario.'-'.$role; if (LabW09::exists($prefix.'.identity.json')) { throw new RuntimeException('Worker replay refused'); }
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w09-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $case=$prepared['cases'][$scenario]; $item=(int)$case['item']; $intent=$case['intents'][$role]; $actor=(int)$intent['actor'];
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); unset($input['runtime']);
    $cid=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $runtime->exec('SET SESSION innodb_lock_wait_timeout=12'); $runtime->exec('SET SESSION lock_wait_timeout=12');
    [$connection]=labW09Application($runtime,$actor,$prefix);
    $logger=new \Monolog\Logger($prefix,[new \Monolog\Handler\StreamHandler(LabIdentity::ROOT.'/logs/w09-'.$prefix.'.log')]);
    $logger->pushProcessor(static function(\Monolog\LogRecord $record)use(&$sqlErrors):\Monolog\LogRecord {
        if (preg_match('/SQLSTATE\[([A-Z0-9]+)\]/',(string)($record->context['exception']??''),$m)) { $sqlErrors[]=['sqlstate'=>$m[1]]; } return $record;
    });
    app()->instance('log',$logger); \Illuminate\Support\Facades\Facade::clearResolvedInstance('log');
    LabW09::put($prefix.'.identity.json',['pid'=>getmypid(),'parent_pid'=>$input['parent_pid'],'connection_id'=>$cid,'item_id'=>$item,'actor'=>$actor,'intent'=>$intent,'isolation'=>$runtime->query('SELECT @@transaction_isolation')->fetchColumn(),'identity'=>LabIdentity::verify($runtime,'lab_w01_runtime')]);
    $firstTransaction=true; $firstAttempt=true; $firstAcquired=true; $pendingHydration=false; $firstDetail=true;
    $dispatcher=$connection->getEventDispatcher();
    // Real Eloquent events only observe hydrated rows and inserted documents.
    \Illuminate\Database\Eloquent\Model::setEventDispatcher($dispatcher);
    foreach ([\Illuminate\Database\Events\TransactionBeginning::class=>'begin',\Illuminate\Database\Events\TransactionCommitted::class=>'commit',\Illuminate\Database\Events\TransactionRolledBack::class=>'rollback'] as $eventClass=>$kind) {
        $dispatcher->listen($eventClass,static function($event)use($kind,$connection,$runtime,$prefix,&$firstTransaction,$log):void {
            $level=$connection->transactionLevel(); $log('transaction_'.$kind,['level'=>$level,'pdo_in_transaction'=>$runtime->inTransaction()]);
            if ($kind==='begin'&&$level===1&&$firstTransaction) { $firstTransaction=false; LabW09::put($prefix.'.ready.json',['pid'=>getmypid(),'level'=>$level,'utc'=>LabW09::clock()]); LabW09::wait($prefix.'.go.json'); }
            if ($kind==='commit'&&$level===0) { LabW09::put($prefix.'.committed.json',['pid'=>getmypid(),'utc'=>LabW09::clock()]); }
            if ($kind==='rollback'&&$level===0) { LabW09::put($prefix.'.rolled-back.json',['pid'=>getmypid(),'utc'=>LabW09::clock()]); }
        });
    }
    $isTarget=static fn(string $sql,array $bindings):bool=>stripos($sql,'from `items`')!==false&&stripos($sql,'for update')!==false&&in_array($item,array_map('intval',$bindings),true);
    $connection->beforeExecuting(static function(string $sql,array $bindings)use($isTarget,$prefix,&$firstAttempt,$connection,$log):void {
        if (stripos($sql,'for update')!==false||stripos($sql,'lock in share mode')!==false) { $log('lock_attempt',['sql'=>$sql,'bindings'=>$bindings,'level'=>$connection->transactionLevel()]); }
        if ($firstAttempt&&$isTarget($sql,$bindings)) { $firstAttempt=false; LabW09::put($prefix.'.attempt.json',['utc'=>LabW09::clock(),'level'=>$connection->transactionLevel(),'sql'=>$sql,'bindings'=>$bindings]); }
    });
    $connection->listen(static function(\Illuminate\Database\Events\QueryExecuted $event)use($isTarget,$prefix,$scenario,$role,&$firstAcquired,&$pendingHydration,$connection,$log):void {
        if (stripos($event->sql,'for update')!==false||stripos($event->sql,'lock in share mode')!==false) { $log('lock_acquired',['sql'=>$event->sql,'bindings'=>$event->bindings,'query_ms'=>$event->time,'level'=>$connection->transactionLevel()]); }
        if (preg_match('/^(insert|update|delete) /i',$event->sql)) { $log('sql_write',['sql'=>$event->sql,'bindings'=>$event->bindings,'level'=>$connection->transactionLevel()]); }
        if ($isTarget($event->sql,$event->bindings)) {
            $pendingHydration=true;
            if ($firstAcquired) { $firstAcquired=false; LabW09::put($prefix.'.locked.json',['utc'=>LabW09::clock(),'query_ms'=>$event->time,'level'=>$connection->transactionLevel()]); LabW09::wait($scenario.($role==='A'?'.release-A.json':'.continue-B.json')); }
        }
        if (LabW09::exists('abort.json')) { throw new RuntimeException('Harness abort after SQL'); }
    });
    \App\Models\Articulo::retrieved(static function($article)use($item,&$pendingHydration,$connection,$log):void {
        if ((int)$article->id!==$item) { return; }
        $log('item_row_hydrated',['item_id'=>$item,'existencia_actual'=>(int)$article->existencia_actual,'after_for_update'=>$pendingHydration,'level'=>$connection->transactionLevel()]); $pendingHydration=false;
    });
    \App\Models\Venta::created(static function($sale)use(&$createdSales,$intent,$connection,$log):void { $createdSales[]=(int)$sale->id; $log('sale_header_inserted',['sale_id'=>(int)$sale->id,'state'=>$sale->status,'intent_id'=>$intent['intent_id'],'level'=>$connection->transactionLevel()]); });
    \App\Models\DetalleVenta::created(static function($detail)use($item,$runtime,$role,$scenario,$prefix,&$firstDetail,$connection,$log):void {
        if ((int)$detail->item_id!==$item||!$firstDetail) { return; } $firstDetail=false;
        $document=['utc'=>LabW09::clock(),'pid'=>getmypid(),'sale_id'=>(int)$detail->sale_id,'detail_id'=>(int)$detail->id,'level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'writer_sale'=>LabW09::row($runtime,'sales',(int)$detail->sale_id),'writer_detail'=>LabW09::row($runtime,'sale_details',(int)$detail->id)];
        LabW09::put($prefix.'.document.json',$document); $log('sale_detail_inserted',['sale_id'=>(int)$detail->sale_id,'detail_id'=>(int)$detail->id,'level'=>$connection->transactionLevel()]);
        if ($role==='B') { LabW09::wait($scenario.'.release-document-B.json'); }
    });
    $stage='real_sale'; $log('operation_call',['intent_id'=>$intent['intent_id'],'item_id'=>$item]);
    $request=\Illuminate\Http\Request::create('/ventas','POST',$intent['request'],[],[],['HTTP_ACCEPT'=>'application/json','HTTP_X_LAB_INTENT_ID'=>$intent['intent_id']]);
    $response=app(\App\Http\Controllers\VentaController::class)->store($request); $body=$response->getData(true); $status=$response->getStatusCode();
    $outcome=$status===201&&isset($body['sale_id'])&&!isset($body['pendiente_aprobacion'])?'committed':($status===422&&str_contains((string)($body['error']??''),'Existencias insuficientes')?'rejected_insufficient_stock':'failed');
    $log('operation_return',['status'=>$status,'outcome'=>$outcome,'level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction()]);
    $result=['status'=>'finished','scenario'=>$scenario,'role'=>$role,'outcome'=>$outcome,'pid'=>getmypid(),'connection_id'=>$cid,'intent'=>$intent,'created_sale_ids'=>$createdSales,'transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'sql_errors'=>$sqlErrors,'business'=>['response_status'=>$status,'response'=>$body],'trace'=>$trace];
    LabW09::put($prefix.'.result.json',$result); echo json_encode(['status'=>'finished','role'=>$role,'outcome'=>$outcome,'pid'=>getmypid(),'connection_id'=>$cid]);
} catch (Throwable $e) {
    $error=['status'=>'failed','stage'=>$stage,'type'=>get_class($e),'code'=>(string)$e->getCode(),'sqlstate'=>$e instanceof PDOException?($e->errorInfo[0]??(string)$e->getCode()):null,'native_error'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'pid'=>getmypid(),'trace'=>$trace];
    if (get_class($e)===RuntimeException::class) { $error['reason']=$e->getMessage(); }
    if ($connection&&$connection->transactionLevel()>0) { $connection->rollBack(0); $error['cleanup_rollback']=true; }
    if (isset($prefix)&&!LabW09::exists($prefix.'.result.json')) { LabW09::put($prefix.'.result.json',$error); }
    echo json_encode(['stage'=>'worker_failed','code'=>0]); exit(1);
}
