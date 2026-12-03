<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w02.php';
require __DIR__.'/W04Support.php';
$stage='input'; $trace=[]; $sqlErrors=[]; $connection=null; $runtime=null;
$log=static function(string $event,array $data=[])use(&$trace):void { $trace[]=array_merge(['event'=>$event,'utc'=>LabW04::clock(),'monotonic_ns'=>hrtime(true)],$data); };
try {
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $scenario=$input['scenario']; $role=$input['role'];
    if (!in_array($scenario,['merma_first','purchase_first'],true)||!in_array($role,['A','B'],true)) { throw new RuntimeException('Worker identity rejected'); }
    $prefix=$scenario.'-'.$role;
    if (LabW04::exists($prefix.'.identity.json')) { throw new RuntimeException('Worker replay refused'); }
    $prepared=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w04-prepared.json'),true,512,JSON_THROW_ON_ERROR);
    $item=(int)$prepared[$scenario.'_item'];
    $operation=(($scenario==='merma_first'&&$role==='A')||($scenario==='purchase_first'&&$role==='B'))?'merma':'purchase';
    $actor=(int)$prepared[$role==='A'?'actor_a':'actor_b'];
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); unset($input['runtime']);
    $cid=(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn();
    $runtime->exec('SET SESSION innodb_lock_wait_timeout=12');
    $runtime->exec('SET SESSION lock_wait_timeout=12');
    [$connection,$session]=labW02Application($runtime,$actor);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-02 15:00:00','America/Managua'));
    $logger=new \Monolog\Logger($prefix,[new \Monolog\Handler\StreamHandler(LabIdentity::ROOT.'/logs/w04-'.$prefix.'.log')]);
    $logger->pushProcessor(static function(\Monolog\LogRecord $record)use(&$sqlErrors):\Monolog\LogRecord {
        $message=(string)($record->context['exception']??'');
        if (preg_match('/SQLSTATE\[([A-Z0-9]+)\]/',$message,$match)) { $sqlErrors[]=['sqlstate'=>$match[1]]; }
        return $record;
    });
    app()->instance('log',$logger); \Illuminate\Support\Facades\Facade::clearResolvedInstance('log');
    LabW04::put($prefix.'.identity.json',['pid'=>getmypid(),'connection_id'=>$cid,'parent_pid'=>$input['parent_pid'],'item_id'=>$item,'actor'=>$actor,'identity'=>LabIdentity::verify($runtime,'lab_w01_runtime')]);
    $firstTransaction=true; $firstAttempt=true; $firstAcquired=true;
    $dispatcher=$connection->getEventDispatcher();
    foreach ([\Illuminate\Database\Events\TransactionBeginning::class=>'begin',\Illuminate\Database\Events\TransactionCommitted::class=>'commit',\Illuminate\Database\Events\TransactionRolledBack::class=>'rollback'] as $eventClass=>$kind) {
        $dispatcher->listen($eventClass,static function($event)use($kind,$connection,$runtime,$prefix,&$firstTransaction,$log):void {
            $level=$connection->transactionLevel();
            $log('transaction_'.$kind,['level'=>$level,'pdo_in_transaction'=>$runtime->inTransaction()]);
            if ($kind==='begin'&&$level===1&&$firstTransaction) {
                $firstTransaction=false;
                LabW04::put($prefix.'.ready.json',['pid'=>getmypid(),'level'=>$level,'utc'=>LabW04::clock()]);
                LabW04::wait($prefix.'.go.json');
            }
            if ($kind==='commit'&&$level===0) { LabW04::put($prefix.'.committed.json',['pid'=>getmypid(),'utc'=>LabW04::clock()]); }
        });
    }
    $isTarget=static fn(string $sql,array $bindings):bool=>stripos($sql,'from `items`')!==false&&stripos($sql,'for update')!==false&&in_array($item,array_map('intval',$bindings),true);
    $connection->beforeExecuting(static function(string $sql,array $bindings)use($isTarget,$prefix,&$firstAttempt,$connection,$log):void {
        if (stripos($sql,'for update')!==false||stripos($sql,'lock in share mode')!==false) {
            $log('lock_attempt',['sql'=>$sql,'bindings'=>$bindings,'level'=>$connection->transactionLevel()]);
        }
        if ($firstAttempt&&$isTarget($sql,$bindings)) {
            $firstAttempt=false;
            LabW04::put($prefix.'.attempt.json',['utc'=>LabW04::clock(),'level'=>$connection->transactionLevel(),'sql'=>$sql,'bindings'=>$bindings]);
        }
    });
    $connection->listen(static function(\Illuminate\Database\Events\QueryExecuted $event)use($isTarget,$scenario,$role,$prefix,&$firstAcquired,$connection,$log):void {
        if (stripos($event->sql,'for update')!==false||stripos($event->sql,'lock in share mode')!==false) {
            $log('lock_acquired',['sql'=>$event->sql,'bindings'=>$event->bindings,'query_ms'=>$event->time,'level'=>$connection->transactionLevel()]);
        }
        if ($firstAcquired&&$isTarget($event->sql,$event->bindings)) {
            $firstAcquired=false;
            LabW04::put($prefix.'.locked.json',['utc'=>LabW04::clock(),'query_ms'=>$event->time,'level'=>$connection->transactionLevel()]);
            LabW04::wait($scenario.($role==='A'?'.release-A.json':'.continue-B.json'));
        }
        if (LabW04::exists('abort.json')) { throw new RuntimeException('Harness abort after SQL'); }
    });
    $stage='business_operation'; $log('operation_call',['item_id'=>$item]);
    if ($operation==='merma') {
        $response=(new \App\Http\Controllers\MermaController)->store(\Illuminate\Http\Request::create('/mermas','POST',[
            'item_id'=>$item,'fecha'=>'2026-12-02','tipo'=>'unidad','cantidad'=>5,'motivo'=>LabW04::RUN.' crossed '.$scenario.' merma '.$role,
        ]));
        $errors=$session->get('errors');
        $error=$errors?->getBag('default')->first('error');
        $outcome=$session->has('success')&&!$errors?'committed':(str_contains((string)$error,'Existencias insuficientes')?'rejected_insufficient_stock':'failed');
        $business=['http_response_status'=>$response->getStatusCode(),'domain_error'=>$error?:null];
    } else {
        $document=(int)$prepared[$scenario.'_purchase'];
        $invoice=(new \App\Services\AprobacionService)->aprobarCompra($document,$actor);
        $outcome=$invoice->estado==='registrada'?'committed':'failed';
        $business=['purchase_id'=>$document,'state'=>$invoice->estado];
    }
    $log('operation_return',['outcome'=>$outcome,'level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction()]);
    $result=['status'=>'finished','scenario'=>$scenario,'role'=>$role,'operation'=>$operation,'outcome'=>$outcome,'pid'=>getmypid(),'connection_id'=>$cid,'transaction_level'=>$connection->transactionLevel(),'pdo_in_transaction'=>$runtime->inTransaction(),'sql_errors'=>$sqlErrors,'business'=>$business,'trace'=>$trace];
    LabW04::put($prefix.'.result.json',$result);
    echo json_encode(['status'=>'finished','role'=>$role,'outcome'=>$outcome,'pid'=>getmypid(),'connection_id'=>$cid]);
} catch (Throwable $e) {
    $error=['status'=>'failed','stage'=>$stage,'type'=>get_class($e),'code'=>(string)$e->getCode(),'sqlstate'=>$e instanceof PDOException?($e->errorInfo[0]??(string)$e->getCode()):null,'native_error'=>$e instanceof PDOException?($e->errorInfo[1]??null):null,'pid'=>getmypid(),'trace'=>$trace];
    if (get_class($e)===RuntimeException::class) { $error['reason']=$e->getMessage(); }
    if ($connection&&$connection->transactionLevel()>0) { $connection->rollBack(0); $error['cleanup_rollback']=true; }
    if (isset($prefix)&&!LabW04::exists($prefix.'.result.json')) { LabW04::put($prefix.'.result.json',$error); }
    echo json_encode(['stage'=>'worker_failed','code'=>0]); exit(1);
}
