<?php
declare(strict_types=1);
// R3 read-only diagnostics. No bootstrap, account alteration or database mutation.
ini_set('display_errors','0');ini_set('zend.exception_ignore_args','1');
function r3PidRead(string $path, ?callable $reader=null):array {
    $error=null;
    if($reader===null){
        set_error_handler(static function(int $n,string $m)use(&$error):bool{$error=$m;return true;});
        try{$raw=file_get_contents($path);}finally{restore_error_handler();}
    }else{$raw=$reader($path);}
    if($raw===false)return ['path'=>$path,'status'=>'READ_FAILED','error'=>$error??'injected read failure','pid'=>null,'authority'=>false];
    if(!is_string($raw))throw new RuntimeException('PID reader must return string or false');
    $value=trim($raw);
    if(!preg_match('/^[1-9][0-9]{0,8}$/D',$value)||(int)$value<2)return ['path'=>$path,'status'=>'INVALID_CONTENT','bytes'=>strlen($raw),'pid'=>null,'authority'=>false];
    return ['path'=>$path,'status'=>'PARSED_UNVERIFIED','pid'=>(int)$value,'authority'=>false];
}
function r3PidCompare(array $file,int $main,bool $processVerified):array {
    return ['file'=>$file,'systemd_main_pid'=>$main,'process_verified'=>$processVerified,
        'comparison'=>$file['pid']===null?'FILE_NOT_USABLE':($file['pid']===$main?'MATCH':'STALE_OR_DIFFERENT'),
        'service_available_not_inferred_from_pidfile'=>$processVerified&&$main>1];
}
function r3Command(array $argv,int $cap=6000):array {
    $pipes=[];$p=proc_open(array_merge(['/usr/bin/timeout','--signal=TERM','8s'],$argv),[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))return ['argv'=>$argv,'exit'=>null,'error'=>'proc_open unavailable'];
    fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);$text='';$errors='';$size=0;$deadline=microtime(true)+10;$last=[];
    do{$a=stream_get_contents($pipes[1]);$b=stream_get_contents($pipes[2]);$size+=strlen($a)+strlen($b);$text.=substr($a,0,max(0,$cap-strlen($text)));$errors.=substr($b,0,max(0,1000-strlen($errors)));$last=proc_get_status($p);if(!$last['running'])break;usleep(20000);}while(microtime(true)<$deadline);
    foreach([1,2]as$i)fclose($pipes[$i]);$rc=proc_close($p);if($rc===-1&&isset($last['exitcode']))$rc=$last['exitcode'];
    // Only technical commands below; redact potentially sensitive labelled diagnostics as a second boundary.
    $text=preg_replace('/(?i)((?:password|passwd|secret|token|authorization)\s*[:=]\s*)\S+/','$1<REDACTED>',$text);
    return ['argv'=>$argv,'exit'=>$rc,'stdout'=>$text,'stderr'=>$errors,'bytes_seen'=>$size,'truncated'=>$size>$cap];
}
function r3Properties(string $s):array{$a=[];foreach(explode("\n",trim($s))as$l){$p=strpos($l,'=');if($p!==false)$a[substr($l,0,$p)]=substr($l,$p+1);}return$a;}
function r3SystemdPid(array $properties):int {
    $value=$properties['MainPID']??null;
    return is_string($value)&&preg_match('/^[1-9][0-9]{0,8}$/D',$value)&&(int)$value>1?(int)$value:0;
}
function r3Health():array {
    $out=['run_id'=>'__RUN__','scope'=>'READ_ONLY_OS_HEALTH','SQL_connections'=>0,'writes_executed'=>0,'utc'=>gmdate('c')];
    if(posix_geteuid()!==0||gethostname()!=='salon-w15')throw new RuntimeException('OS identity mismatch');
    $out['os']=['hostname'=>gethostname(),'uid'=>posix_geteuid(),'kernel'=>php_uname(),'os_release'=>file_get_contents('/etc/os-release'),'uptime'=>file_get_contents('/proc/uptime'),'load'=>file_get_contents('/proc/loadavg'),'memory'=>file_get_contents('/proc/meminfo')];
    $out['cpu']=r3Command(['/usr/bin/lscpu'],3200);$out['virtualization']=r3Command(['/usr/bin/systemd-detect-virt'],200);
    $out['network']=r3Command(['/usr/sbin/ip','-brief','address'],1200);
    $out['disk']=r3Command(['/usr/bin/df','-h','/','/var/lib/w15-mysql'],1200);
    $properties=['MainPID','ActiveState','SubState','Result','ExecMainPID','ExecMainCode','ExecMainStatus','ExecStart','User','Group','ControlGroup','PrivateNetwork','RuntimeDirectory','RuntimeDirectoryMode','PIDFile','FragmentPath','DropInPaths','TimeoutStopUSec','ActiveEnterTimestamp','ExecMainStartTimestamp','NRestarts'];
    $command=['/usr/bin/systemctl','show','w15-mysql.service'];foreach($properties as$p){$command[]='-p';$command[]=$p;}
    $out['service']=r3Command($command,6500);$props=r3Properties($out['service']['stdout']);$out['properties']=$props;
    $main=r3SystemdPid($props);
    $out['hashes']=['binary'=>hash_file('sha256','/usr/sbin/mysqld'),'config'=>hash_file('sha256','/etc/w15/mysql.cnf')];
    $out['mysql_processes']=[];
    foreach(glob('/proc/[0-9]*/comm')as$f){$comm=@file_get_contents($f);if($comm===false||trim($comm)!=='mysqld')continue;$dir=dirname($f);$out['mysql_processes'][]=['pid'=>(int)basename($dir),'exe'=>@readlink($dir.'/exe'),'cmdline'=>str_replace("\0",' ',(string)@file_get_contents($dir.'/cmdline')),'status'=>@file_get_contents($dir.'/status'),'net_namespace'=>@readlink($dir.'/ns/net')];}
    $exe=$main>1?@readlink('/proc/'.$main.'/exe'):false;$cmd=$main>1?@file_get_contents('/proc/'.$main.'/cmdline'):false;
    $out['process']=['main_pid'=>$main,'exe'=>$exe,'cmdline'=>$cmd===false?null:explode("\0",rtrim($cmd,"\0")),'net_namespace'=>$main>1?@readlink('/proc/'.$main.'/ns/net'):null,'base_namespace'=>readlink('/proc/1/ns/net')];
    $expectedArgs=['/usr/sbin/mysqld','--defaults-file=/etc/w15/mysql.cnf'];
    $process=$out['service']['exit']===0&&($props['ActiveState']??'')==='active'&&($props['User']??'')==='mysql-w15'&&($props['PrivateNetwork']??'')==='yes'&&$exe==='/usr/sbin/mysqld'&&$out['process']['cmdline']===$expectedArgs&&$out['process']['net_namespace']!==$out['process']['base_namespace']&&count($out['mysql_processes'])===1&&$out['mysql_processes'][0]['pid']===$main&&$out['hashes']['binary']==='a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2'&&$out['hashes']['config']==='f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc';
    $out['pidfile']=r3PidCompare(r3PidRead('/run/w15-mysql/mysqld.pid'),$main,$process);
    $s=@lstat('/run/w15-mysql/mysql.sock');$out['socket']=['path'=>'/run/w15-mysql/mysql.sock','exists'=>$s!==false,'is_socket'=>$s!==false&&($s['mode']&0170000)===0140000,'uid'=>$s['uid']??null];
    if($process){$out['listener']=r3Command(['/usr/bin/nsenter','--target',(string)$main,'--net','/usr/bin/ss','-H','-ltnp','sport = :3317'],2000);$out['namespace_interfaces']=r3Command(['/usr/bin/nsenter','--target',(string)$main,'--net','/usr/sbin/ip','-brief','address'],1000);}
    $out['ready_for_SQL']=$process&&$out['socket']['is_socket']&&($out['listener']['exit']??-1)===0&&str_contains($out['listener']['stdout']??'','127.0.0.1:3317');
    $out['journals']=[];
    foreach(['0','-1']as$boot){
        $out['journals']['kernel_boot_'.$boot]=r3Command(['/usr/bin/journalctl','-b',$boot,'-k','--no-pager','-n','65','-o','short-monotonic'],8500);
        $out['journals']['mysql_boot_'.$boot]=r3Command(['/usr/bin/journalctl','-b',$boot,'-u','w15-mysql.service','--no-pager','-n','45','-o','short-monotonic'],6500);
    }
    $out['runtime_log']=r3Command(['/usr/bin/tail','-n','45','/var/log/w15/mysql-runtime.log'],8500);
    $out['status']='OBSERVED';return$out;
}
if(!defined('W15_R3_TEST')){
    try{$out=r3Health();$rc=0;}catch(Throwable$e){$out=['run_id'=>'__RUN__','status'=>'BLOCKED','error'=>['class'=>get_class($e),'message'=>$e->getMessage()],'writes_executed'=>0];$rc=3;}
    echo "\nW15R1|__RUN__|__DATA_TAG__|".base64_encode(json_encode($out,JSON_THROW_ON_ERROR))."\n";exit($rc);
}
