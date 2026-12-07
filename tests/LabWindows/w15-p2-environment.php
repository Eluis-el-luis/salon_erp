<?php
declare(strict_types=1);
umask(0077);$pid=(int)($argv[1]??0);if(posix_geteuid()!==0||$pid<2)exit(2);
$m=posix_getpwnam('mysql-w15');$status=file_get_contents('/proc/'.$pid.'/status');preg_match('/^PPid:\s+(\d+)/m',$status,$parent);preg_match('/^Uid:\s+(\d+)/m',$status,$uid);
$checks=['hostname'=>gethostname()==='salon-w15','executable'=>readlink('/proc/'.$pid.'/exe')==='/usr/sbin/mysqld','parent_systemd'=>(int)($parent[1]??0)===1,'mysql_principal'=>(int)($uid[1]??0)===$m['uid'],'private_namespace'=>readlink('/proc/'.$pid.'/ns/net')!==readlink('/proc/1/ns/net'),'inside_mysql_namespace'=>readlink('/proc/self/ns/net')===readlink('/proc/'.$pid.'/ns/net'),'loopback_only'=>array_values(array_diff(scandir('/sys/class/net'),['.','..']))===['lo']];
$foreign=[];$processes=[];foreach(glob('/proc/[0-9]*/cmdline')as$f){$id=(int)basename(dirname($f));$cmd=@file_get_contents($f);if(!$cmd)continue;$parts=explode("\0",rtrim($cmd,"\0"));$exe=basename($parts[0]);
    if(preg_match('/^(php(?:8\.3)?|apache2|nginx|php-fpm.*)$/',$exe)){
        // Only the environment checker itself is permitted before the installer starts.
        $processes[]=['pid'=>$id,'executable'=>@readlink(dirname($f).'/exe'),'argv'=>$parts];if($id!==getmypid())$foreign[]=$id;
    }
}
$checks['no_other_application_executor']=$foreign===[];
$out=['passed'=>!in_array(false,$checks,true),'checks'=>$checks,'mysql_pid'=>$pid,'mysql_parent'=>(int)($parent[1]??0),'mysql_uid'=>(int)($uid[1]??0),'mysql_executable'=>readlink('/proc/'.$pid.'/exe'),'mysql_cmdline'=>explode("\0",rtrim(file_get_contents('/proc/'.$pid.'/cmdline'),"\0")),'namespace'=>readlink('/proc/self/ns/net'),'base_namespace'=>readlink('/proc/1/ns/net'),'application_processes'=>$processes,'foreign_application_pids'=>$foreign];
file_put_contents(__DIR__.'/environment.json',json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));if(!$out['passed'])exit(3);
