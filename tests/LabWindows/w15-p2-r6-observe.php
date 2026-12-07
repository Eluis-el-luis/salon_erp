<?php
declare(strict_types=1);
// Fixed read-only SQL catalogue. Native PDO, no bootstrap, no installer, no account changes.
ini_set('display_errors','0');ini_set('zend.exception_ignore_args','1');
$out=['run_id'=>'__RUN__','status'=>'NOT_OBSERVED','writes_executed'=>0];$admin=null;$observer=null;$identityVerified=false;
function readR6(PDO$db,string$sql):array{
    if(!preg_match('/^(SELECT|SHOW)\s/i',$sql)||str_contains($sql,';'))throw new RuntimeException('Non-read SQL prohibited');
    return $db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
}
function identityR6(PDO$db,string$account):array{
    $v=readR6($db,'SELECT VERSION() version,@@server_uuid uuid,@@datadir datadir,@@port port,@@socket socket,@@bind_address bind_address,DATABASE() db,CURRENT_USER() account,CURRENT_ROLE() roles,@@default_storage_engine engine,@@sql_mode sql_mode,CONNECTION_ID() cid')[0];
    foreach(['version'=>'8.4.13','uuid'=>'cc899a60-f0a3-11f1-9888-73d7ddcd6aad','datadir'=>'/var/lib/w15-mysql/','port'=>'3317','socket'=>'/run/w15-mysql/mysql.sock','bind_address'=>'127.0.0.1','db'=>'salon_demo_f1c','account'=>$account,'roles'=>'NONE','engine'=>'InnoDB','sql_mode'=>'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION']as$k=>$want)if((string)$v[$k]!==$want)throw new RuntimeException('SQL identity mismatch '.$k);return$v;
}
function grantR6(array$rows,string$user):array{
    $r=[];foreach($rows as$row){$line=array_values($row)[0];if(!preg_match('/^GRANT ([A-Z, ]+) ON (\*\.\*|`salon_demo_f1c`\.(?:\*|`[a-z_]+`)) TO `'.preg_quote($user,'/').'`@`127\.0\.0\.1`$/D',$line,$m))throw new RuntimeException('Unexpected grant identity/scope/role');foreach(explode(', ',$m[1])as$p)$r[]=$m[2].'|'.$p;}sort($r);return$r;
}
try{
    if(posix_geteuid()!==0||gethostname()!=='salon-w15')throw new RuntimeException('OS identity mismatch');
    $systemd=shell_exec('/usr/bin/timeout 3s /usr/bin/systemctl show w15-mysql.service -p MainPID --value');
    if(!is_string($systemd))throw new RuntimeException('systemd MainPID observation failed; PID not fabricated');
    $pid=trim($systemd);if(!preg_match('/^[0-9]+$/D',$pid)||(int)$pid<2||(string)$pid!=='__EXPECTED_PID__'||readlink('/proc/'.$pid.'/exe')!=='/usr/sbin/mysqld')throw new RuntimeException('MySQL process identity mismatch');
    $args=file_get_contents('/proc/'.$pid.'/cmdline');if($args===false||explode("\0",rtrim($args,"\0"))!==['/usr/sbin/mysqld','--defaults-file=/etc/w15/mysql.cnf'])throw new RuntimeException('MySQL process arguments mismatch');
    $out['OS']=['mysql_pid'=>(int)$pid,'namespace'=>readlink('/proc/self/ns/net'),'mysql_namespace'=>readlink('/proc/'.$pid.'/ns/net'),'base_namespace'=>readlink('/proc/1/ns/net'),'mysql_binary_sha256'=>hash_file('sha256','/usr/sbin/mysqld'),'config_sha256'=>hash_file('sha256','/etc/w15/mysql.cnf')];
    if($out['OS']['namespace']!==$out['OS']['mysql_namespace']||$out['OS']['namespace']===$out['OS']['base_namespace']||$out['OS']['mysql_binary_sha256']!=='a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2'||$out['OS']['config_sha256']!=='f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc')throw new RuntimeException('Process/config/namespace mismatch');
    if(!extension_loaded('pdo_mysql')||!function_exists('posix_geteuid'))throw new RuntimeException('Explicit PDO/POSIX dependencies unavailable');
    $options=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::ATTR_TIMEOUT=>5];
    $admin=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;dbname=salon_demo_f1c;charset=utf8mb4','root',file_get_contents('/root/w15/sql-admin.secret'),$options);
    $out['admin_identity']=identityR6($admin,'root@localhost');$identityVerified=true;
    $out['accounts']=readR6($admin,"SELECT User,Host,account_locked FROM mysql.user ORDER BY User,Host");
    $expectedAccounts=[['User'=>'mysql.infoschema','Host'=>'localhost','account_locked'=>'Y'],['User'=>'mysql.session','Host'=>'localhost','account_locked'=>'Y'],['User'=>'mysql.sys','Host'=>'localhost','account_locked'=>'Y'],['User'=>'root','Host'=>'localhost','account_locked'=>'N'],['User'=>'w15_observer','Host'=>'127.0.0.1','account_locked'=>'N'],['User'=>'w15_structural','Host'=>'127.0.0.1','account_locked'=>'Y'],['User'=>'w15_writer','Host'=>'127.0.0.1','account_locked'=>'N']];
    if($out['accounts']!==$expectedAccounts)throw new RuntimeException('Account inventory drift');
    $out['role_edges']=readR6($admin,"SELECT * FROM mysql.role_edges WHERE TO_USER IN ('w15_writer','w15_observer','w15_structural') AND TO_HOST='127.0.0.1'");
    $out['default_roles']=readR6($admin,"SELECT * FROM mysql.default_roles WHERE USER IN ('w15_writer','w15_observer','w15_structural') AND HOST='127.0.0.1'");
    if($out['role_edges']!==[]||$out['default_roles']!==[])throw new RuntimeException('Unexpected SQL roles');
    $expected=['writer'=>['*.*|USAGE','`salon_demo_f1c`.`w15_technical_probe`|INSERT','`salon_demo_f1c`.`w15_technical_probe`|SELECT','`salon_demo_f1c`.`w15_technical_probe`|UPDATE'],'observer'=>['*.*|USAGE','`salon_demo_f1c`.`w15_technical_probe`|SELECT'],'structural'=>['*.*|USAGE','`salon_demo_f1c`.*|CREATE','`salon_demo_f1c`.`w15_technical_probe`|ALTER','`salon_demo_f1c`.`w15_technical_probe`|INDEX','`salon_demo_f1c`.`w15_technical_probe`|REFERENCES']];
    foreach($expected as$role=>$tuples){$name='w15_'.$role;$rows=readR6($admin,'SHOW GRANTS FOR `'.$name.'`@`127.0.0.1`');$norm=grantR6($rows,$name);sort($tuples);$out['grants'][$role]=['original'=>$rows,'normalized'=>$norm,'matches_expected'=>$norm===$tuples];if($norm!==$tuples)throw new RuntimeException('Grant drift '.$role);}
    $locked=array_values(array_filter($out['accounts'],fn($r)=>$r['User']==='w15_structural'&&$r['Host']==='127.0.0.1'));if(count($locked)!==1||$locked[0]['account_locked']!=='Y')throw new RuntimeException('Structural account not locked');
    $out['schema']=readR6($admin,"SELECT SCHEMA_NAME,DEFAULT_CHARACTER_SET_NAME,DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='salon_demo_f1c'");
    if($out['schema']!==[['SCHEMA_NAME'=>'salon_demo_f1c','DEFAULT_CHARACTER_SET_NAME'=>'utf8mb4','DEFAULT_COLLATION_NAME'=>'utf8mb4_unicode_ci']])throw new RuntimeException('Schema defaults mismatch');
    $out['tables']=readR6($admin,"SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_f1c' ORDER BY TABLE_NAME");
    if(count($out['tables'])!==1||$out['tables'][0]['TABLE_NAME']!=='w15_technical_probe'||$out['tables'][0]['ENGINE']!=='InnoDB')throw new RuntimeException('Unexpected schema objects');
    $out['other_objects']=readR6($admin,"SELECT 'trigger' kind,TRIGGER_NAME name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='salon_demo_f1c' UNION ALL SELECT 'routine',ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='salon_demo_f1c' UNION ALL SELECT 'event',EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA='salon_demo_f1c'");if($out['other_objects']!==[])throw new RuntimeException('Unexpected trigger/routine/event');
    $out['technical_definition']=readR6($admin,'SHOW CREATE TABLE salon_demo_f1c.w15_technical_probe');
    $observer=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_demo_f1c;charset=utf8mb4','w15_observer',file_get_contents('/etc/w15/secrets/observer.secret'),$options);$out['observer_identity']=identityR6($observer,'w15_observer@127.0.0.1');
    $out['technical_rows']=readR6($observer,'SELECT id,value FROM w15_technical_probe ORDER BY id');if(count($out['technical_rows'])!==1||(string)$out['technical_rows'][0]['id']!=='1'||(string)$out['technical_rows'][0]['value']!=='42')throw new RuntimeException('Technical row mismatch');
    $out['connections']=array_map(fn($r)=>array_intersect_key($r,array_flip(['Id','User','Host','db','Command','Time','State'])),readR6($admin,'SHOW FULL PROCESSLIST'));
    $out['transactions']=['admin'=>$admin->inTransaction(),'observer'=>$observer->inTransaction()];$out['distinct_PDO_ids']=$out['admin_identity']['cid']!==$out['observer_identity']['cid'];$out['status']='OBSERVED_VALID';
}catch(Throwable$e){$out['status']=!$identityVerified&&$e instanceof PDOException?'ACCESS_UNAVAILABLE':'BLOCKED';$out['error']=['class'=>get_class($e),'message'=>$e->getMessage(),'SQLSTATE'=>$e instanceof PDOException?(string)$e->getCode():null];}
finally{$observer=null;$admin=null;$out['own_connections_closed']=true;}
echo "\nW15R1|__RUN__|__DATA_TAG__|".base64_encode(json_encode($out,JSON_THROW_ON_ERROR))."\n";
exit($out['status']==='OBSERVED_VALID'?0:($out['status']==='ACCESS_UNAVAILABLE'?10:3));
