<?php
declare(strict_types=1);
// Hashes only. No environment, application bootstrap, credentials or SQL.
$root=dirname(__DIR__,2);$clone='E:/laragon/www/salon-demo-202612';
$plan=json_decode(file_get_contents($root.'/docs/demo-04/schema-plan.json'),true,flags:JSON_THROW_ON_ERROR);
$reported=$plan['logical_sha256'];unset($plan['logical_sha256']);
$actual=hash('sha256',json_encode($plan,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));
$approved='a0911f7bca3428a40cc48964f24a7e3145736c5f404bac1e816e74788dca060c';
if($actual!==$approved||$reported!==$approved)throw new RuntimeException('Approved plan differs.');
foreach([$root,$clone]as$base){$files=glob($base.'/database/migrations/*.php');if(count($files)!==85)throw new RuntimeException('Migration set changed.');}
$executed=0;
foreach($plan['operations']as$op){
 foreach([$root,$clone]as$base)if(hash_file('sha256',$base.'/database/migrations/'.$op['source'])!==$op['source_sha256'])throw new RuntimeException('Source changed: '.$op['source']);
 if(!$op['execute'])continue;
 $path=$root.'/docs/demo-04/prepared/'.$op['source'];
 if(hash_file('sha256',$path)!==$op['prepared_sha256'])throw new RuntimeException('Prepared step changed.');
 $code=file_get_contents($path);
 if(preg_match('/function\s+down\s*\(|Schema::drop(?:IfExists)?\s*\(|->dropColumn\s*\(/',$code))throw new RuntimeException('Destructive operation or down present.');
 ++$executed;
}
if($executed!==82||count(glob($root.'/docs/demo-04/prepared/*.php'))!==82)throw new RuntimeException('Prepared set changed.');
$helpers=[];foreach(['install-prepared.php','SchemaInstallGuard.php']as$file)$helpers[$file]=hash_file('sha256',$root.'/docs/demo-04/'.$file);
$result=['utc'=>gmdate('c'),'approved_logical_sha256'=>$actual,'source_hashes_match_original_and_clone'=>85,'prepared_hashes_match'=>82,'installer_hashes'=>$helpers,'SQL_connections'=>0,'DDL_executed'=>0,'administrative_SQL_preflight'=>'PENDING_HEIDISQL_RESULTS'];
file_put_contents(__DIR__.'/preflight-offline.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
