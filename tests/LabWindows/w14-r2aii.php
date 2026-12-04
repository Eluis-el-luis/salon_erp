<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W14R2AIISupport.php';require __DIR__.'/LabCashDemoAdapters.php';
set_time_limit(180);
$phase='input';$stage='input';$connections=[];$dbs=[];$worker=null;$pipes=[];$coord=null;$connection=null;$events=[];$blocked=[];
try{
    $in=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$phase=$in['phase'];
    W14::check(in_array($phase,['preflight','coordinator','final'],true),'allowed_phase');W14R2AII::os($in['os']);
    W14::check(str_replace('\\','/',PHP_BINARY)==='E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe'
        &&strtoupper(hash_file('sha256',PHP_BINARY))===strtoupper($in['os']['php_sha256']),'effective_PHP_binary');
    $stage='identity';
    foreach(['runtime','observer','provision']as$name){
        $dbs[$name]=LabIdentity::connect('lab_w01_'.$name,$in[$name],$name==='provision');
        $identities[$name]=LabIdentity::verify($dbs[$name],'lab_w01_'.$name,false,$name==='provision');
        $connections[$name]=(int)$dbs[$name]->query('SELECT CONNECTION_ID()')->fetchColumn();
    }
    W14::check(count(array_unique($connections))===3,'three_distinct_real_PDOs');
    $old=W14R2AII::prior('docs/lab-w14-r1b/verify.json');
    W14::check($identities===$old['identity'],'exact_prior_identity_and_grants');
    $stage='preservation';$preservation=W14R2AII::inspect($dbs['observer']);$seals=W14R2AII::seals();
    $revisions=[];
    if($phase!=='preflight'){
        $pre=W14R2AII::load('preflight');W14::check($pre['status']==='passed','prior_preflight_passed');
        foreach($pre['artifact_hashes']as$p=>$hash){
            $now=hash_file('sha256',$p);
            if($now!==$hash){
                W14::check(in_array(basename($p),['w14-r2aii.php','w14-r2aii-worker.php'],true),'only_own_IPC_harness_revised');
                $revisions[$p]=['before'=>$hash,'after'=>$now];
            }else W14::check(true,'sealed_'.basename($p));
        }
        W14::check($preservation===$pre['preservation'],'exact_rows_schema_and_W11_since_preflight');
    }
    $schemaHash=hash('sha256',json_encode($preservation['metadata'],JSON_THROW_ON_ERROR));
    $proof=static function(PDO$p)use($schemaHash):void{
        if(hash('sha256',json_encode(LabW13::metadata($p),JSON_THROW_ON_ERROR))!==$schemaHash)throw new DomainException('Pinned schema changed');
    };
    $connection=new Illuminate\Database\MySqlConnection($dbs['runtime'],'salon_lab_core','',['name'=>'lab-r2aii']);
    $technicalSources=array_filter($seals,static fn($p)=>str_contains($p,'/app/')||str_contains($p,'/config/')||str_contains($p,'/routes/')||str_contains($p,'/database/migrations/')||str_contains($p,'/tests/LabWindows/'),ARRAY_FILTER_USE_KEY);
    $identity=new LabCashDemoIdentity($connection,$technicalSources,$proof);$coord=new LabCashDemoCoordinator($identity);
    $authority=new LabCashDemoAuthority($identity,$coord);$diagnostics=$authority->diagnostics();
    $expectReject=static function(string$label,Closure$body)use(&$blocked):void{
        try{$body();}catch(DomainException$e){$blocked[$label]=$e->getMessage();W14::check(true,'rejected_'.$label);return;}
        throw new RuntimeException('Expected rejection: '.$label);
    };
    $expectReject('scope_not_accredited',fn()=>$authority->scope($connection));
    $refund=new LabCashRefundAuthorization($authority);
    $expectReject('refund_authority_closed',fn()=>$refund->assertFor($connection));
    $stage='coordinator';$coordinatorResult=['executed'=>false];
    if($phase==='coordinator'){
        $q=$dbs['observer']->prepare('SELECT IS_USED_LOCK(?)');$q->execute([LabCashDemoCoordinator::NAME]);
        W14::check($q->fetchColumn()===null,'own_named_lock_initially_free');
        $coord->acquire($connection,0);
        $held=true;
        // Named locks survive BOTH transaction endings. No business SQL in these transactions.
        foreach(['commit','rollBack']as$end){$connection->beginTransaction();$coord->assertHeld($connection);$connection->$end();$coord->assertHeld($connection);W14::check(!$dbs['runtime']->inTransaction(),'named_lock_survives_'.$end);}
        $expectReject('recursive_acquisition',fn()=>$coord->acquire($connection,0));
        $other=new Illuminate\Database\MySqlConnection($dbs['runtime'],'salon_lab_core');
        $expectReject('other_Connection_same_PDO',fn()=>$coord->assertHeld($other));
        $connection->setReadPdo($dbs['observer']);
        $expectReject('alternative_read_PDO',fn()=>$coord->assertHeld($connection));$connection->setReadPdo(null);
        $connection->setPdo($dbs['observer']);
        $expectReject('replaced_write_PDO',fn()=>$coord->assertHeld($connection));$connection->setPdo($dbs['runtime']);
        $expectReject('reconnection',fn()=>$connection->reconnect());
        // Windows anonymous stdout pipes are not reliably nonblocking. Use new,
        // bounded, non-secret file IPC; credentials still use anonymous stdin only.
        $eventPath=LabIdentity::ROOT.'/evidence/w14-r2aii-worker-attempt-2.events';
        $commandPath=LabIdentity::ROOT.'/evidence/w14-r2aii-worker-attempt-2.commands';
        $stderrPath=LabIdentity::ROOT.'/evidence/w14-r2aii-worker-attempt-2.stderr';
        foreach([$eventPath,$commandPath,$stderrPath]as$p)if(file_exists($p))throw new RuntimeException('Own IPC no overwrite');
        $commandStream=fopen($commandPath,'x');fclose($commandStream);
        $descriptor=[0=>['pipe','r'],1=>['file',$eventPath,'x'],2=>['file',$stderrPath,'x']];
        $worker=proc_open([PHP_BINARY,'-d','display_errors=0','-d','log_errors=0','-d','zend.exception_ignore_args=1',__DIR__.'/w14-r2aii-worker.php'],$descriptor,$pipes,null,null,['bypass_shell'=>true,'create_process_group'=>true]);
        if(!is_resource($worker))throw new RuntimeException('Own worker spawn failed');
        $private=json_encode(['runtime'=>$in['runtime'],'os'=>$in['os'],'schema_hash'=>$schemaHash,'source_hashes'=>$technicalSources,'command_path'=>$commandPath],JSON_THROW_ON_ERROR)."\n";
        for($offset=0,$length=strlen($private);$offset<$length;){$written=fwrite($pipes[0],substr($private,$offset,4096));if(!$written)throw new RuntimeException('Private pipe incomplete');$offset+=$written;}
        fflush($pipes[0]);fclose($pipes[0]);$pipes=[];unset($private);
        $eventIndex=0;
        $read=static function(string$event,float$seconds=12)use($eventPath,&$eventIndex,&$events):array{
            $deadline=microtime(true)+$seconds;
            do{
                $lines=file_exists($eventPath)?file($eventPath,FILE_IGNORE_NEW_LINES):[];
                if(isset($lines[$eventIndex])&&json_validate($lines[$eventIndex])){
                    $row=json_decode($lines[$eventIndex++],true,512,JSON_THROW_ON_ERROR);$events[]=$row;
                    if(($row['event']??null)!==$event)throw new RuntimeException('Worker unexpected event');return$row;
                }
                usleep(10000);
            }while(microtime(true)<$deadline);
            throw new RuntimeException('Bounded own worker IPC timeout');
        };
        $ready=$read('ready');$connections['worker']=$ready['connection_id'];
        W14::check($ready['pid']!==getmypid()&&count(array_unique($connections))===4,'two_PHP_processes_four_distinct_PDOs');
        W14::check($ready['identity']===$identities['runtime'],'worker_exact_SQL_identity');
        $waits=[];
        $observe=static function(int$workerCid)use($dbs,&$waits,$connections):void{
            $deadline=microtime(true)+1.2;
            do{
                $q=$dbs['runtime']->prepare('SELECT ID,USER,HOST,DB,COMMAND,TIME,STATE FROM information_schema.PROCESSLIST WHERE ID=?');$q->execute([$workerCid]);$row=$q->fetch(PDO::FETCH_ASSOC);
                $q=$dbs['observer']->prepare('SELECT IS_USED_LOCK(?)');$q->execute([LabCashDemoCoordinator::NAME]);$owner=(int)$q->fetchColumn();
                if($row&&stripos($row['STATE'],'user lock')!==false){$waits[]=['process'=>$row,'owner_connection_id'=>$owner,'utc'=>gmdate('c')];W14::check($owner===$connections['runtime'],'real_user_lock_wait_owned_by_A');return;}
                usleep(10000);
            }while(microtime(true)<$deadline);
            throw new RuntimeException('Observable MySQL user-lock wait not obtained');
        };
        file_put_contents($commandPath,"timeout\n",FILE_APPEND|LOCK_EX);$read('attempt');$observe($ready['connection_id']);$timeout=$read('result');
        W14::check(!$timeout['acquired']&&$timeout['elapsed_ms']>=1800&&!$timeout['transaction_open'],'real_bounded_timeout');
        file_put_contents($commandPath,"handoff\n",FILE_APPEND|LOCK_EX);$read('attempt');$observe($ready['connection_id']);
        $coord->release($connection);$held=false;$handoff=$read('result');$finished=$read('finished');
        W14::check($handoff['acquired']&&!$handoff['transaction_open']&&!$finished['transaction_open'],'real_explicit_release_handoff');
        $stderr=file_get_contents($stderrPath);$exit=proc_close($worker);$worker=null;
        W14::check($exit===0&&$stderr==='','own_worker_clean_exit');
        $expectReject('released_coordinator',fn()=>$coord->assertHeld($connection));
        $connection->beginTransaction();$expectReject('late_acquisition',fn()=>$coord->acquire($connection,0));$connection->rollBack();
        $coordinatorResult=['executed'=>true,'name'=>LabCashDemoCoordinator::NAME,'parent_pid'=>getmypid(),'worker_pid'=>$ready['pid'],
            'parent_connection_id'=>$connections['runtime'],'worker_connection_id'=>$ready['connection_id'],'waits'=>$waits,'events'=>$events,
            'commit_rollback_did_not_release'=>true,'explicit_release'=>true,'worker_exit'=>$exit,'business_DML'=>0];
    }
    unset($in['runtime'],$in['observer'],$in['provision']);
    $stage='final_checks';
    foreach($dbs as$n=>$p){W14::check(!$p->inTransaction(),'no_open_PDO_transaction_'.$n);W14::check(LabIdentity::verify($p,'lab_w01_'.$n,false,$n==='provision')===$identities[$n],'unchanged_grants_'.$n);}
    W14::check($connection->transactionLevel()===0,'Laravel_transaction_level_zero');
    $q=$dbs['observer']->prepare('SELECT IS_USED_LOCK(?)');$q->execute([LabCashDemoCoordinator::NAME]);W14::check($q->fetchColumn()===null,'own_named_lock_finally_free');
    $result=['status'=>'passed','phase'=>$phase,'utc'=>gmdate('c'),'os'=>$in['os'],'identity'=>$identities,'connections'=>$connections,
        'preservation'=>$preservation,'artifact_hashes'=>$seals,'harness_revisions'=>$revisions,'schema_hash'=>$schemaHash,'diagnostics'=>$diagnostics,'operational'=>false,
        'blockers'=>$diagnostics['blockers'],'negative_rejections'=>$blocked,'coordinator'=>$coordinatorResult,
        'coordinator_summary'=>['executed'=>$coordinatorResult['executed'],'waits'=>count($coordinatorResult['waits']??[]),'business_DML'=>0],
        'processlist_visible'=>$dbs['runtime']?W14R2AII::processList($dbs['runtime']):[],
        'checks'=>W14::$checks,'assertions_passed'=>count(W14::$checks),'assertions_failed'=>0,'DDL'=>0,'business_DML'=>0,'grants_changed'=>false];
    echo json_encode($result,JSON_THROW_ON_ERROR|JSON_UNESCAPED_SLASHES);
}catch(Throwable$e){
    if($connection&&$connection->transactionLevel()>0){try{$connection->rollBack(0);}catch(Throwable){}}
    if($coord&&$connection){try{$coord->release($connection);}catch(Throwable){}}
    if(is_resource($worker)){foreach($pipes as$p)if(is_resource($p))fclose($p);proc_terminate($worker);proc_close($worker);}
    echo json_encode(['status'=>'stopped','phase'=>$phase,'stage'=>$stage,'reason'=>$e instanceof PDOException?'PDO_exception':$e->getMessage(),
        'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null,'class'=>get_class($e),
        'assertions_passed'=>count(W14::$checks),'assertions_failed'=>1,'events'=>$events,'operational'=>false],JSON_THROW_ON_ERROR);
}
