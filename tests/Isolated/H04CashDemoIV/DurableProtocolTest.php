<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoIV;
require_once dirname(__DIR__,2).'/Support/CashDemoDurableMemory.php';
require_once dirname(__DIR__,2).'/LabWindows/DurableDemoConnection.php';
use App\Services\CashDemoDurable\{Journal,TargetProfile,Protocol,BootstrapOpen,ArmedFund,Claim};
use Illuminate\Database\ConnectionResolver;
use App\Models\SesionCaja;
use PHPUnit\Framework\{TestCase,Attributes\DataProvider};
use Tests\Support\CashDemoIV\{Database,MemoryPdo,MemoryStore,MemoryEnvironment};

final class DurableProtocolTest extends TestCase
{
    private array $temporary=[];
    protected function tearDown():void{foreach($this->temporary as$p)unlink($p);}
    private function profile(array $change=[]):TargetProfile
    {
        // Explicit NON-SQL sealed fixture. No operational authority or real UUID forged.
        $m=array_replace(['protocol'=>2,'state'=>'SEALED','mysql'=>'8.4.3','engine'=>'InnoDB','host'=>'127.0.0.1','port'=>3317,
            'schema'=>'salon_demo_f1c','uuid'=>'00000000-0000-4000-8000-000000000099','datadir'=>'X:/offline-double/data/','executable'=>'X:/offline-double/mysqld.exe','runtime_account'=>'offline_double@127.0.0.1',
            'roles'=>[],'runtime_grants'=>['OFFLINE TEST DOUBLE ONLY'],'process_identity'=>['principal'=>'offline-double','launcher_hash'=>str_repeat('a',64),'policy_version'=>1]],
            array_fill_keys(['binary_sha256','config_sha256','contract_sha256','code_sha256','process_policy_sha256','grants_sha256'],str_repeat('a',64)),$change);
        if(!array_key_exists('grants_sha256',$change))$m['grants_sha256']=Protocol::hash($m['runtime_grants']);
        $p=tempnam(sys_get_temp_dir(),'f1c-test-');$this->temporary[]=$p;file_put_contents($p,json_encode($m));return TargetProfile::approvedFile($p,hash_file('sha256',$p));
    }
    private function fixture(?TargetProfile $profile=null,?\App\Services\CashDemoDurable\ClosedContract $contract=null):array
    {
        $db=new Database;$pdo=new MemoryPdo($db);$c=new \DurableDemoConnection($pdo,'offline-double','',['name'=>'offline','version'=>'8.4.3']);
        $store=new MemoryStore($db,$pdo,$c);$env=new MemoryEnvironment($c,$pdo,$db);$j=new Journal($c,$store,$env,$profile??$this->profile());$c->installJournal($j,$contract);
        return[$j,$c,$store,$env,$db,$pdo];
    }
    private function session($c,Database$db):SesionCaja
    {
        $id=++$db->sequence;$db->rows['sessions'][$id]=['owner'=>7,'state'=>'abierta'];
        $s=new class extends SesionCaja {public $bound;public function getConnection(){return$this->bound;}};$s->bound=$c;
        $s->setRawAttributes(['id'=>$id,'user_id'=>7,'cash_refund_version'=>1,'fund_evidence'=>json_encode(['version'=>1,'mode'=>'synthetic','confirmed'=>true,'reference'=>'synthetic-accepted'])],true);$s->wasRecentlyCreated=true;return$s;
    }
    private function open(array $f):array
    {
        [$j,$c,,$env,$db]=$f;$env->held=true;$run=$j->prepare(7);$claim=$j->claim($run['id'],0,'OPEN',[]);
        $j->execute($claim,function()use($j,$c,$db){$c->beginTransaction();$s=$this->session($c,$db);$j->bindSession($s);$j->result(['session_id'=>(int)$s->id]);$c->commit();});return[$run,$claim];
    }
    public function test_server_identity_and_bootstrap_publish_only_after_physical_commit():void
    {
        $f=$this->fixture();[$j,$c,,$env,$db,$pdo]=$f;$r=$j->prepare(7);self::assertNull($r['cash_session_id']);$claim=$j->claim($r['id'],0,'OPEN',[]);
        $j->execute($claim,function()use($j,$c,$db,$claim){self::assertInstanceOf(BootstrapOpen::class,$j->context()->scope);self::assertNull($j->context()->scope->sessionId);
            $c->beginTransaction();$s=$this->session($c,$db);$j->bindSession($s);$j->result(['session_id'=>(int)$s->id]);self::assertNull($j->published());
            self::assertSame('CLAIMED',$db->committed['operations'][$claim->operationId]['state']);$c->commit();});
        self::assertInstanceOf(ArmedFund::class,$j->published());self::assertSame('COMMITTED',$db->committed['operations'][$claim->operationId]['state']);self::assertFalse($pdo->inTransaction());self::assertSame(0,$c->transactionLevel());self::assertFalse($env->held);
        $tail=array_slice($db->trace,-4);self::assertSame(['POSTCONDITIONS','CAS_runs','CAS_operations','PHYSICAL_COMMIT'],$tail);
    }
    public static function deniedProfiles():array{return[['state','PENDING_PROVISIONING'],['uuid','9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b'],['schema','salon_lab_core'],['host','192.0.2.4'],['datadir','E:/salon-lab-w01/data/'],['engine','MyISAM'],['runtime_account','lab_w01_runtime@127.0.0.1'],['roles',['unexpected']],['runtime_grants',[]],['process_identity',null]];}
    #[DataProvider('deniedProfiles')]
    public function test_pending_or_wrong_target_cannot_prepare(string$key,mixed$value):void
    {
        [$j,,,,$db]=$this->fixture($this->profile([$key=>$value]));try{$j->prepare(7);self::fail('accepted');}catch(\DomainException){self::assertSame([],$db->rows['runs']);}
    }
    public static function failures():array{return[['before commit'],['postconditions'],['run CAS'],['operation CAS'],['missing result'],['missing session'],['nested rollback']];}
    #[DataProvider('failures')]
    public function test_failure_rolls_back_journal_and_joint_business(string$point):void
    {
        [$j,$c,$store,$env,$db,$pdo]=$this->fixture();$r=$j->prepare(7);$claim=$j->claim($r['id'],0,'OPEN',[]);$before=$db->committed;
        if($point==='postconditions')$env->postconditions=false;
        try{$j->execute($claim,function()use($j,$c,$store,$db,$point){$c->beginTransaction();$s=$this->session($c,$db);if($point!=='missing session')$j->bindSession($s);
            if($point!=='missing result')$j->result(['session_id'=>(int)$s->id]);
            if($point==='before commit')throw new \RuntimeException('sentinel');
            if($point==='run CAS')$store->failRunCas=true;if($point==='operation CAS')$store->failOperationCas=true;
            if($point==='nested rollback'){$c->beginTransaction();$c->rollBack();}$c->commit();});self::fail('accepted');}catch(\DomainException|\RuntimeException){self::assertSame($before,$db->committed);self::assertSame($before,$db->rows);self::assertNull($j->published());self::assertFalse($pdo->inTransaction());self::assertSame(0,$c->transactionLevel());}
    }
    public function test_callback_transaction_and_nested_commit_use_same_outer_hook():void
    {
        [$j,$c,,$env,$db]=$this->fixture();$r=$j->prepare(7);$claim=$j->claim($r['id'],0,'OPEN',[]);
        $j->execute($claim,function()use($j,$c,$db,$claim){$c->transaction(function()use($j,$c,$db,$claim){$c->beginTransaction();$s=$this->session($c,$db);$j->bindSession($s);$j->result(['session_id'=>(int)$s->id]);$c->commit();self::assertSame(1,$c->transactionLevel());self::assertSame('CLAIMED',$db->rows['operations'][$claim->operationId]['state']);self::assertNull($j->published());});});
        self::assertSame('COMMITTED',$db->committed['operations'][$claim->operationId]['state']);
    }
    public function test_commit_acknowledgement_loss_never_reexecutes_and_resolves_confirmed_result():void
    {
        [$j,$c,$store,$env,$db,$pdo]=$this->fixture();$r=$j->prepare(7);$claim=$j->claim($r['id'],0,'OPEN',['reference'=>'same']);
        try{$j->execute($claim,function()use($j,$c,$db,$pdo){$c->beginTransaction();$s=$this->session($c,$db);$j->bindSession($s);$j->result(['session_id'=>(int)$s->id]);$pdo->loseAck=true;$c->commit();});self::fail('accepted');}catch(\RuntimeException){self::assertNull($j->published());self::assertSame('COMMITTED',$store->operation($claim->operationId)['state']);}
        // Fresh transport + explicit new proof, never reconnect the uncertain writer.
        $freshPdo=new MemoryPdo($db);$freshC=new \DurableDemoConnection($freshPdo,'offline-double','',['name'=>'recovery']);
        $freshEnv=new MemoryEnvironment($freshC,$freshPdo,$db);$freshJ=new Journal($freshC,new MemoryStore($db,$freshPdo,$freshC),$freshEnv,$this->profile());$freshC->installJournal($freshJ);
        // Each fixture manifest has identical bytes, hence identical approved target hash.
        self::assertArrayHasKey('session_id',$freshJ->resolve($claim,['reference'=>'same']));$this->expectException(\DomainException::class);$freshJ->resolve($claim,['reference'=>'different']);
    }
    public function test_drain_and_exact_close_commit_together():void
    {
        $f=$this->fixture();[$j,$c,,$env,$db]=$f;[$r]=$this->open($f);$env->held=true;$j->drain($r['id'],2);$claim=$j->claim($r['id'],3,'CLOSE',[]);
        $j->execute($claim,function()use($j,$c){$c->beginTransaction();$j->result(['closing_cents'=>0,'physical_cents'=>0,'prepared_receipts'=>0]);$c->commit();});self::assertSame('CLOSED',$db->committed['runs'][$r['id']]['state']);
    }
    public static function recoveryCases():array{return[['known rollback'],['uncertain'],['writer alive']];}
    #[DataProvider('recoveryCases')]
    public function test_abandoned_claim_requires_proof_not_ttl(string$case):void
    {
        [$j,,$store,$env,$db]=$this->fixture();$r=$j->prepare(7);$claim=$j->claim($r['id'],0,'OPEN',[]);$env->rollback=$case!=='uncertain';$env->terminated=$case!=='writer alive';
        if($case==='writer alive'){$this->expectException(\DomainException::class);$j->recover($claim);return;}
        $j->recover($claim);self::assertSame($case==='uncertain'?'RECOVERY_REQUIRED':'FAILED',$store->run($r['id'])['state']);self::assertSame($case==='uncertain'?'UNCERTAIN':'ROLLED_BACK',$store->operation($claim->operationId)['state']);
    }
    public function test_release_failure_preserves_committed_operation_but_revokes_local_scope():void
    {
        [$j,$c,,$env,$db]=$this->fixture();$r=$j->prepare(7);$claim=$j->claim($r['id'],0,'OPEN',[]);$env->failRelease=true;
        try{$j->execute($claim,function()use($j,$c,$db){$c->beginTransaction();$s=$this->session($c,$db);$j->bindSession($s);$j->result(['session_id'=>(int)$s->id]);$c->commit();});self::fail('accepted');}catch(\RuntimeException){self::assertNull($j->published());self::assertSame('COMMITTED',$db->committed['operations'][$claim->operationId]['state']);}
    }
    public function test_canonical_intent_exact_types_and_no_sensitive_or_float_values():void
    {
        self::assertSame(Protocol::hash(['b'=>2,'a'=>'1']),Protocol::hash(['a'=>'1','b'=>2]));self::assertNotSame(Protocol::hash(['x'=>1]),Protocol::hash(['x'=>'1']));$this->expectException(\DomainException::class);Protocol::hash(['pin_supervisor'=>'1234']);
    }
    public function test_generation_claim_uniqueness_and_no_reconnection():void
    {
        [$j,$c]=$this->fixture();$r=$j->prepare(7);$j->claim($r['id'],0,'OPEN',[]);
        try{$j->claim($r['id'],0,'OPEN',[]);self::fail('stale accepted');}catch(\DomainException){self::assertSame(0,$c->transactionLevel());}
        $this->expectException(\DomainException::class);$c->reconnect();
    }
    public function test_real_sql_sink_is_closed_without_accredited_manifest():void
    {
        [$j,$c]=$this->fixture();$this->expectException(\DomainException::class);$c->table('cash_sessions')->insert(['user_id'=>7]);
    }
    public static function lostProof():array{return[['coordinator'],['external writer'],['other PDO'],['fake context key']];}
    #[DataProvider('lostProof')]
    public function test_invalidated_proof_after_writes_rolls_back_before_commit(string$case):void
    {
        [$j,$c,,$env,$db,$pdo]=$this->fixture();$r=$j->prepare(7);$claim=$j->claim($r['id'],0,'OPEN',[]);$before=$db->committed;
        try{$j->execute($claim,function()use($j,$c,$env,$db,$case){$c->beginTransaction();$s=$this->session($c,$db);$j->bindSession($s);$j->result(['session_id'=>(int)$s->id]);
            if($case==='coordinator')$env->held=false;if($case==='external writer')$env->excluded=false;
            if($case==='other PDO')$c->setPdo(new MemoryPdo(new Database));if($case==='fake context key')$j->context()->setSession(999,new \stdClass);
            $c->commit();});self::fail('accepted');}catch(\DomainException){self::assertSame($before,$db->committed);self::assertSame($before,$db->rows);self::assertFalse($pdo->inTransaction());}
    }
    public function test_control_commit_lost_ack_disables_connection_and_does_not_prepare_again():void
    {
        [$j,$c,,,$db,$pdo]=$this->fixture();$pdo->loseAck=true;
        try{$j->prepare(7);self::fail('accepted');}catch(\RuntimeException){self::assertTrue($c->isUncertain());self::assertCount(1,$db->committed['runs']);}
        $this->expectException(\DomainException::class);$j->prepare(7);
    }
    public function test_second_active_run_and_business_before_open_are_rejected():void
    {
        [$j,,,$env]=$this->fixture();$r=$j->prepare(7);
        try{$j->prepare(7);self::fail('second run');}catch(\DomainException){self::assertTrue(true);}
        $this->expectException(\DomainException::class);$j->claim($r['id'],0,'SALE',[]);
    }
    public static function badClosing():array{return[['difference'],['prepared receipt']];}
    #[DataProvider('badClosing')]
    public function test_close_cannot_confirm_a_difference_or_prepared_receipt(string$case):void
    {
        $f=$this->fixture();[$j,$c,,$env,$db]=$f;[$r]=$this->open($f);$env->held=true;$j->drain($r['id'],2);$claim=$j->claim($r['id'],3,'CLOSE',[]);$before=$db->committed;
        try{$j->execute($claim,function()use($j,$c,$case){$c->beginTransaction();$j->result(['closing_cents'=>0,'physical_cents'=>$case==='difference'?1:0,'prepared_receipts'=>$case==='prepared receipt'?1:0]);$c->commit();});self::fail('accepted');}catch(\DomainException){self::assertSame($before,$db->committed);}
    }
    public function test_real_boundary_bridge_uses_bootstrap_type_and_binds_only_created_session():void
    {
        [$j,$c,,$env,$db]=$this->fixture();$p=tempnam(sys_get_temp_dir(),'bridge-');$this->temporary[]=$p;file_put_contents($p,json_encode(['protocol'=>2,'entries'=>[]]));
        $contract=\App\Services\CashDemoDurable\ClosedContract::approvedFile($p,hash_file('sha256',$p));$boundary=new \App\Services\CashDemoBoundary(new \App\Services\CashDemoDurable\Bridge($j,$contract));
        self::assertTrue($boundary->active());try{$boundary->requireContext($c);self::fail('missing context');}catch(\DomainException){self::assertTrue(true);}
        $r=$j->prepare(7);$cl=$j->claim($r['id'],0,'OPEN',[]);
        $j->execute($cl,function()use($j,$c,$db,$boundary){$c->beginTransaction();$ctx=$boundary->requireContext($c,\App\Support\CashDemoOperation::Open);self::assertSame(7,$ctx->actorId);self::assertNull($ctx->scope->sessionId);
            $s=$this->session($c,$db);$boundary->recordOpenedSession($s);self::assertSame($ctx,$boundary->requireContext($c,\App\Support\CashDemoOperation::Open,(int)$s->id));
            try{$boundary->requireContext($c,\App\Support\CashDemoOperation::Refund);self::fail('wrong op');}catch(\DomainException){self::assertTrue(true);}
            $j->result(['session_id'=>(int)$s->id]);$c->commit();});self::assertTrue($boundary->active());
    }
    public function test_confirmed_sale_and_refund_keep_separate_durable_results():void
    {
        $f=$this->fixture();[$j,$c,$store,$env,$db]=$f;[$r]=$this->open($f);
        foreach(['SALE'=>['sale_id'=>1001],'REFUND'=>['sale_id'=>1001,'receipt_id'=>2001]]as$kind=>$result){
            $env->held=true;$current=$store->run($r['id']);$cl=$j->claim($r['id'],$current['generation'],$kind,['reference'=>$kind]);
            $j->execute($cl,function()use($j,$c,$db,$result){$c->beginTransaction();$db->rows['business'][]=$result;$j->result($result);$c->commit();});
            $env->held=true;self::assertSame($result,$j->resolve($cl,['reference'=>$kind]));self::assertSame(1001,$store->operation($cl->operationId)['sale_id']);
        }
        self::assertCount(2,$db->committed['business']);self::assertSame(2001,$store->operation($cl->operationId)['refund_id']);
    }
    public function test_arbitrary_owner_or_operation_and_explicit_retry_are_rejected():void
    {
        [$j,$c]=$this->fixture();try{$j->prepare(8);self::fail('owner');}catch(\DomainException){self::assertTrue(true);}
        $r=$j->prepare(7);try{$j->claim($r['id'],0,'CLAIM',[]);self::fail('kind');}catch(\DomainException){self::assertTrue(true);}
        $this->expectException(\DomainException::class);$c->transaction(fn()=>null,2);
    }
    public function test_store_on_another_connection_cannot_finalize_business_atomically():void
    {
        [$j,$c,$store,$env]=$this->fixture();$other=new \DurableDemoConnection(new MemoryPdo(new Database),'other','');
        $this->expectException(\DomainException::class);new Journal($other,$store,$env,$this->profile());
    }
    private function controlledRead($connection):void{$connection->select('SELECT UUID() AS issued');}
    public function test_control_plane_passes_both_real_hooks_only_with_exact_source_contract():void
    {
        $path=tempnam(sys_get_temp_dir(),'control-contract-');$this->temporary[]=$path;
        file_put_contents($path,json_encode(['protocol'=>2,'entries'=>[['type'=>'query','status'=>'SQL_ACCREDITED','operation'=>'CONTROL',
            'sql'=>'SELECT UUID() AS issued','normalized'=>'SELECT UUID() AS issued','bindings'=>[],
            'source'=>__FILE__,'source_hash'=>hash_file('sha256',__FILE__),'source_method'=>'controlledRead']]]));
        $contract=\App\Services\CashDemoDurable\ClosedContract::approvedFile($path,hash_file('sha256',$path));[$j,$c,,,,$pdo]=$this->fixture(contract:$contract);
        $boundary=new \App\Services\CashDemoBoundary(new \App\Services\CashDemoDurable\Bridge($j,$contract));$boundary->attach($c);
        $c->beforeExecuting(static function(){throw new \RuntimeException('capture-before-transport');});
        try{$c->controlTransaction(fn()=>$this->controlledRead($c));self::fail('transport reached');}
        catch(\RuntimeException$e){self::assertSame('capture-before-transport',$e->getMessage());}
        self::assertSame(0,$c->transactionLevel());self::assertFalse($pdo->inTransaction());
    }
}
