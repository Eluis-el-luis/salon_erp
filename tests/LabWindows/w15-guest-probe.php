<?php
declare(strict_types=1);
$role=$argv[1]??'';$result=['role'=>$role,'passed'=>false];
try{
    if(!in_array($role,['writer','observer'],true))throw new RuntimeException('Unknown technical role');
    $password=file_get_contents('/etc/w15/secrets/'.$role.'.secret');
    $db=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_demo_f1c;charset=utf8mb4','w15_'.$role,$password,
        [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_SERVER_PUBLIC_KEY=>'/etc/w15/mysql-public-key.pem']);unset($password);
    $identity=$db->query('SELECT VERSION() version,@@server_uuid uuid,@@datadir datadir,@@port port,DATABASE() db,CURRENT_USER() account,CURRENT_ROLE() roles,CONNECTION_ID() cid')->fetch(PDO::FETCH_ASSOC);
    if($identity['uuid']==='9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'||$identity['db']!=='salon_demo_f1c'||$identity['account']!=='w15_'.$role.'@127.0.0.1'||$identity['roles']!=='NONE')throw new RuntimeException('Identity');
    $deny=function(string$label,string$sql)use($db,&$result):void{try{$db->exec($sql);throw new RuntimeException('Unexpected permission');}catch(PDOException$e){if(!in_array($e->errorInfo[1]??0,[1142,1044,1045,1227],true))throw$e;$result['denied'][$label]=['SQLSTATE'=>$e->errorInfo[0],'mysql_code'=>$e->errorInfo[1]];}};
    if($role==='observer')$deny('DML','INSERT INTO w15_technical_probe VALUES (91,1)');
    else{$db->beginTransaction();$db->exec('INSERT INTO w15_technical_probe VALUES (92,1)');$db->exec('UPDATE w15_technical_probe SET value=2 WHERE id=92');$db->rollBack();}
    $deny('DDL','CREATE TABLE w15_forbidden_ddl (id INT)');
    $deny('GRANT_OPTION',"GRANT SELECT ON salon_demo_f1c.w15_technical_probe TO 'w15_$role'@'127.0.0.1'");
    $result+=['identity'=>$identity,'OS_uid'=>posix_geteuid(),'PID'=>getmypid(),'net_namespace'=>readlink('/proc/self/ns/net'),'grants'=>$db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN),
        'admin_secret_readable'=>is_readable('/root/w15/sql-admin.secret'),'structural_secret_readable'=>is_readable('/etc/w15/secrets/structural.secret'),'open_transaction'=>$db->inTransaction(),
        'technical_rows'=>(int)$db->query('SELECT COUNT(*) FROM w15_technical_probe')->fetchColumn()];
    if($result['admin_secret_readable']||$result['structural_secret_readable']||$result['open_transaction']||$result['technical_rows']!==1)throw new RuntimeException('Isolation/residue');
    $result['passed']=true;
}catch(Throwable$e){$result['failure']=['class'=>get_class($e),'code'=>$e->getCode()];}
file_put_contents('/var/lib/w15-'.$role.'/evidence/probe.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES));exit($result['passed']?0:1);
