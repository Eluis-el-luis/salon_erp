<?php
declare(strict_types=1);
require __DIR__.'/w15-p2-r7-probes.php';
use W15R7\{Probe,Outcome,ReadFault};use function W15R7\{spec,observeOne,reconcile};
$count=0;function yes7(bool$v):void{global$count;if(!$v)throw new RuntimeException('R7 assertion '.($count+1));$count++;}
function no7(callable$f):void{$bad=false;try{$f();}catch(Throwable$e){$bad=true;}yes7($bad);}
$run='P2R7-0123456789ABCDEF0123456789ABCDEF';$samples=['MAINPID'=>"123\n",'PROC_EXISTS'=>'DIRECTORY','STATUS'=>"Name:\tmysqld\nState:\tS (sleeping)\nPid:\t123\n",'CMDLINE'=>"/usr/sbin/mysqld\0--defaults-file=/etc/w15/mysql.cnf\0",'EXECUTABLE'=>'/usr/sbin/mysqld','NAMESPACE'=>'net:[42]','BASE_NAMESPACE'=>'net:[1]','BINARY_HASH'=>str_repeat('a',64),'CONFIG_HASH'=>str_repeat('b',64)];
foreach(Probe::cases()as$p){
 $e=[];$emit=function($v)use(&$e){$e[]=$v;};$reader=function($plan)use(&$e,$samples){yes7(count($e)===1&&$e[0]['checkpoint']==='BEFORE');return ['data'=>$samples[$plan['probe']]];};
 $r=observeOne($run,'ONE_'.$p->value,$p,123,$reader,$emit);
 yes7(count($e)===2&&$r['checkpoint']==='AFTER'&&$r['outcome']==='READ');yes7(reconcile($e)['state']==='RETURN_OBSERVED');yes7(!reconcile($e)['worker_terminated']);
}
foreach([null,0,1,-2,1000000000]as$pid)no7(fn()=>spec(Probe::Status,$pid));
foreach([Outcome::Missing,Outcome::Permission,Outcome::Failed]as$status){$e=[];$emit=function($v)use(&$e){$e[]=$v;};$r=observeOne($run,'FAULT',Probe::Status,123,fn($s)=>throw new ReadFault($status,'synthetic classified read error'),$emit);yes7($r['outcome']===$status->value&&count($e)===2);}
$e=[];$emit=function($v)use(&$e){$e[]=$v;};$r=observeOne($run,'SHORT',Probe::Status,123,fn($s)=>['data'=>'State: S','truncated'=>true],$emit);yes7($r['outcome']==='INCOMPLETE');
$e=[];$r=observeOne($run,'LONG',Probe::Cmdline,123,fn($s)=>['data'=>str_repeat('x',5000)],$emit);yes7($r['outcome']==='INCOMPLETE');yes7(strlen(base64_decode($r['data_base64'],true))===2048);
$e=[];$r=observeOne($run,'BAD_PID',Probe::MainPid,null,fn($s)=>['data'=>'0'],$emit);yes7($r['outcome']==='INVALID');
$e=[];$r=observeOne($run,'BAD_EXE',Probe::Executable,123,fn($s)=>['data'=>'/bin/bash'],$emit);yes7($r['outcome']==='INVALID');
// Simulated no-return at the reader boundary: exception stands for an interrupted observer, not kernel cancellation.
$e=[];no7(fn()=>observeOne($run,'BLOCK',Probe::Cmdline,123,fn($s)=>throw new LogicException('SIMULATED_NO_REPLY'),$emit));yes7(count($e)===1&&$e[0]['checkpoint']==='BEFORE');yes7(reconcile($e)['state']==='NO_AFTER_UNCERTAIN');yes7(!reconcile($e)['retry_allowed']);
$wrong=$e[0];$wrong['checkpoint']='AFTER';$wrong['operation_id']='OTHER';yes7(reconcile([$e[0],$wrong])['state']==='NO_AFTER_UNCERTAIN');
yes7(reconcile([])['state']==='INVALID_OR_AMBIGUOUS_EVIDENCE');
$e=[];$r=observeOne($run,'GONE',Probe::ProcExists,123,fn($s)=>['data'=>'ABSENT'],$emit);yes7($r['outcome']==='PROCESS_OR_FILE_DISAPPEARED');
$e=[];$r=observeOne($run,'BAD_READER',Probe::Status,123,fn($s)=>false,$emit);yes7($r['outcome']==='READ_FAILED');
$wrong=$e[1];$wrong['subject_pid']=124;yes7(reconcile([$e[0],$wrong])['state']==='NO_AFTER_UNCERTAIN');yes7(reconcile([$e[0],$e[1],$e[1]])['state']==='DUPLICATE_AFTER');
no7(fn()=>Probe::from('SQL'));
foreach([Probe::BinaryHash,Probe::ConfigHash]as$p){$s=spec($p);yes7($s['group']==='DEFERRED_HASH_NOT_LIVENESS');yes7($s['input_bytes']==='ENTIRE_FIXED_FILE');yes7(!$s['hard_kernel_timeout_guaranteed']);}
no7(fn()=>observeOne('BAD','X',Probe::Status,123,fn($s)=>[],fn($s)=>null));
echo json_encode(['passed'=>true,'assertions'=>$count,'scope'=>'OFFLINE_REAL_SINGLE_PROBE_PROTOCOL_WITH_EXPLICIT_READER_DOUBLES','VM_executed'=>false,'SQL_connections'=>0,'kernel_timeout_guarantee'=>false,'native_adapter_armed'=>false])."\n";
