<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;
use Illuminate\Database\Connection;
use App\Models\SesionCaja;

/** No registration, no internal business commit. Store and Environment are mandatory. */
final class Journal
{
    private ?Context $context=null;
    private ?ArmedFund $published=null;
    private bool $poisoned=false;
    private readonly object $contextKey;
    public function __construct(public readonly Connection $connection,private readonly Store $store,private readonly Environment $environment,public readonly TargetProfile $profile)
    {Protocol::require($store->connection()===$connection,'Journal store must use the business Connection/PDO');$this->contextKey=new \stdClass;}
    private function guard(bool $transaction):void
    {
        Protocol::require(!method_exists($this->connection,'isUncertain')||!$this->connection->isUncertain(),'Uncertain transport requires fresh adjudication, never reconnect');
        $this->profile->assertOperational();$this->environment->assertFor($this->connection,$this->profile,$transaction);
        Protocol::require($this->connection->getRawPdo() instanceof \PDO&&($this->connection->getRawReadPdo()===null||$this->connection->getRawReadPdo()===$this->connection->getRawPdo()),'Effective PDO identity required');
    }
    private function control(\Closure $work):mixed
    {
        $this->guard(false);Protocol::require($this->context===null&&$this->connection->transactionLevel()===0,'Control must precede business locks');
        Protocol::require(method_exists($this->connection,'controlTransaction'),'Durable lab connection required');
        return$this->connection->controlTransaction($work);
    }
    public function assertControl(bool $transaction):void{Protocol::require($this->context===null,'Control plane cannot bypass business context');$this->guard($transaction);}
    private function runExpected(array $r):array
    {
        $expected=array_intersect_key($r,array_flip(['run_uuid','instance_uuid','owner_id','state','generation','pending_operation_id','cash_session_id','target_hash','contract_hash','protocol_version']));
        Protocol::require($r['instance_uuid']===$this->profile->manifest['uuid']&&$r['target_hash']===$this->profile->hash&&$r['contract_hash']===$this->profile->manifest['contract_sha256']&&(int)$r['protocol_version']===Protocol::VERSION,'Run target/contract');
        $this->environment->assertOwner((int)$r['owner_id']);return$expected;
    }
    private function changeRun(array $r,array $next):void{Protocol::require($this->store->casRun((int)$r['id'],$this->runExpected($r),$next)===1,'Run CAS must affect exactly one row');}
    private function operationValues(array $r,string $kind,int $generation,array $intent,string $state):array
    {
        return['operation_uuid'=>$this->store->serverUuid(),'run_id'=>(int)$r['id'],'owner_id'=>(int)$r['owner_id'],'cash_session_id'=>$r['cash_session_id'],
            'kind'=>$kind,'claim_generation'=>$generation,'intent_hash'=>Protocol::hash($intent),'target_hash'=>$r['target_hash'],'contract_hash'=>$r['contract_hash'],
            'state'=>$state,'result'=>null,'postconditions'=>null];
    }
    public function prepare(int $owner):array
    {
        return$this->control(function()use($owner){
            $this->environment->assertOwner($owner);
            $r=$this->store->insertRun(['run_uuid'=>$this->store->serverUuid(),'owner_id'=>$owner,'target_hash'=>$this->profile->hash,
                'instance_uuid'=>$this->profile->manifest['uuid'],'contract_hash'=>$this->profile->manifest['contract_sha256'],'protocol_version'=>Protocol::VERSION,
                'state'=>'PREPARED','generation'=>0,'cash_session_id'=>null,'pending_operation_id'=>null,'close_result'=>null]);
            $o=$this->operationValues($r,'PREPARE',0,[],'COMMITTED');$o['result']=['run_id'=>$r['id']];$o['postconditions']=['state'=>'PREPARED'];$this->store->insertOperation($o);return$r;
        });
    }
    public function claim(int $run,int $generation,string $kind,array $intent):Claim
    {
        return$this->control(function()use($run,$generation,$kind,$intent){
            $required=match($kind){'OPEN'=>'PREPARED','SALE','REFUND','POSITION'=>'ARMED','CLOSE'=>'DRAINING',default=>throw new \DomainException('Unrecognized business kind')};
            $r=$this->store->run($run,true);$this->runExpected($r);
            Protocol::require($r['state']===$required&&(int)$r['generation']===$generation&&$r['pending_operation_id']===null,'Claim state/generation/pending');
            $next=Protocol::next($generation);$o=$this->store->insertOperation($this->operationValues($r,$kind,$next,$intent,'CLAIMED'));
            $this->changeRun($r,['generation'=>$next,'pending_operation_id'=>$o['id']]);
            $this->published=null;
            return new Claim($run,(int)$o['id'],$o['operation_uuid'],$kind,$next,(int)$r['owner_id'],$o['intent_hash']);
        });
    }
    private function validateClaim(Claim $c,bool $lock):array
    {
        $r=$this->store->run($c->runId,$lock);$o=$this->store->operation($c->operationId,$lock);$this->runExpected($r);
        Protocol::require((int)$r['generation']===$c->generation&&(int)$r['pending_operation_id']===$c->operationId&&$o['state']==='CLAIMED'
            &&(int)$o['run_id']===$c->runId&&$o['operation_uuid']===$c->operationUuid&&$o['kind']===$c->kind
            &&(int)$o['owner_id']===$c->ownerId&&(int)$r['owner_id']===$c->ownerId&&$o['intent_hash']===$c->intentHash
            &&$o['target_hash']===$this->profile->hash&&$o['contract_hash']===$r['contract_hash']&&(int)$o['claim_generation']===$c->generation,'Claim not durable/current');
        $required=match($c->kind){'OPEN'=>'PREPARED','CLOSE'=>'DRAINING','SALE','REFUND','POSITION'=>'ARMED',default=>throw new \DomainException('Claim kind')};
        Protocol::require($r['state']===$required,'Run lifecycle does not permit operation');return[$r,$o];
    }
    public function execute(Claim $claim,\Closure $action):mixed
    {
        $this->guard(false);Protocol::require(!$this->poisoned&&$this->context===null&&$this->connection->transactionLevel()===0,'Context absent/invalid or late acquisition');
        [$r]=$this->validateClaim($claim,false);
        $scope=$claim->kind==='OPEN'?new BootstrapOpen($claim->runId,$r['run_uuid'],$claim->ownerId):new ArmedFund($claim->runId,$r['run_uuid'],$claim->ownerId,(int)$r['cash_session_id'],$claim->generation);
        $ctx=new Context($claim,$scope,$this->connection,$this->connection->getRawPdo(),bin2hex(random_bytes(24)),$this->contextKey);$this->context=$ctx;
        try{
            $answer=$action();Protocol::require($ctx->finalized()&&!$ctx->invalid()&&$this->connection->transactionLevel()===0,'No confirmed exterior commit');return$answer;
        }catch(\Throwable$e){
            if(method_exists($this->connection,'abortOwnTransaction'))$this->connection->abortOwnTransaction();
            elseif($this->connection->transactionLevel()>0&&$this->connection->getRawPdo()===$ctx->pdo&&$ctx->pdo->inTransaction())$this->connection->rollBack(0);
            $this->poisoned=true;$this->published=null;throw$e;
        }finally{
            $this->context=null;
            try{$this->environment->release($this->connection);}catch(\Throwable$e){$this->poisoned=true;$this->published=null;throw$e;}
        }
    }
    public function context():Context
    {
        Protocol::require($this->context!==null&&!$this->context->invalid(),'No valid durable context');
        Protocol::require($this->context->connection===$this->connection&&$this->connection->getRawPdo()===$this->context->pdo,'Context transport changed');return$this->context;
    }
    public function assertContextProof():void{$this->guard($this->connection->transactionLevel()>0);$this->context();}
    public function controlQuery(Connection $connection,ClosedContract $contract,string $sql,array $bindings):bool
    {
        if($connection!==$this->connection||!method_exists($connection,'inControlTransaction')||!$connection->inControlTransaction())return false;
        $this->assertControl($connection->transactionLevel()>0);$contract->query(null,$sql,$bindings,true);return true;
    }
    public function onBegin():void{$this->guard(true);$this->validateClaim($this->context()->claim,true);}
    public function bindSession(SesionCaja $session):void
    {
        $ctx=$this->context();$this->guard(true);
        Protocol::require($ctx->scope instanceof BootstrapOpen&&$ctx->createdSession()===null&&$session->wasRecentlyCreated
            &&$session->getConnection()===$this->connection&&(int)$session->id>0&&(int)$session->user_id===$ctx->claim->ownerId
            &&(int)$session->getRawOriginal('cash_refund_version')===1,'Only a newly inserted owned session can bind');
        $e=$session->fund_evidence;
        Protocol::require(is_array($e)&&($e['version']??null)===1&&($e['mode']??null)==='synthetic'&&($e['confirmed']??null)===true&&strlen(trim($e['reference']??''))>=5,'Fund opening evidence incomplete');
        $ctx->setSession((int)$session->id,$this->contextKey);
    }
    public function result(array $result):void{Protocol::require($this->context()->result()===null,'Result already supplied');$this->context()->setResult($result,$this->contextKey);}
    public function beforeCommit():void
    {
        $ctx=$this->context();$this->guard(true);Protocol::require($this->connection->transactionLevel()===1&&!$ctx->finalized()&&$ctx->result()!==null,'Exterior transaction/result required');
        [$r,$o]=$this->validateClaim($ctx->claim,true);$result=$ctx->result();$changes=['generation'=>Protocol::next((int)$r['generation']),'pending_operation_id'=>null];
        if($ctx->scope instanceof BootstrapOpen){Protocol::require($ctx->createdSession()!==null&&($result['session_id']??null)===$ctx->createdSession(),'Missing real opening session');$changes+=['state'=>'ARMED','cash_session_id'=>$ctx->createdSession()];}
        if($ctx->claim->kind==='CLOSE'){
            Protocol::require(is_int($result['closing_cents']??null)&&$result['closing_cents']>=0&&$result['closing_cents']===($result['physical_cents']??null)&&($result['prepared_receipts']??null)===0,'Close difference/prepared receipt');
            $changes+=['state'=>'CLOSED','close_result'=>$result];
        }
        if($ctx->claim->kind==='SALE')Protocol::require(is_int($result['sale_id']??null)&&$result['sale_id']>0,'Missing sale result');
        if($ctx->claim->kind==='REFUND')Protocol::require(is_int($result['receipt_id']??null)&&$result['receipt_id']>0&&is_int($result['sale_id']??null)&&$result['sale_id']>0,'Missing refund result');
        if($ctx->claim->kind==='POSITION')Protocol::require(is_int($result['cents']??null)&&$result['cents']>=0,'Missing position result');
        $this->environment->assertPostconditions($ctx,$result); // Must read actual rows, NOT trust result flags.
        $this->changeRun($r,$changes);
        Protocol::require($this->store->casOperation((int)$o['id'],array_intersect_key($o,array_flip(['state','run_id','owner_id','operation_uuid','claim_generation','intent_hash','target_hash','contract_hash'])),
            ['state'=>'COMMITTED','cash_session_id'=>$changes['cash_session_id']??$r['cash_session_id'],'sale_id'=>$result['sale_id']??null,'refund_id'=>$result['receipt_id']??null,'result'=>$result,'postconditions'=>['version'=>Protocol::VERSION,'verified'=>true]])===1,'Operation CAS must affect exactly one row');
    }
    public function afterCommit():void
    {
        $ctx=$this->context();$this->guard(false);$r=$this->store->run($ctx->claim->runId);$o=$this->store->operation($ctx->claim->operationId);
        Protocol::require($o['state']==='COMMITTED'&&$o['result']===$ctx->result()&&$r['pending_operation_id']===null,'Commit not durably verified');
        $ctx->confirm($this->contextKey);$this->published=null;if($r['state']==='ARMED')$this->published=new ArmedFund((int)$r['id'],$r['run_uuid'],(int)$r['owner_id'],(int)$r['cash_session_id'],(int)$r['generation']);
    }
    public function rollback():void{if($this->context){$this->context->invalidate($this->contextKey);$this->published=null;}}
    public function uncertain():void{$this->poisoned=true;$this->published=null;if($this->context)$this->context->invalidate($this->contextKey);}
    public function published():?ArmedFund{return$this->published;}
    public function drain(int $id,int $generation):void
    {
        $this->control(function()use($id,$generation){$r=$this->store->run($id,true);Protocol::require($r['state']==='ARMED'&&(int)$r['generation']===$generation&&$r['pending_operation_id']===null,'Cannot drain');
            $g=Protocol::next($generation);$o=$this->operationValues($r,'DRAIN',$g,[],'COMMITTED');$o['result']=['state'=>'DRAINING'];$o['postconditions']=['pending'=>null];$this->store->insertOperation($o);
            $this->changeRun($r,['state'=>'DRAINING','generation'=>$g]);$this->published=null;});
    }
    public function resolve(Claim $c,array $intent):array
    {
        $this->guard(false);$o=$this->store->operation($c->operationId);$r=$this->store->run($c->runId);$this->runExpected($r);
        Protocol::require($o['operation_uuid']===$c->operationUuid&&(int)$o['run_id']===$c->runId&&(int)$o['owner_id']===$c->ownerId
            &&$o['kind']===$c->kind&&(int)$o['claim_generation']===$c->generation&&$o['intent_hash']===$c->intentHash
            &&$o['target_hash']===$this->profile->hash&&$o['contract_hash']===$r['contract_hash']&&$o['intent_hash']===Protocol::hash($intent)
            &&$o['state']==='COMMITTED'&&is_array($o['result'])&&($o['postconditions']['verified']??false)===true,'Unresolved/conflicting/consumed operation');return$o['result'];
    }
    public function recover(Claim $c):void
    {
        $this->control(function()use($c){$r=$this->store->run($c->runId,true);$o=$this->store->operation($c->operationId,true);$this->runExpected($r);
            Protocol::require((int)$r['pending_operation_id']===$c->operationId&&(int)$o['run_id']===$c->runId&&$o['operation_uuid']===$c->operationUuid
                &&(int)$o['owner_id']===$c->ownerId&&$o['kind']===$c->kind&&(int)$o['claim_generation']===$c->generation&&$o['intent_hash']===$c->intentHash
                &&(int)$r['generation']>=$c->generation&&in_array($o['state'],['CLAIMED','UNCERTAIN'],true),'Recovery identity/pending');
            $this->environment->assertWriterTerminated($o);$proved=$this->environment->rollbackProven($o);$g=Protocol::next((int)$r['generation']);
            Protocol::require($this->store->casOperation((int)$o['id'],['state'=>$o['state'],'run_id'=>$r['id'],'operation_uuid'=>$o['operation_uuid']],['state'=>$proved?'ROLLED_BACK':'UNCERTAIN'])===1,'Recovery operation CAS');
            $this->changeRun($r,['state'=>$proved?($r['cash_session_id']===null?'FAILED':'DRAINING'):'RECOVERY_REQUIRED','generation'=>$g,'pending_operation_id'=>$proved?null:$o['id']]);
            $event=$this->operationValues($r,'RECOVERY',$g,[],'COMMITTED');$event['result']=['rollback_proven'=>$proved];$event['postconditions']=['writer_terminated'=>true];$this->store->insertOperation($event);
            $this->poisoned=true;$this->published=null;});
    }
}
