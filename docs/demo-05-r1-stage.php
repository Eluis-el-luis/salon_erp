<?php
declare(strict_types=1);
// File staging only; no environment/credential loading, Laravel bootstrap or SQL.
$source=__DIR__.'/demo-05-r1';$root='E:/laragon/www/salon-demo-202612';$dest=$root.'/docs/demo-05-r1';
require $source.'/RecoveryContract.php';
$m=SalonDemo\RecoveryContract::manifest($source);
if($m['logical_sha256']!=='c7bf196e2ecabe1ddae122589f1ad6798d9512990dc75af9d10229f79c64a62e')throw new RuntimeException('Approved recovery hash differs.');
if(file_exists($dest)||file_exists($root.'/storage/app/private/demo-schema-recovery-r1.jsonl'))throw new RuntimeException('Recovery staging/marker exists. Preserve and stop.');
if(hash_file('sha256',$root.'/storage/app/private/demo-schema-installation.jsonl')!==$m['original_journal_sha256']||hash_file('sha256',$root.'/storage/app/private/demo05-schema-observer.json')!==$m['prefix_observer_sha256'])throw new RuntimeException('Original evidence changed.');
foreach($m['operations']as$op)if(hash_file('sha256',$root.'/database/migrations/'.$op['source'])!==$op['historical_source_sha256'])throw new RuntimeException('Historical source changed.');
if(!is_file($root.'/.env.schema')||is_file($root.'/bootstrap/cache/config.php'))throw new RuntimeException('Private structural environment missing or cached configuration present.');
mkdir($dest.'/prepared',0777,true);
foreach($m['files']as$file=>$hash){
 if(!copy($source.'/'.$file,$dest.'/'.$file)||hash_file('sha256',$dest.'/'.$file)!==$hash)throw new RuntimeException('Staging hash differs.');
}
foreach(['recovery-manifest.json','recovery-approval.pending.json']as$file)if(!copy($source.'/'.$file,$dest.'/'.$file))throw new RuntimeException('Manifest staging failed.');
$a=['approved'=>true,'package_sha256'=>$m['logical_sha256'],'authority'=>'Explicit developer approval of DEMO-05-R1 package hash','scope'=>'Positions 82-85 only; no seeders or business activation'];
file_put_contents($dest.'/recovery-approval.json',json_encode($a,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");
SalonDemo\RecoveryContract::approved($dest);
$result=['utc'=>gmdate('c'),'status'=>'STAGED_AND_APPROVED','package_sha256'=>$m['logical_sha256'],'destination'=>$dest,'files_verified'=>count($m['files']),'positions'=>[82,83,84,85],'original_journal_unchanged'=>true,'prefix_observer_unchanged'=>true,'credentials_loaded_or_copied'=>false,'SQL_connections'=>0,'DDL_executed'=>0,'account_unlock_executed'=>false,'next_requirement'=>'Temporary schema-only grants and manual unlock; actual PDO/prefix revalidation before first DDL'];
file_put_contents(__DIR__.'/demo-05-r1-stage.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n");echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";
