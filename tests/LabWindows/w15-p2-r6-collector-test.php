<?php
declare(strict_types=1);
define('W15_R6_TEST',true);require __DIR__.'/w15-p2-r6-health.php';
$n=0;function check4(bool $v):void{global$n;if(!$v)throw new RuntimeException('R6 assertion '.($n+1));$n++;}
function reject4(callable $f):void{$rejected=false;try{$f();}catch(Throwable $e){$rejected=true;}check4($rejected);}
use function W15R6\{boundedRead,systemdPid,pidFile,properties,collect,commandSpec,sanitize,dependencies,nativeProbe,comparePid};
foreach(['absent','unreadable']as$kind){$p=pidFile(fn($f)=>false);check4($p['status']==='READ_FAILED'&&$p['pid']===null&&!$p['authority']);}
foreach(['',"1\n",'0','-2','3x',"3\n4",'999999999999999999']as$v){$p=pidFile(fn($f)=>$v);check4($p['status']==='INVALID_CONTENT'&&$p['pid']===null);}
$p=pidFile(fn($f)=>"123\n");check4($p['pid']===123&&!$p['authority']);
check4(comparePid($p,456)['comparison']==='STALE_OR_DIFFERENT');check4(comparePid($p,123)['comparison']==='MATCH');check4(comparePid($p,null)['comparison']==='MAINPID_NOT_USABLE');
check4(comparePid(pidFile(fn($f)=>false),123)['comparison']==='FILE_NOT_USABLE');
$p=pidFile(fn($f)=>'123'.str_repeat(' ',9000));check4($p['status']==='INVALID_TRUNCATED_CONTENT'&&$p['pid']===null);
$r=boundedRead(__DIR__.'/R4_ABSENT_FILE');check4($r['status']==='READ_FAILED'&&is_string($r['error']));
$r=boundedRead('/fake',fn($f)=>str_repeat('A',20000));check4(strlen($r['value'])===8192&&$r['truncated']);
reject4(fn()=>boundedRead('/fake',fn($f)=>['bad']));
foreach([[],['MainPID'=>false],['MainPID'=>null],['MainPID'=>12],['MainPID'=>''],['MainPID'=>'1'],['MainPID'=>'0'],['MainPID'=>'2x'],['MainPID'=>"2\n"]]as$v)check4(systemdPid($v)===null);
foreach(['2','123','999999999']as$v)check4(systemdPid(['MainPID'=>$v])===(int)$v);
check4(properties("MainPID=123\nActiveState=stopping\n")===['MainPID'=>'123','ActiveState'=>'stopping']);
$f=[];$seen=[];$probe=function($name,$state,$emit)use(&$seen){$seen[]=$name;if($name==='SERVICE')return ['stdout'=>"MainPID=123\nActiveState=active\n"];return ['fixture'=>$name,'SQL'=>false];};
$emit=function($v)use(&$f){$f[]=$v;};$result=collect($probe,$emit,fn()=>0.0);
check4($result['status']==='OBSERVED_NOT_SQL_AUTHORITY'&&!$result['SQL_authorized']);check4(count($result['partial'])===21);check4(count($f)===23);check4($result['SQL_connections']===0&&$result['writes']===0);
foreach(array_keys($result['partial'])as$i=>$name)check4($f[$i+1]['stage']===$name&&$f[$i+1]['sequence']===$i+1);
// Real orchestration, explicit probe doubles: failure retains SERVICE and all earlier checkpoints.
$f=[];$result=collect(function($name,$state,$emit){if($name==='PROCESS')throw new RuntimeException('synthetic process read failure');return ['fixture'=>$name];},$emit,fn()=>0.0);
check4($result['status']==='BLOCKED');check4(isset($result['partial']['SERVICE']));check4(isset($result['partial']['PIDFILE']));check4(!isset($result['partial']['PROCESS']));check4($f[count($f)-1]['status']==='BLOCKED');
check4(count(array_filter($f,fn($v)=>($v['stage']??'')==='SERVICE'))===1);
$f=[];$calls=0;$clock=fn()=>0.0;
$result=collect(function($name,$state,$emit)use(&$calls){$calls++;if($name==='OS')return ['oversize'=>str_repeat('x',40000)];return ['fixture'=>$name];},$emit,$clock);
check4($result['status']==='BLOCKED'&&count($result['partial'])===1&&$calls===2);
$f=[];$ticks=0;$calls=0;$clock=function()use(&$ticks){return $ticks++===0?0.0:46.0;};
$result=collect(function()use(&$calls){$calls++;return [];},$emit,$clock);check4($result['status']==='BLOCKED'&&$calls===0&&$result['partial']===[]);
// Invalid MainPID is never converted to an arbitrary /proc endpoint.
$v=nativeProbe('PROCESS',['SERVICE'=>['stdout'=>'MainPID=bad']],fn($v)=>null);check4($v['status']==='MAINPID_UNAVAILABLE_OR_INVALID'&&!$v['process_accredited']);
$v=nativeProbe('SOCKET',[],fn($v)=>null);check4($v['listener_or_SQL_identity_not_inferred']); // only lstat fixed path; no service connection
$spec=commandSpec('SERVICE');check4($spec[0]==='/usr/bin/timeout'&&in_array('3s',$spec,true)&&in_array('show',$spec,true));
foreach(['DROP','KILL','RESTART','SQL','MYSQL_REPAIR','/bin/sh','SERVICE; poweroff']as$name)reject4(fn()=>commandSpec($name));
check4(!str_contains(sanitize('password=FAKE token=ABC PIN=1234'),'FAKE'));check4(!str_contains(sanitize('password=FAKE token=ABC PIN=1234'),'1234'));
$deps=dependencies();check4($deps['implicit_ctype_dependency']===false);check4($deps['missing_core_functions']===[]);
check4(!function_exists('ctype_digit'));check4(!function_exists('posix_geteuid'));
$f=[];$result=collect('W15R6\\nativeProbe',$emit,fn()=>0.0);check4($result['status']==='BLOCKED'&&$result['partial']===[]);check4(str_contains($result['error']['message'],'Declared runtime dependency'));
$state=['SERVICE'=>['exit'=>0,'stdout'=>"MainPID=123\nActiveState=active\nSubState=running\nUser=mysql-w15\nPrivateNetwork=yes\n"],
 'PROCESS'=>['pid'=>123,'exe'=>'/usr/sbin/mysqld','cmdline'=>['value'=>"/usr/sbin/mysqld\0--defaults-file=/etc/w15/mysql.cnf\0"],'namespace'=>'net:[22]','base_namespace'=>'net:[1]',
 'binary_sha256'=>'a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2','config_sha256'=>'f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc']];
check4(W15R6\processIdentity($state));
foreach(['exe','pid','namespace','base_namespace','binary_sha256','config_sha256','cmdline']as$key){$bad=$state;$bad['PROCESS'][$key]=null;check4(!W15R6\processIdentity($bad));}
$bad=$state;$bad['PROCESS']['namespace']='net:[1]';check4(!W15R6\processIdentity($bad));
reject4(fn()=>commandSpec('LISTENER',0));reject4(fn()=>commandSpec('LISTENER',null));check4(in_array('123',commandSpec('LISTENER',123),true));
echo json_encode(['passed'=>true,'assertions'=>$n,'PHP_host'=>PHP_VERSION,'scope'=>'OFFLINE_REAL_READER_ORCHESTRATION_AND_CLOSED_COMMAND_CATALOGUE_WITH_EXPLICIT_PROBE_CLOCK_DOUBLES','VM_executed'=>false,'SQL_connections'=>0,'native_ENV_missing_extension_fails_closed'=>true,'hard_kernel_IO_deadline_not_proven'=>true,'guest_command_pending'=>'/usr/bin/php8.3 -n -d extension=posix.so -d extension=mysqlnd.so -d extension=pdo.so -d extension=pdo_mysql.so'])."\n";
