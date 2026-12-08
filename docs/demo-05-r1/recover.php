<?php
declare(strict_types=1);
ini_set('zend.exception_ignore_args','1');
if(($argv[1]??'')!=='--execute'){echo "PREPARATION ONLY. New recovery-package approval required. No SQL opened.\n";exit(0);}
require __DIR__.'/RecoveryContract.php';
$m=SalonDemo\RecoveryContract::approved(__DIR__);$root=SalonDemo\RecoveryContract::ROOT;
if(hash_file('sha256',$root.'/storage/app/private/demo-schema-installation.jsonl')!==$m['original_journal_sha256'])throw new RuntimeException('Original journal changed.');
if(file_exists($root.'/storage/app/private/demo-schema-recovery-r1.jsonl')||is_file($root.'/bootstrap/cache/config.php'))throw new RuntimeException('Existing recovery marker or cached configuration.');
require $root.'/vendor/autoload.php';require __DIR__.'/SchemaInstallGuard.php';
foreach($m['operations']as$op)if(hash_file('sha256',$root.'/database/migrations/'.$op['source'])!==$op['historical_source_sha256'])throw new RuntimeException('Historical source changed.');
$values=Dotenv\Dotenv::parse(file_get_contents($root.'/.env.schema'));
foreach(['APP_ENV'=>'demo','DB_CONNECTION'=>'mysql','DB_HOST'=>'127.0.0.1','DB_PORT'=>'3306','DB_DATABASE'=>'salon_demo_202612','DB_USERNAME'=>'salon_demo_schema']as$k=>$v)if(($values[$k]??'')!==$v)throw new RuntimeException('Unexpected structural environment.');
if(empty($values['DB_PASSWORD'])||!empty($values['DB_URL'])||!empty($values['DB_SOCKET']))throw new RuntimeException('Credential missing or alternate endpoint.');
foreach($values+['DB_URL'=>'','DB_SOCKET'=>'']as$k=>$v){$_ENV[$k]=$v;$_SERVER[$k]=$v;putenv($k.'='.$v);}unset($values);
$app=require $root.'/bootstrap/app.php';$app->loadEnvironmentFrom('.env.schema');$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if(!$app->environment('demo')||str_replace('\\','/',$app->basePath())!==$root||$app['db']->getDefaultConnection()!=='mysql')throw new RuntimeException('Unexpected application context.');
foreach(['shared_services','unit_inventory','cash_refund']as$gate)if(config('salon.'.$gate.'.enabled')!==false)throw new RuntimeException('Business gate changed.');
$c=$app['db']->connection('mysql');$handle=null;
try{
 if(array_keys($app['db']->getConnections())!==['mysql'])throw new RuntimeException('Additional Laravel connections forbidden.');
 $profile=['approved'=>true]+$m['target'];SalonDemo\SchemaInstallGuard::arm($c,$profile);SalonDemo\SchemaInstallGuard::assertTarget();
 $snapshot=SalonDemo\RecoveryContract::snapshot($c);
 $prefix=json_decode(file_get_contents(__DIR__.'/expected-prefix.json'),true,flags:JSON_THROW_ON_ERROR);
 SalonDemo\RecoveryContract::assertPrefix($snapshot,$prefix);
 $handle=fopen($root.'/storage/app/private/demo-schema-recovery-r1.jsonl','x');if(!$handle)throw new RuntimeException('Do not overwrite recovery marker.');
 $record=static function(array$row)use($handle):void{fwrite($handle,json_encode($row,JSON_THROW_ON_ERROR)."\n");fflush($handle);};
 $record(['state'=>'PREFLIGHT_PASS','prefix_tables'=>count($snapshot),'original_steps_confirmed'=>78,'recovery_sha256'=>$m['logical_sha256']]);
 foreach($m['operations']as$op){
  SalonDemo\SchemaInstallGuard::assertTarget();
  if($app['db']->getDefaultConnection()!=='mysql'||array_keys($app['db']->getConnections())!==['mysql']||$app['db']->connection()!==$c)throw new RuntimeException('Connection context changed.');
  SalonDemo\RecoveryContract::assertPrefix(SalonDemo\RecoveryContract::snapshot($c),SalonDemo\RecoveryContract::fingerprints($snapshot));
  $record(['state'=>'INTENT','position'=>$op['position'],'source'=>$op['source'],'sha256'=>$op['recovery_sha256']]);
  $migration=require __DIR__.'/prepared/'.$op['source'];$migration->up();
  $snapshot=SalonDemo\RecoveryContract::snapshot($c);
  $record(['state'=>'CONFIRMED','position'=>$op['position'],'definitions'=>$snapshot]);
 }
 $actual=array_keys($snapshot);$expected=$m['expected_final_tables'];sort($actual);sort($expected);
 if($actual!==$expected)throw new RuntimeException('Final table set differs.');
 $record(['state'=>'DDL_SEQUENCE_COMPLETED','recovery_steps'=>4,'original_steps'=>78,'tables'=>count($snapshot),'seeders_run'=>false]);
 echo "Recovery DDL completed; independent structural observation and administrative closure remain required.\n";
}catch(Throwable$error){
 if($handle){$record(['state'=>'STOPPED','class'=>get_class($error),'code'=>(string)$error->getCode(),'SQLSTATE'=>$error instanceof PDOException?($error->errorInfo[0]??null):null,'driver_code'=>$error instanceof PDOException?($error->errorInfo[1]??null):null]);}
 throw new RuntimeException('Recovery stopped. Preserve prefix/markers; no retry or cleanup. Close structural permissions.',previous:$error);
}finally{if($handle)fclose($handle);$app['db']->disconnect('mysql');}
