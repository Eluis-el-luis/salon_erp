<?php
declare(strict_types=1);
// Diagnostic only. No autoload, SQL, configuration writes, power actions or repair.
namespace W15R6;
const MAX_DATA_BYTES=8192;
const TOTAL_BUDGET_SECONDS=45.0;
function dependencies():array {
    $required=['preg_match','preg_replace','json_encode','base64_encode','hash','hash_file','file_get_contents','readlink','lstat','gethostname','php_uname','microtime','stream_get_contents','stream_set_blocking','proc_open','proc_get_status','proc_close','usleep'];
    return ['PHP_version'=>PHP_VERSION,'PHP_minimum_satisfied'=>PHP_VERSION_ID>=80300,'missing_core_functions'=>array_values(array_filter($required,fn($f)=>!function_exists($f))),
        'declared_optional_function'=>'posix_geteuid','posix_available'=>function_exists('posix_geteuid'),
        'loaded_extensions'=>get_loaded_extensions(),'PDO_available'=>class_exists('PDO'),'PDO_mysql_available'=>extension_loaded('pdo_mysql'),'implicit_ctype_dependency'=>false,'business_or_SQL_authority'=>false];
}
function boundedRead(string $path,?callable $reader=null):array {
    $error=null;
    if($reader){$raw=$reader($path);}else{
        set_error_handler(static function(int $n,string $m)use(&$error):bool{$error=$m;return true;});
        try{$raw=file_get_contents($path,false,null,0,MAX_DATA_BYTES+1);}finally{restore_error_handler();}
    }
    if($raw===false)return ['path'=>$path,'status'=>'READ_FAILED','error'=>$error??'injected read failure','value'=>null];
    if(!is_string($raw))throw new \RuntimeException('Reader must return string or false');
    return ['path'=>$path,'status'=>'READ','value'=>substr($raw,0,MAX_DATA_BYTES),'truncated'=>strlen($raw)>MAX_DATA_BYTES];
}
function systemdPid(array $properties):?int {
    $v=$properties['MainPID']??null;
    return is_string($v)&&preg_match('/^[1-9][0-9]{0,8}$/D',$v)&&(int)$v>1?(int)$v:null;
}
function pidFile(?callable $reader=null):array {
    $r=boundedRead('/run/w15-mysql/mysqld.pid',$reader);
    if($r['status']!=='READ')return $r+['pid'=>null,'authority'=>false];
    if($r['truncated'])return ['path'=>$r['path'],'status'=>'INVALID_TRUNCATED_CONTENT','pid'=>null,'authority'=>false];
    $raw=trim($r['value']);$pid=systemdPid(['MainPID'=>$raw]);
    return ['path'=>$r['path'],'status'=>$pid===null?'INVALID_CONTENT':'PARSED_UNVERIFIED','pid'=>$pid,'authority'=>false,'truncated'=>$r['truncated']];
}
function properties(string $s):array{$v=[];foreach(explode("\n",trim($s))as$l){$p=strpos($l,'=');if($p!==false)$v[substr($l,0,$p)]=substr($l,$p+1);}return$v;}
function comparePid(array $file,?int $main):array {
    return ['file'=>$file,'MainPID'=>$main,'comparison'=>$file['pid']===null?'FILE_NOT_USABLE':($main===null?'MAINPID_NOT_USABLE':($file['pid']===$main?'MATCH':'STALE_OR_DIFFERENT')),'file_does_not_authorize_endpoint'=>true];
}
function commandCatalogue():array {
    return [
        'CPU'=>['/usr/bin/lscpu'], 'VIRTUALIZATION'=>['/usr/bin/systemd-detect-virt'],
        'NETWORK'=>['/usr/sbin/ip','-brief','address'], 'DISK'=>['/usr/bin/df','-h','/','/var/lib/w15-mysql'],
        'SERVICE'=>['/usr/bin/systemctl','show','w15-mysql.service','-p','MainPID','-p','ActiveState','-p','SubState','-p','Result','-p','User','-p','PrivateNetwork','-p','ExecMainStatus','-p','ExecStart','-p','TimeoutStopUSec'],
        'KERNEL_CURRENT'=>['/usr/bin/journalctl','-b','0','-k','--no-pager','-n','50','-o','short-monotonic'],
        'KERNEL_PREVIOUS'=>['/usr/bin/journalctl','-b','-1','-k','--no-pager','-n','50','-o','short-monotonic'],
        'MYSQL_CURRENT'=>['/usr/bin/journalctl','-b','0','-u','w15-mysql.service','--no-pager','-n','40','-o','short-monotonic'],
        'MYSQL_PREVIOUS'=>['/usr/bin/journalctl','-b','-1','-u','w15-mysql.service','--no-pager','-n','40','-o','short-monotonic'],
        'PACKAGES'=>['/usr/bin/dpkg-query','--show','--showformat=${Package} ${Version}\n','mysql-community-server-core','mysql-community-server','php8.3-cli'],
        'SYSTEMSTATE'=>['/usr/bin/systemctl','is-system-running'],
        'JOBS'=>['/usr/bin/systemctl','list-jobs','--no-pager','--plain'],
        'KERNEL_WARNINGS'=>['/usr/bin/journalctl','-b','0','-k','-p','warning','--no-pager','-n','60','-o','short-monotonic'],
        'RUNTIME_LOG'=>['/usr/bin/tail','-n','40','/var/log/w15/mysql-runtime.log'],
    ];
}
function commandSpec(string $name,?int $pid=null):array {
    if(in_array($name,['LISTENER','NAMESPACE'],true)){
        if($pid===null||$pid<2||$pid>999999999)throw new \RuntimeException('Invalid endpoint PID');
        $tail=$name==='LISTENER'?['/usr/bin/ss','-H','-ltnp','sport = :3317']:['/usr/sbin/ip','-brief','address'];
        return array_merge(['/usr/bin/timeout','--signal=TERM','3s','/usr/bin/nsenter','--target',(string)$pid,'--net'],$tail);
    }
    $c=commandCatalogue();if(!isset($c[$name]))throw new \RuntimeException('Unknown diagnostic command');
    return array_merge(['/usr/bin/timeout','--signal=TERM','3s'],$c[$name]);
}
function sanitize(string $s):string {
    return preg_replace('/(?i)((?:password|passwd|secret|token|authorization|PIN)\s*[:=]\s*)\S+/','$1<REDACTED>',substr($s,0,MAX_DATA_BYTES));
}
function nativeCommand(string $name,callable $checkpoint,?int $pid=null):array {
    $argv=commandSpec($name,$pid);$pipes=[];
    $p=proc_open($argv,[0=>['pipe','r'],1=>['pipe','w'],2=>['pipe','w']],$pipes);
    if(!is_resource($p))throw new \RuntimeException('Diagnostic child unavailable');
    fclose($pipes[0]);stream_set_blocking($pipes[1],false);stream_set_blocking($pipes[2],false);
    $text='';$errors='';$size=0;$start=microtime(true);$last=[];
    do{
        $a=stream_get_contents($pipes[1],4096);$b=stream_get_contents($pipes[2],4096);
        $size+=strlen($a)+strlen($b);$text.=substr($a,0,max(0,MAX_DATA_BYTES-strlen($text)));$errors.=substr($b,0,max(0,1024-strlen($errors)));
        $last=proc_get_status($p);if(!$last['running'])break;usleep(20000);
    }while(microtime(true)-$start<4.0);
    if($last['running']){
        // Preserve data BEFORE proc_close/resource destruction can wait on a stuck kernel worker.
        $checkpoint(['status'=>'WORKER_STILL_RUNNING','command'=>$name,'stdout'=>sanitize($text),'stderr'=>sanitize($errors),'host_must_stop_and_reconcile'=>true]);
        // No KILL, forced shutdown or pretence of a hard timeout. PHP resource cleanup can still wait.
        throw new \RuntimeException('Worker remains alive; hard completion deadline not guaranteed');
    }
    foreach([1,2]as$i)fclose($pipes[$i]);$rc=proc_close($p);if($rc===-1)$rc=$last['exitcode'];
    return ['command'=>$name,'argv'=>$argv,'exit'=>$rc,'stdout'=>sanitize($text),'stderr'=>sanitize($errors),'bytes_seen'=>$size,'truncated'=>$size>MAX_DATA_BYTES,'elapsed_seconds'=>microtime(true)-$start];
}
function processIdentity(array $state):bool {
    $p=$state['PROCESS']??[];$s=properties($state['SERVICE']['stdout']??'');$pid=systemdPid($s);
    $args=$p['cmdline']['value']??null;$net=$p['namespace']??null;$base=$p['base_namespace']??null;
    return $pid!==null&&($p['pid']??null)===$pid&&($state['SERVICE']['exit']??-1)===0
      &&($s['ActiveState']??'')==='active'&&($s['SubState']??'')==='running'&&($s['User']??'')==='mysql-w15'&&($s['PrivateNetwork']??'')==='yes'
      &&($p['exe']??null)==='/usr/sbin/mysqld'&&is_string($args)&&explode("\0",rtrim($args,"\0"))===['/usr/sbin/mysqld','--defaults-file=/etc/w15/mysql.cnf']
      &&is_string($net)&&is_string($base)&&preg_match('/^net:\[[0-9]+\]$/D',$net)&&preg_match('/^net:\[[0-9]+\]$/D',$base)&&$net!==$base
      &&($p['binary_sha256']??'')==='a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2'
      &&($p['config_sha256']??'')==='f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc';
}
function nativeProbe(string $name,array $state,callable $checkpoint):array {
    if(in_array($name,['LISTENER','NAMESPACE'],true)){
        if(!processIdentity($state))return ['status'=>'PROCESS_NOT_ACCREDITED','SQL_authorized'=>false];
        return nativeCommand($name,$checkpoint,$state['PROCESS']['pid']);
    }
    if($name==='ENV'){
        $d=dependencies();if(!$d['PHP_minimum_satisfied']||$d['missing_core_functions']||!$d['posix_available']||!$d['PDO_available']||!$d['PDO_mysql_available'])throw new \RuntimeException('Declared runtime dependency unavailable');
        if(PHP_VERSION!=='8.3.37')throw new \RuntimeException('Diagnostic PHP version mismatch');
        if(\posix_geteuid()!==0||gethostname()!=='salon-w15')throw new \RuntimeException('OS identity mismatch');
        return $d+['hostname'=>gethostname(),'effective_uid'=>\posix_geteuid(),'kernel'=>php_uname()];
    }
    if($name==='OS')return ['boot_id'=>boundedRead('/proc/sys/kernel/random/boot_id'),'release'=>boundedRead('/etc/os-release'),'uptime'=>boundedRead('/proc/uptime'),'load'=>boundedRead('/proc/loadavg'),'memory'=>boundedRead('/proc/meminfo')];
    if($name==='PIDFILE'){
        $f=pidFile();$main=systemdPid(properties($state['SERVICE']['stdout']??''));
        return comparePid($f,$main);
    }
    if($name==='PROCESS'){
        $main=systemdPid(properties($state['SERVICE']['stdout']??''));
        if($main===null)return ['status'=>'MAINPID_UNAVAILABLE_OR_INVALID','process_accredited'=>false];
        $exe=@readlink('/proc/'.$main.'/exe');if($exe!=='/usr/sbin/mysqld')return ['pid'=>$main,'exe'=>$exe,'process_accredited'=>false,'reason'=>'Executable mismatch; no unrelated command line read'];
        return ['pid'=>$main,'exe'=>$exe,'cmdline'=>boundedRead('/proc/'.$main.'/cmdline'),'status'=>boundedRead('/proc/'.$main.'/status'),
            'namespace'=>@readlink('/proc/'.$main.'/ns/net'),'base_namespace'=>readlink('/proc/1/ns/net'),'binary_sha256'=>hash_file('sha256','/usr/sbin/mysqld'),'config_sha256'=>hash_file('sha256','/etc/w15/mysql.cnf'),
            'process_accredited'=>false,'reason'=>'Observation only; separate SQL identity/namespace policy still required'];
    }
    if($name==='SOCKET'){$s=@lstat('/run/w15-mysql/mysql.sock');return ['exists'=>$s!==false,'is_socket'=>$s!==false&&($s['mode']&0170000)===0140000,'uid'=>$s['uid']??null,'listener_or_SQL_identity_not_inferred'=>true];}
    return nativeCommand($name,$checkpoint);
}
function collect(callable $probe,callable $emit,?callable $clock=null):array {
    $clock??=fn()=>microtime(true);$start=$clock();$out=['status'=>'STARTED','SQL_connections'=>0,'writes'=>0,'partial'=>[],'SQL_authorized'=>false];
    $steps=['ENV','OS','CPU','VIRTUALIZATION','NETWORK','DISK','SERVICE','PIDFILE','PROCESS','SOCKET','LISTENER','NAMESPACE','PACKAGES','SYSTEMSTATE','JOBS','KERNEL_CURRENT','KERNEL_WARNINGS','KERNEL_PREVIOUS','MYSQL_CURRENT','MYSQL_PREVIOUS','RUNTIME_LOG'];
    $emit(['sequence'=>0,'status'=>'STARTED','partial'=>[]]);$sequence=0;
    try{
        foreach($steps as$name){
            if($clock()-$start>=TOTAL_BUDGET_SECONDS)throw new \RuntimeException('Cooperative total time budget exceeded');
            $data=$probe($name,$out['partial'],$emit);
            if(strlen(json_encode($data,JSON_THROW_ON_ERROR))>32768)throw new \RuntimeException('Probe payload exceeds memory/output contract');
            $out['partial'][$name]=$data;$sequence++;
            $emit(['sequence'=>$sequence,'stage'=>$name,'status'=>'OBSERVED','data'=>$data]);
        }
        $out['process_identity_verified']=processIdentity($out['partial']);$out['endpoint_observed']=$out['process_identity_verified']&&($out['partial']['SOCKET']['is_socket']??false)&&($out['partial']['LISTENER']['exit']??-1)===0&&str_contains($out['partial']['LISTENER']['stdout']??'','127.0.0.1:3317');$out['status']='OBSERVED_NOT_SQL_AUTHORITY';
    }catch(\Throwable$e){$out['status']='BLOCKED';$out['error']=['class'=>get_class($e),'message'=>$e->getMessage()];}
    $out['elapsed_seconds']=$clock()-$start;$emit(['sequence'=>$sequence+1,'status'=>$out['status'],'completed_steps'=>array_keys($out['partial']),'error'=>$out['error']??null]);return$out;
}
if(!defined('W15_R6_TEST')){
    // Not launched in the guest under R4. Future native use needs a healthy, authorized maintenance scope.
    ini_set('display_errors','0');ini_set('zend.exception_ignore_args','1');ini_set('memory_limit','32M');
    $run='__RUN__';$counter=0;
    $emit=static function(array $frame)use($run,&$counter):void{
        echo "\nW15R6|".$run.'|FRAME'.(++$counter).'|'.base64_encode(json_encode($frame,JSON_THROW_ON_ERROR))."\n";flush();
    };
    $result=collect(__NAMESPACE__.'\\nativeProbe',$emit);
    echo "\nW15R6|".$run.'|RESULT|'.base64_encode(json_encode($result,JSON_THROW_ON_ERROR))."\n";
    exit($result['status']==='BLOCKED'?3:0);
}
