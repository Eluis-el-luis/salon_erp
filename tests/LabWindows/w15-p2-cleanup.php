<?php
declare(strict_types=1);
// Independent emergency/final maintenance cleanup. Never DDL or business DML.
require __DIR__.'/W15P2StructuralTarget.php';umask(0077);
$file=__DIR__.'/evidence/progress.jsonl';$events=is_file($file)?file($file,FILE_IGNORE_NEW_LINES):[];$verified=false;
foreach($events as$line){$row=json_decode($line,true);if(($row['kind']??'')==='preflight_passed')$verified=true;}
if(!$verified){echo "P2|SAFETY_CLEANUP|NO_VERIFIED_PREFLIGHT\n";exit(0);}
try{
 $pdo=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;dbname=salon_demo_f1c;charset=utf8mb4','root',file_get_contents('/root/w15/sql-admin.secret'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5]);W15P2StructuralTarget::identity($pdo,'root@localhost');
 $m=json_decode(file_get_contents(__DIR__.'/observed-profile.json'),true,512,JSON_THROW_ON_ERROR);$original=W15P2StructuralTarget::grants($m['grants']['structural'],'w15_structural');
 $actual=$pdo->query('SHOW GRANTS FOR `w15_structural`@`127.0.0.1`')->fetchAll(PDO::FETCH_COLUMN);$norm=W15P2StructuralTarget::grants($actual,'w15_structural');$excess=array_values(array_diff($norm,$original));$revoked=[];
 $plan=json_decode(file_get_contents(__DIR__.'/ddl-manifest.json'),true,512,JSON_THROW_ON_ERROR);$allowed=array_unique(array_column($plan['statements'],'table'));$allowed[]='w15_technical_probe';
 foreach($excess as$t){if(!preg_match('/^w15_structural@127\.0\.0\.1\|`salon_demo_f1c`\.`([a-z_]+)`\|(ALTER|CREATE|INSERT|INDEX|REFERENCES)$/D',$t,$g)||!in_array($g[1],$allowed,true))throw new RuntimeException('Cleanup refuses unknown privilege');$sql='REVOKE '.$g[2].' ON `salon_demo_f1c`.`'.$g[1].'` FROM `w15_structural`@`127.0.0.1`';$pdo->exec($sql);$revoked[]=$sql;}
 $locked=$pdo->query("SELECT account_locked FROM mysql.user WHERE User='w15_structural' AND Host='127.0.0.1'")->fetchColumn();if($locked!=='Y')$pdo->exec('ALTER USER `w15_structural`@`127.0.0.1` ACCOUNT LOCK');
 $grants=[];foreach(['structural','writer','observer']as$r){$grants[$r]=$pdo->query('SHOW GRANTS FOR `w15_'.$r.'`@`127.0.0.1`')->fetchAll(PDO::FETCH_COLUMN);if(W15P2StructuralTarget::grants($grants[$r],'w15_'.$r)!==W15P2StructuralTarget::grants($m['grants'][$r],'w15_'.$r))throw new RuntimeException('Cleanup original grant mismatch');}
 $result=['verified'=>true,'revoked'=>$revoked,'grants'=>$grants,'structural_locked'=>true,'PDO_in_transaction'=>$pdo->inTransaction(),'named_lock_owner'=>$pdo->query("SELECT IS_USED_LOCK('w15-p2-structural-cc899a60')")->fetchColumn(),'connections'=>$pdo->query('SHOW FULL PROCESSLIST')->fetchAll(PDO::FETCH_ASSOC)];
 $path=__DIR__.'/evidence/safety-cleanup-'.bin2hex(random_bytes(6)).'.json';file_put_contents($path,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));if($result['named_lock_owner']!==null||$result['PDO_in_transaction']||count($result['connections'])!==1)throw new RuntimeException('Pending installer connection/lock');echo "P2|SAFETY_CLEANUP|VERIFIED\n";
}catch(Throwable$e){file_put_contents(__DIR__.'/evidence/safety-cleanup-error-'.bin2hex(random_bytes(6)).'.json',json_encode(['error'=>$e->getMessage()]));echo "P2|SAFETY_CLEANUP|FAILED\n";exit(4);}
