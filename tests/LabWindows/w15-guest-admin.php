<?php
declare(strict_types=1);
// Guest root provisioning only. Passwords are generated here, never embedded in source/argv/logs.
umask(0077);$phase=$argv[1]??'setup';
try{
    if(posix_geteuid()!==0||gethostname()!=='salon-w15')throw new RuntimeException('Guest root identity');
    $auto=file_get_contents('/var/lib/w15-mysql/auto.cnf');preg_match('/server-uuid=([a-f0-9-]{36})/',$auto,$m);$uuid=$m[1]??'';
    if(!$uuid||$uuid==='9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b')throw new RuntimeException('New datadir UUID');
    $secret='/root/w15/sql-admin.secret';
    if($phase==='setup'){
        if(file_exists($secret))throw new RuntimeException('No account bootstrap replay');
        preg_match('/A temporary password is generated for root@localhost: (\S+)/',file_get_contents('/var/log/w15/mysql-initialize.private'),$pw);
        if(empty($pw[1]))throw new RuntimeException('Secure initialization password absent');
        $db=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;charset=utf8mb4','root',$pw[1],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::MYSQL_ATTR_CAN_HANDLE_EXPIRED_PASSWORDS=>true]);
        $admin=base64_encode(random_bytes(36));$db->exec("ALTER USER 'root'@'localhost' IDENTIFIED BY ".$db->quote($admin));file_put_contents($secret,$admin,LOCK_EX);chmod($secret,0600);unset($pw);
    }else{$db=new PDO('mysql:unix_socket=/run/w15-mysql/mysql.sock;charset=utf8mb4','root',file_get_contents($secret),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);}
    $identity=$db->query('SELECT VERSION() version,@@server_uuid uuid,@@port port,@@datadir datadir,@@socket socket,@@bind_address bind_address,@@sql_mode sql_mode,@@default_storage_engine engine,CURRENT_USER() account,CURRENT_ROLE() roles')->fetch(PDO::FETCH_ASSOC);
    if($identity['uuid']!==$uuid||!str_starts_with($identity['version'],'8.4.')||(int)$identity['port']!==3317||$identity['bind_address']!=='127.0.0.1'||rtrim($identity['datadir'],'/')!=='/var/lib/w15-mysql')throw new RuntimeException('Actual server identity mismatch');
    if($phase==='setup'){
        $db->exec('CREATE DATABASE salon_demo_f1c CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
        $db->exec('CREATE TABLE salon_demo_f1c.w15_technical_probe (id BIGINT UNSIGNED PRIMARY KEY,value BIGINT NOT NULL CHECK (value>=0)) ENGINE=InnoDB');
        $db->exec('INSERT INTO salon_demo_f1c.w15_technical_probe VALUES (1,42)');
        chmod('/etc/w15/secrets',0711);
        foreach(['writer','observer','structural']as$role){
            $password=base64_encode(random_bytes(36));$name='w15_'.$role;
            $db->exec("CREATE USER '$name'@'127.0.0.1' IDENTIFIED BY ".$db->quote($password).($role==='structural'?' ACCOUNT LOCK':''));
            $path='/etc/w15/secrets/'.$role.'.secret';file_put_contents($path,$password,LOCK_EX);
            if($role!=='structural'){chgrp($path,'w15-'.$role);chmod($path,0640);}else chmod($path,0600);
        }
        $db->exec("GRANT SELECT,INSERT,UPDATE ON salon_demo_f1c.w15_technical_probe TO 'w15_writer'@'127.0.0.1'");
        $db->exec("GRANT SELECT ON salon_demo_f1c.w15_technical_probe TO 'w15_observer'@'127.0.0.1'");
        $db->exec("GRANT CREATE ON salon_demo_f1c.* TO 'w15_structural'@'127.0.0.1'");
        $db->exec("GRANT ALTER,INDEX,REFERENCES ON salon_demo_f1c.w15_technical_probe TO 'w15_structural'@'127.0.0.1'");
        copy('/var/lib/w15-mysql/public_key.pem','/etc/w15/mysql-public-key.pem');chmod('/etc/w15/mysql-public-key.pem',0444);
        foreach(['writer','observer']as$role){
            $out='/var/lib/w15-'.$role.'/evidence';mkdir($out,0700);chown($out,'w15-'.$role);chgrp($out,'w15-'.$role);
            $unit="[Unit]\nDescription=W15 $role fixed technical probe\nRequires=w15-mysql.service\nAfter=w15-mysql.service\nJoinsNamespaceOf=w15-mysql.service\n[Service]\nType=oneshot\nUser=w15-$role\nGroup=w15-$role\nPrivateNetwork=yes\nPrivateTmp=yes\nPrivateDevices=yes\nNoNewPrivileges=yes\nCapabilityBoundingSet=\nRestrictNamespaces=yes\nProtectSystem=strict\nProtectHome=yes\nProtectKernelTunables=yes\nProtectControlGroups=yes\nProtectProc=invisible\nRestrictAddressFamilies=AF_UNIX AF_INET\nSystemCallFilter=~clone clone3 fork vfork\nReadWritePaths=$out\nExecStart=/usr/bin/php8.3 -n -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so -d extension=posix.so -d display_errors=0 -d log_errors=0 -d zend.exception_ignore_args=1 -d disable_functions=exec,shell_exec,system,passthru,proc_open,popen,pcntl_exec,dl /opt/w15/bootstrap/w15-guest-probe.php $role\n";
            file_put_contents('/etc/systemd/system/w15-'.$role.'-probe.service',$unit);chmod('/etc/systemd/system/w15-'.$role.'-probe.service',0644);
        }
        exec('/bin/systemctl daemon-reload',$unused,$rc);if($rc!==0)throw new RuntimeException('Unit reload');
    }
    $accounts=$db->query("SELECT User,Host,account_locked FROM mysql.user ORDER BY User,Host")->fetchAll(PDO::FETCH_ASSOC);
    $grants=[];foreach(['writer','observer','structural']as$role)$grants[$role]=$db->query("SHOW GRANTS FOR 'w15_$role'@'127.0.0.1'")->fetchAll(PDO::FETCH_COLUMN);
    $result=['stage'=>$phase,'identity'=>$identity,'accounts'=>$accounts,'grants'=>$grants,'schema_objects'=>$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_f1c'")->fetchAll(PDO::FETCH_ASSOC),
        'old_account_names_present'=>count(array_filter($accounts,fn($a)=>str_starts_with($a['User'],'lab_w01_'))),'server_binary_sha256'=>hash_file('sha256','/usr/sbin/mysqld'),'configuration_sha256'=>hash_file('sha256','/etc/w15/mysql.cnf'),
        'PHP'=>PHP_VERSION,'durable_protocol'=>2,'F1c_enabled'=>false,'commercial_ready'=>false];
    if($phase==='final')foreach(['writer','observer']as$role){$path='/var/lib/w15-'.$role.'/evidence/probe.json';$result['probes'][$role]=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);if(($result['probes'][$role]['passed']??false)!==true)throw new RuntimeException('Probe failed');}
    file_put_contents('/var/lib/w15/'.$phase.'-identity.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    echo 'W15|SQL_IDENTITY|'.json_encode(['stage'=>$phase,'uuid'=>$uuid,'version'=>$identity['version'],'commercial_ready'=>false])."\n";
}catch(Throwable$e){echo 'W15|FAILED|'.json_encode(['stage'=>$phase,'class'=>get_class($e),'code'=>$e->getCode()])."\n";exit(1);}
