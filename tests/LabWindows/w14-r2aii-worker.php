<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W14R2AIISupport.php';require __DIR__.'/LabCashDemoAdapters.php';
set_time_limit(25);
$coordinator=null;$connection=null;
$emit=static function(array $v):void{echo json_encode($v,JSON_THROW_ON_ERROR)."\n";flush();};
try{
    $in=json_decode(fgets(STDIN),true,512,JSON_THROW_ON_ERROR);
    W14R2AII::os($in['os']);
    $commandPath=LabIdentity::ROOT.'/evidence/w14-r2aii-worker-attempt-2.commands';
    if(($in['command_path']??null)!==$commandPath)throw new DomainException('Worker command path mismatch');
    $pdo=LabIdentity::connect('lab_w01_runtime',$in['runtime']);unset($in['runtime']);
    $connection=new Illuminate\Database\MySqlConnection($pdo,'salon_lab_core','',['name'=>'lab-r2aii-worker']);
    $schemaHash=$in['schema_hash'];$proof=static function(PDO $p)use($schemaHash):void{
        if(hash('sha256',json_encode(LabW13::metadata($p),JSON_THROW_ON_ERROR))!==$schemaHash)throw new DomainException('Worker schema mismatch');
    };
    $identity=new LabCashDemoIdentity($connection,$in['source_hashes'],$proof);
    $coordinator=new LabCashDemoCoordinator($identity);
    $emit(['event'=>'ready','pid'=>getmypid(),'connection_id'=>$identity->connectionId,'identity'=>$identity->identity]);
    $commandIndex=0;
    foreach(['timeout'=>2,'handoff'=>5]as$phase=>$timeout){
        $deadline=microtime(true)+12;
        do{$commands=file($commandPath,FILE_IGNORE_NEW_LINES);if(isset($commands[$commandIndex]))break;usleep(10000);}while(microtime(true)<$deadline);
        if(($commands[$commandIndex++]??null)!==$phase)throw new DomainException('Worker protocol mismatch/timeout');
        $emit(['event'=>'attempt','phase'=>$phase,'utc'=>gmdate('c')]);$start=hrtime(true);
        try{$coordinator->acquire($connection,$timeout);$acquired=true;}catch(DomainException $e){
            if($e->getMessage()!=='Coordinator timeout or acquisition failure')throw$e;$acquired=false;
        }
        $elapsed=(hrtime(true)-$start)/1e6;
        if(($phase==='timeout'&&$acquired)||($phase==='handoff'&&!$acquired))throw new DomainException('Unexpected coordinator outcome');
        if($acquired){$coordinator->assertHeld($connection);$coordinator->release($connection);}
        $emit(['event'=>'result','phase'=>$phase,'acquired'=>$acquired,'elapsed_ms'=>$elapsed,'transaction_open'=>$pdo->inTransaction()]);
    }
    $emit(['event'=>'finished','pid'=>getmypid(),'transaction_open'=>$pdo->inTransaction()]);
}catch(Throwable$e){
    if($connection&&$connection->transactionLevel()>0)$connection->rollBack(0);
    if($coordinator&&$connection){try{$coordinator->release($connection);}catch(Throwable){}}
    $emit(['event'=>'failure','class'=>get_class($e),'SQLSTATE'=>$e instanceof PDOException?($e->errorInfo[0]??null):null]);exit(1);
}
