<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoIII;
require_once dirname(__DIR__,2).'/Support/CashDemoDurableDesign.php';
use Tests\Support\CashDemoIII\DurableDesignStore as Store;
use PHPUnit\Framework\{TestCase,Attributes\DataProvider};

/** Proposal semantics with explicit memory persistence; NOT SQL/business verification. */
final class DurableDesignTest extends TestCase
{
    private const HASH='0123456789abcdef0123456789abcdef0123456789abcdef0123456789abcdef';
    private function fixture(bool $opened=false):array
    {
        $pdo=new \stdClass;$store=new Store($pdo,self::HASH);$run=$store->prepare(7,self::HASH);
        if($opened){$op=$store->claim($run,0,'OPEN',7,self::HASH,$pdo);$store->finish($run,$op,$pdo);}
        return[$store,$pdo,$run];
    }
    public function test_prepare_precedes_real_session_and_open_links_atomically():void
    {
        [$s,$pdo,$run]=$this->fixture();self::assertNull($s->runs[$run]['session']);self::assertSame('PREPARED',$s->runs[$run]['state']);
        $op=$s->claim($run,0,'OPEN',7,self::HASH,$pdo);$result=$s->finish($run,$op,$pdo);
        self::assertSame('ARMED',$s->runs[$run]['state']);self::assertSame($result['session'],$s->runs[$run]['session']);self::assertSame(7,$s->sessions[$result['session']]['owner']);self::assertSame(2,$s->runs[$run]['generation']);self::assertSame([],\PDO::getAvailableDrivers());
    }
    public static function invalidClaims():array{return[['owner'],['hash'],['transport'],['coordinator'],['external writer'],['generation'],['unknown operation'],['SALE before OPEN'],['CLOSE before drain']];}
    #[DataProvider('invalidClaims')]
    public function test_claim_rejects_before_mutation(string$case):void
    {
        [$s,$pdo,$run]=$this->fixture();$before=serialize([$s->runs,$s->operations,$s->sessions]);$rejected=false;
        try{$s->claim($run,$case==='generation'?9:0,match($case){'unknown operation'=>'OTHER','SALE before OPEN'=>'SALE','CLOSE before drain'=>'CLOSE',default=>'OPEN'},$case==='owner'?8:7,$case==='hash'?'wrong':self::HASH,$case==='transport'?new \stdClass:$pdo,$case!=='coordinator',$case!=='external writer');}catch(\DomainException){$rejected=true;}
        self::assertTrue($rejected);self::assertSame($before,serialize([$s->runs,$s->operations,$s->sessions]));
    }
    public static function failures():array{return[['after_session'],['before_commit']];}
    #[DataProvider('failures')]
    public function test_open_rollback_does_not_publish_or_reuse_session_identity(string$point):void
    {
        [$s,$pdo,$run]=$this->fixture();$op=$s->claim($run,0,'OPEN',7,self::HASH,$pdo);$before=serialize([$s->runs,$s->operations,$s->sessions]);
        try{$s->finish($run,$op,$pdo,sentinel:$point);self::fail('sentinel not reached');}catch(\RuntimeException$e){self::assertSame('sentinel',$e->getMessage());}
        self::assertSame($before,serialize([$s->runs,$s->operations,$s->sessions]));$s->recover($run,1,$pdo,true);
        self::assertSame('FAILED',$s->runs[$run]['state']);self::assertSame('ROLLED_BACK',$s->operations[$op]['state']);
        $next=$s->prepare(7,self::HASH);$op2=$s->claim($next,0,'OPEN',7,self::HASH,$pdo);$result=$s->finish($next,$op2,$pdo);
        self::assertNotSame($s->runs[$run]['uuid'],$s->runs[$next]['uuid']);self::assertSame(2,$result['session']);
    }
    public function test_commit_uncertain_resolves_without_repeating_business():void
    {
        [$s,$pdo,$run]=$this->fixture();$op=$s->claim($run,0,'OPEN',7,self::HASH,$pdo);$result=$s->finish($run,$op,$pdo);
        // Transport result is discarded as if commit acknowledgement were lost.
        $snapshot=serialize([$s->runs,$s->operations,$s->sessions]);self::assertSame($result,$s->resolve($op,self::HASH));self::assertSame($snapshot,serialize([$s->runs,$s->operations,$s->sessions]));
        $this->expectException(\DomainException::class);$s->finish($run,$op,$pdo);
    }
    public function test_uncertain_operation_forces_recovery_not_auto_replay():void
    {
        [$s,$pdo,$run]=$this->fixture(true);$op=$s->claim($run,2,'REFUND',7,self::HASH,$pdo);$s->recover($run,3,$pdo,false);
        self::assertSame('RECOVERY_REQUIRED',$s->runs[$run]['state']);self::assertSame('UNCERTAIN',$s->operations[$op]['state']);
        $this->expectException(\DomainException::class);$s->resolve($op,self::HASH);
    }
    public function test_drain_prevents_new_sales_and_close_is_exact():void
    {
        [$s,$pdo,$run]=$this->fixture(true);$s->drain($run,2,$pdo);self::assertSame('DRAINING',$s->runs[$run]['state']);
        try{$s->claim($run,3,'SALE',7,self::HASH,$pdo);self::fail('sale while draining');}catch(\DomainException){self::assertNull($s->runs[$run]['pending']);}
        $op=$s->claim($run,3,'CLOSE',7,self::HASH,$pdo);$result=$s->finish($run,$op,$pdo,physical:20000,theoretical:20000);
        self::assertSame('CLOSED',$s->runs[$run]['state']);self::assertSame('cerrada',$s->sessions[$s->runs[$run]['session']]['state']);self::assertSame(20000,$result['closing_cents']);
    }
    public static function badClose():array{return[['difference'],['prepared receipt'],['rollback']];}
    #[DataProvider('badClose')]
    public function test_invalid_or_failed_close_keeps_session_and_claim(string$case):void
    {
        [$s,$pdo,$run]=$this->fixture(true);$s->drain($run,2,$pdo);$op=$s->claim($run,3,'CLOSE',7,self::HASH,$pdo);$before=serialize([$s->runs,$s->operations,$s->sessions]);$rejected=false;
        try{$s->finish($run,$op,$pdo,sentinel:$case==='rollback'?'before_commit':null,physical:$case==='difference'?1:0,preparedReceipt:$case==='prepared receipt');}catch(\DomainException|\RuntimeException){$rejected=true;}
        self::assertTrue($rejected);self::assertSame($before,serialize([$s->runs,$s->operations,$s->sessions]));
    }
    public function test_generation_and_operation_identity_are_not_recycled_after_rollback():void
    {
        [$s,$pdo,$run]=$this->fixture(true);$op=$s->claim($run,2,'REFUND',7,self::HASH,$pdo);$s->recover($run,3,$pdo,true);
        self::assertSame(4,$s->runs[$run]['generation']);self::assertSame('DRAINING',$s->runs[$run]['state']);
        $this->expectException(\DomainException::class);$s->finish($run,$op,$pdo);
    }
    public function test_second_prepare_cannot_overlap_live_run():void
    {
        [$s]=$this->fixture();$this->expectException(\DomainException::class);$s->prepare(8,self::HASH);
    }
    public function test_pending_operation_cannot_drain_or_claim_again():void
    {
        [$s,$pdo,$run]=$this->fixture(true);$s->claim($run,2,'SALE',7,self::HASH,$pdo);
        $this->expectException(\DomainException::class);$s->drain($run,3,$pdo);
    }
    public function test_same_operation_with_different_intent_is_conflicting():void
    {
        [$s,$pdo,$run]=$this->fixture(true);$intent=['reference'=>'synthetic-original'];
        $op=$s->claim($run,2,'REFUND',7,self::HASH,$pdo,intent:$intent);$result=$s->finish($run,$op,$pdo);
        self::assertSame($result,$s->resolve($op,self::HASH,$intent));
        $this->expectException(\DomainException::class);$s->resolve($op,self::HASH,['reference'=>'different']);
    }
    public static function lostProofs():array{return[['transport'],['coordinator'],['writer exclusion']];}
    #[DataProvider('lostProofs')]
    public function test_lost_proof_after_claim_cannot_publish_session(string$case):void
    {
        [$s,$pdo,$run]=$this->fixture();$op=$s->claim($run,0,'OPEN',7,self::HASH,$pdo);$before=serialize([$s->runs,$s->operations,$s->sessions]);$rejected=false;
        try{$s->finish($run,$op,$case==='transport'?new \stdClass:$pdo,$case!=='coordinator',$case!=='writer exclusion');}catch(\DomainException){$rejected=true;}
        self::assertTrue($rejected);self::assertSame($before,serialize([$s->runs,$s->operations,$s->sessions]));
    }
}
