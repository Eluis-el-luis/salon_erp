<?php
declare(strict_types=1);
// OFFLINE single-probe protocol. No native runner, shell execution, SQL or auto-deployment.
namespace W15R7;
enum Probe:string {
    case MainPid='MAINPID';case ProcExists='PROC_EXISTS';case Status='STATUS';case Cmdline='CMDLINE';
    case Executable='EXECUTABLE';case NamespaceId='NAMESPACE';case BaseNamespace='BASE_NAMESPACE';case BinaryHash='BINARY_HASH';case ConfigHash='CONFIG_HASH';
}
enum Outcome:string {case Read='READ';case Missing='PROCESS_OR_FILE_DISAPPEARED';case Permission='PERMISSION_DENIED';case Incomplete='INCOMPLETE';case Invalid='INVALID';case Failed='READ_FAILED';}
final class ReadFault extends \RuntimeException {
    public function __construct(public readonly Outcome $outcome,string $message){parent::__construct($message);}
}
function spec(Probe $probe,?int $pid=null):array {
    $process=in_array($probe,[Probe::ProcExists,Probe::Status,Probe::Cmdline,Probe::Executable,Probe::NamespaceId],true);
    if($process&&($pid===null||$pid<2||$pid>999999999))throw new \InvalidArgumentException('Fresh MainPID required; no historical default');
    $base=['probe'=>$probe->value,'pid'=>$process?$pid:null,'before_checkpoint'=>true,'after_checkpoint_if_returned'=>true,
        'hard_kernel_timeout_guaranteed'=>false,'result_is_not_SQL_authority'=>true,'execution'=>'OFFLINE_CONTRACT_ONLY_NATIVE_ADAPTER_NOT_ARMED'];
    return $base+match($probe){
        Probe::MainPid=>['operation'=>'READ_SYSTEMD_PROPERTY','argv'=>['/usr/bin/systemctl','show','w15-mysql.service','-p','MainPID','--value'],'max_result_bytes'=>32,'group'=>'LIGHT_IDENTITY'],
        Probe::ProcExists=>['operation'=>'LSTAT_NO_FOLLOW','path'=>'/proc/'.$pid,'max_result_bytes'=>1024,'group'=>'LIGHT_METADATA'],
        Probe::Status=>['operation'=>'BOUNDED_READ','path'=>'/proc/'.$pid.'/status','max_result_bytes'=>8192,'group'=>'LIGHT_METADATA'],
        Probe::Cmdline=>['operation'=>'BOUNDED_READ','path'=>'/proc/'.$pid.'/cmdline','max_result_bytes'=>2048,'group'=>'INDIVIDUAL_PROC_READ'],
        Probe::Executable=>['operation'=>'READLINK_ONLY','path'=>'/proc/'.$pid.'/exe','max_result_bytes'=>1024,'group'=>'INDIVIDUAL_PROC_READ'],
        Probe::NamespaceId=>['operation'=>'READLINK_ONLY','path'=>'/proc/'.$pid.'/ns/net','max_result_bytes'=>128,'group'=>'INDIVIDUAL_PROC_READ'],
        Probe::BaseNamespace=>['operation'=>'READLINK_ONLY','path'=>'/proc/1/ns/net','max_result_bytes'=>128,'group'=>'SEPARATE_ENVIRONMENT_REFERENCE'],
        Probe::BinaryHash=>['operation'=>'SHA256_COMPLETE_FILE','path'=>'/usr/sbin/mysqld','max_result_bytes'=>64,'input_bytes'=>'ENTIRE_FIXED_FILE','group'=>'DEFERRED_HASH_NOT_LIVENESS'],
        Probe::ConfigHash=>['operation'=>'SHA256_COMPLETE_FILE','path'=>'/etc/w15/mysql.cnf','max_result_bytes'=>64,'input_bytes'=>'ENTIRE_FIXED_FILE','group'=>'DEFERRED_HASH_NOT_LIVENESS'],
    };
}
function validateData(Probe $probe,string $data):bool {
    return match($probe){
        Probe::MainPid=>(bool)preg_match('/^[1-9][0-9]{0,8}\n?$/D',$data)&&(int)trim($data)>1,
        Probe::ProcExists=>in_array($data,['DIRECTORY','ABSENT'],true),
        Probe::Status=>$data!==''&&str_contains($data,'State:')&&str_contains($data,'Pid:'),
        Probe::Cmdline=>$data!==''&&str_contains($data,"\0"),
        Probe::Executable=>$data==='/usr/sbin/mysqld',
        Probe::NamespaceId,Probe::BaseNamespace=>(bool)preg_match('/^net:\[[0-9]+\]$/D',$data),
        Probe::BinaryHash,Probe::ConfigHash=>(bool)preg_match('/^[a-f0-9]{64}$/D',$data),
    };
}
function observeOne(string $run,string $operation,Probe $probe,?int $pid,callable $reader,callable $emit):array {
    if(!preg_match('/^P2R7-[A-F0-9]{32}$/D',$run)||!preg_match('/^[A-Z0-9_]{1,40}$/D',$operation))throw new \InvalidArgumentException('Invalid probe identity');
    $plan=spec($probe,$pid);$identity=['run_id'=>$run,'operation_id'=>$operation,'probe'=>$probe->value,'subject_pid'=>$plan['pid']];
    $emit($identity+['checkpoint'=>'BEFORE','plan'=>$plan]);
    try{
        // A real blocked reader never returns: BEFORE remains the last fact. No implicit cancellation.
        $r=$reader($plan);
        if(!is_array($r)||!array_key_exists('data',$r)||!is_string($r['data']))throw new ReadFault(Outcome::Failed,'Structured reader result required');
        $data=$r['data'];$status=(!empty($r['truncated'])||strlen($data)>$plan['max_result_bytes'])?Outcome::Incomplete:(validateData($probe,$data)?Outcome::Read:Outcome::Invalid);
        if($probe===Probe::ProcExists&&$status===Outcome::Read&&$data==='ABSENT')$status=Outcome::Missing;
        $result=$identity+['checkpoint'=>'AFTER','outcome'=>$status->value,'data_base64'=>base64_encode(substr($data,0,$plan['max_result_bytes'])),'pid_or_namespace_not_verified_by_this_alone'=>true];
    }catch(ReadFault $e){$result=$identity+['checkpoint'=>'AFTER','outcome'=>$e->outcome->value,'error'=>$e->getMessage()];}
    // Unexpected/transport failures are not turned into a successful AFTER or a claim of termination.
    $emit($result);return$result;
}
function reconcile(array $events):array {
    $before=array_values(array_filter($events,fn($x)=>($x['checkpoint']??'')==='BEFORE'));
    if(count($before)!==1)return ['state'=>'INVALID_OR_AMBIGUOUS_EVIDENCE','worker_terminated'=>false,'retry_allowed'=>false];
    $b=$before[0];$after=array_values(array_filter($events,fn($x)=>($x['checkpoint']??'')==='AFTER'&&($x['run_id']??null)===$b['run_id']&&($x['operation_id']??null)===$b['operation_id']&&($x['probe']??null)===$b['probe']&&($x['subject_pid']??null)===$b['subject_pid']));
    return ['state'=>count($after)===1?'RETURN_OBSERVED':(count($after)>1?'DUPLICATE_AFTER':'NO_AFTER_UNCERTAIN'),'worker_terminated'=>false,'retry_allowed'=>false];
}
