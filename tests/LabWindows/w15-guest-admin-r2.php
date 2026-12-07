<?php
declare(strict_types=1);
// New VM only. Official CLI handles expired root bootstrap; PDO never receives admin credentials in argv.
umask(0077);
try {
    if (posix_geteuid() !== 0 || gethostname() !== 'salon-w15') throw new RuntimeException('Own new guest root required');
    if (file_exists('/root/w15/sql-admin.secret') || file_exists('/root/w15/sql-admin.pending.secret')) throw new RuntimeException('No bootstrap replay or uncertain-password retry');
    $auto=file_get_contents('/var/lib/w15-mysql/auto.cnf');preg_match('/server-uuid=([a-f0-9-]{36})/',$auto,$m);
    if(empty($m[1])||$m[1]==='9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b')throw new RuntimeException('New initialized identity required');
    preg_match('/A temporary password is generated for root@localhost: (\S+)/',file_get_contents('/var/log/w15/mysql-initialize.private'),$pw);
    if(empty($pw[1]))throw new RuntimeException('Private secure initialization password absent');
    $escape=static fn(string $s):string=>str_replace(["\\",'"',"\r","\n"],["\\\\",'\\"','\\r','\\n'],$s);
    $conf='/root/w15/bootstrap-client.private.cnf';
    file_put_contents($conf,"[client]\nuser=root\nsocket=/run/w15-mysql/mysql.sock\npassword=\"".$escape($pw[1])."\"\n",LOCK_EX);chmod($conf,0600);unset($pw);
    $admin=base64_encode(random_bytes(36));file_put_contents('/root/w15/sql-admin.pending.secret',$admin,LOCK_EX);chmod('/root/w15/sql-admin.pending.secret',0600);
    $process=proc_open(['/usr/bin/mysql','--defaults-file='.$conf,'--no-login-paths','--connect-expired-password','--batch','--skip-column-names'],[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes,null,['PATH'=>'/usr/bin:/bin','LANG'=>'C.UTF-8']);
    if(!is_resource($process))throw new RuntimeException('Private client launch');
    fwrite($pipes[0],"ALTER USER 'root'@'localhost' IDENTIFIED BY '$admin';\n");fclose($pipes[0]);
    $privateOut=stream_get_contents($pipes[1]);$privateErr=stream_get_contents($pipes[2]);fclose($pipes[1]);fclose($pipes[2]);$rc=proc_close($process);
    if($rc!==0){file_put_contents('/root/w15/client-failure.private',$privateErr,LOCK_EX);throw new RuntimeException('Expired-password client failed; retain pending candidate', $rc);}
    file_put_contents('/root/w15/sql-admin.secret',$admin,LOCK_EX);chmod('/root/w15/sql-admin.secret',0600);
    $db=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;charset=utf8mb4','root',$admin,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);unset($admin,$privateOut,$privateErr);
    $i=$db->query('SELECT VERSION() version,@@server_uuid uuid,@@port port,@@datadir datadir,@@bind_address bind_address')->fetch(PDO::FETCH_ASSOC);
    if($i['uuid']!==$m[1]||!str_starts_with($i['version'],'8.4.')||(int)$i['port']!==3317||rtrim($i['datadir'],'/')!=='/var/lib/w15-mysql'||$i['bind_address']!=='127.0.0.1')throw new RuntimeException('Actual server identity mismatch');
    // Preserve and reuse reviewed setup after replacing only its already completed root-authentication block.
    $source=file_get_contents('/opt/w15/bootstrap/w15-guest-admin.php');
    $start=strpos($source,"    if(\$phase==='setup'){");$end=strpos($source,"    \$identity=",$start);
    if($start===false||$end===false)throw new RuntimeException('Known original setup block absent');
    $source=substr($source,0,$start)."    \$db=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;charset=utf8mb4','root',file_get_contents('/root/w15/sql-admin.secret'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);\n".substr($source,$end);
    $compiled='/opt/w15/bootstrap/w15-guest-accounts-reviewed.php';if(file_exists($compiled))throw new RuntimeException('No account setup replay');
    file_put_contents($compiled,$source,LOCK_EX);chmod($compiled,0600);
    unset($db);require $compiled;
} catch(Throwable $e) {
    echo 'W15|FAILED|'.json_encode(['stage'=>'admin-r2','class'=>get_class($e),'code'=>$e->getCode()])."\n";exit(1);
}
