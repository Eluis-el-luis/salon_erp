<?php
declare(strict_types=1);
$r=['OS_uid'=>posix_geteuid(),'net_namespace'=>readlink('/proc/self/ns/net'),'passed'=>false];
try{
    if((posix_getpwuid(posix_geteuid())['name']??'')!=='w15-writer')throw new RuntimeException('Own writer UID required');
    $r['own_secret_readable']=is_readable('/etc/w15/secrets/writer.secret');
    $r['admin_secret_readable']=is_readable('/root/w15/sql-admin.secret');
    $r['structural_secret_readable']=is_readable('/etc/w15/secrets/structural.secret');
    $r['source_readable']=is_readable('/opt/w15/sources/app/Services/CashDemoDurable/Protocol.php');
    $r['source_writable']=is_writable('/opt/w15/sources/app/Services/CashDemoDurable/Protocol.php');
    try{
        $db=new PDO('mysql:host=127.0.0.1;port=3317;dbname=salon_demo_f1c','w15_writer',file_get_contents('/etc/w15/secrets/writer.secret'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_TIMEOUT=>2]);
        throw new RuntimeException('Unmanaged writer unexpectedly reached private server');
    }catch(PDOException $e){if(($e->errorInfo[1]??0)!==2002)throw $e;$r['outside_TCP_denied']=['SQLSTATE'=>$e->errorInfo[0],'mysql_code'=>$e->errorInfo[1]];}
    try{
        $db=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;dbname=salon_demo_f1c','w15_writer',file_get_contents('/etc/w15/secrets/writer.secret'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
        throw new RuntimeException('Unmanaged writer unexpectedly reached administrative socket');
    }catch(PDOException $e){if(!in_array($e->errorInfo[1]??0,[2002,1045],true))throw $e;$r['outside_UNIX_denied']=['SQLSTATE'=>$e->errorInfo[0],'mysql_code'=>$e->errorInfo[1]];}
    if(!$r['own_secret_readable']||$r['admin_secret_readable']||$r['structural_secret_readable']||!$r['source_readable']||$r['source_writable'])throw new RuntimeException('OS isolation');
    $r['passed']=true;
}catch(Throwable $e){$r['failure']=['class'=>get_class($e),'code'=>$e->getCode()];}
echo json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES)."\n";exit($r['passed']?0:1);
