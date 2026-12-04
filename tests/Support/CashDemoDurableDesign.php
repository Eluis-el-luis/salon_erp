<?php
declare(strict_types=1);
namespace Tests\Support\CashDemoIII;

/** Reference model of a PROPOSAL. Not an application service, SQL store or authority.
 * Arrays/transactions and IDs below are explicit doubles; no financial operation.
 */
final class DurableDesignStore
{
    public array $runs=[],$operations=[],$sessions=[];
    private int $runSequence=0,$operationSequence=0,$sessionSequence=0;
    public function __construct(private readonly object $transport,public readonly string $contractHash){}
    private function reject(bool $condition,string $reason):void{if(!$condition)throw new \DomainException($reason);}
    private function transaction(\Closure $work):mixed
    {
        $before=[$this->runs,$this->operations,$this->sessions];
        try{return$work();}catch(\Throwable$e){[$this->runs,$this->operations,$this->sessions]=$before;throw$e;}
    }
    public function prepare(int $owner,string $hash):int
    {
        $this->reject($owner>0&&hash_equals($this->contractHash,$hash),'owner/contract');
        foreach($this->runs as$r)$this->reject(in_array($r['state'],['CLOSED','FAILED'],true),'active run exists');
        $id=++$this->runSequence;
        $this->runs[$id]=['id'=>$id,'uuid'=>'fake-server-run-'.$id,'owner'=>$owner,'session'=>null,'state'=>'PREPARED','generation'=>0,'pending'=>null];
        return$id;
    }
    private function guard(int $id,int $generation,object $transport,bool $held,bool $excluded):void
    {
        $this->reject($transport===$this->transport&&$held&&$excluded,'transport/coordinator/perimeter');
        $this->reject(isset($this->runs[$id])&&$this->runs[$id]['generation']===$generation,'stale generation');
    }
    public function claim(int $id,int $generation,string $kind,int $owner,string $hash,object $transport,bool $held=true,bool $excluded=true,array $intent=[]):int
    {
        $this->guard($id,$generation,$transport,$held,$excluded);$r=&$this->runs[$id];
        $required=match($kind){'OPEN'=>'PREPARED','SALE','REFUND','POSITION'=>'ARMED','CLOSE'=>'DRAINING',default=>throw new \DomainException('unknown operation')};
        $this->reject($r['state']===$required&&$r['pending']===null&&$r['owner']===$owner&&hash_equals($hash,$this->contractHash),'state/owner/contract/pending');
        $idOp=++$this->operationSequence;$r['pending']=$idOp;$r['generation']++;
        $this->operations[$idOp]=['uuid'=>'fake-server-operation-'.$idOp,'run'=>$id,'kind'=>$kind,'generation'=>$r['generation'],
            'hash'=>$hash,'intent_hash'=>hash('sha256',json_encode($intent,JSON_THROW_ON_ERROR)),'state'=>'CLAIMED','result'=>null];return$idOp;
    }
    private function pending(int $run,int $op,object $transport,bool $held,bool $excluded):void
    {
        $this->reject(isset($this->operations[$op]),'missing operation');$o=$this->operations[$op];
        $this->guard($run,$o['generation'],$transport,$held,$excluded);
        $this->reject($o['run']===$run&&$o['state']==='CLAIMED'&&$this->runs[$run]['pending']===$op,'operation not current');
    }
    public function finish(int $run,int $op,object $transport,bool $held=true,bool $excluded=true,?string $sentinel=null,int $physical=0,int $theoretical=0,bool $preparedReceipt=false):array
    {
        $this->pending($run,$op,$transport,$held,$excluded);
        return$this->transaction(function()use($run,$op,$sentinel,$physical,$theoretical,$preparedReceipt):array{
            $r=&$this->runs[$run];$o=&$this->operations[$op];$result=['operation'=>$op];
            if($o['kind']==='OPEN'){
                // Fake store allocates the session identity, never the caller.
                $session=++$this->sessionSequence;$this->sessions[$session]=['owner'=>$r['owner'],'state'=>'abierta'];
                if($sentinel==='after_session')throw new \RuntimeException('sentinel');
                $r['session']=$session;$r['state']='ARMED';$result['session']=$session;
            }elseif($o['kind']==='CLOSE'){
                $this->reject(!$preparedReceipt&&$physical===$theoretical,'close not exact/prepared receipt');
                $this->sessions[$r['session']]['state']='cerrada';$r['state']='CLOSED';$result['closing_cents']=$physical;
            }else{
                $this->reject($r['state']==='ARMED'&&$r['session']!==null,'no armed session');
                $result['session']=$r['session'];
            }
            $o['state']='COMMITTED';$o['result']=$result;$r['pending']=null;$r['generation']++;
            if($sentinel==='before_commit')throw new \RuntimeException('sentinel');
            return$result;
        });
    }
    public function drain(int $run,int $generation,object $transport):void
    {
        $this->guard($run,$generation,$transport,true,true);$r=&$this->runs[$run];
        $this->reject($r['state']==='ARMED'&&$r['pending']===null,'cannot drain pending operation');
        $r['state']='DRAINING';$r['generation']++;
    }
    public function recover(int $run,int $generation,object $transport,bool $provenRollback):void
    {
        $this->guard($run,$generation,$transport,true,true);$r=&$this->runs[$run];
        $this->reject($r['pending']!==null,'nothing to recover');$o=&$this->operations[$r['pending']];
        if(!$provenRollback){$r['state']='RECOVERY_REQUIRED';$o['state']='UNCERTAIN';}
        else{$o['state']='ROLLED_BACK';$r['pending']=null;$r['state']=$r['session']===null?'FAILED':'DRAINING';}
        $r['generation']++;
    }
    public function resolve(int $operation,string $hash,array $intent=[]):array
    {
        $this->reject(isset($this->operations[$operation]),'unknown identity');$o=$this->operations[$operation];
        $this->reject(hash_equals($o['hash'],$hash)&&hash_equals($o['intent_hash'],hash('sha256',json_encode($intent,JSON_THROW_ON_ERROR)))&&$o['state']==='COMMITTED','conflict/unresolved/consumed identity');
        return$o['result'];
    }
}
