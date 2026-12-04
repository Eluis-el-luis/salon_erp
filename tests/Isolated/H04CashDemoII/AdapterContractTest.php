<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoII;

require_once dirname(__DIR__,2).'/Support/CashDemoDoubles.php';
require_once dirname(__DIR__,2).'/LabWindows/LabCashDemoAdapters.php';

use App\Support\{CashDemoContext,CashDemoOperation,CashDemoScope};
use PHPUnit\Framework\{TestCase,Attributes\DataProvider};
use Tests\Support\CashDemo\ProbeConnection;

final class AdapterContractTest extends TestCase
{
    private function contract():array
    {
        $db=new ProbeConnection;
        // Real Laravel grammar and binding preparation; no persistence transport.
        $builder=$db->table('cash_sessions')->select(['id','user_id','cash_refund_version','fund_evidence'])->where('id',9)->where('user_id',7);
        $contract=new \LabCashDemoQueryContract;
        $contract->registerRead($builder->toSql(),$builder->getBindings(),__FILE__,hash_file('sha256',__FILE__));
        return[$contract,$builder,$db];
    }
    public function test_actual_laravel_read_grammar_exact_bindings_and_source():void
    {
        [$contract,$builder,$db]=$this->contract();
        $contract->assertRead($builder->toSql(),[9,7],__FILE__);
        self::assertSame('select `id`, `user_id`, `cash_refund_version`, `fund_evidence` from `cash_sessions` where `id` = ? and `user_id` = ?',$builder->toSql());
        self::assertSame([], $db->executed);
        self::assertSame([],\PDO::getAvailableDrivers());
    }
    public static function altered():array
    {
        return[
            'wrong session'=>[null,[8,7],null], 'wrong actor'=>[null,[9,8],null],
            'binding type'=>[null,['9',7],null], 'extra binding'=>[null,[9,7,1],null],
            'wrong source'=>[null,[9,7],__DIR__.'/absent.php'],
            'direct DML'=>['update cash_sessions set estado = ?',[9,7],null],
            'DDL'=>['alter table cash_sessions add x int',[9,7],null],
            'multiple'=>['select 1; select 2',[9,7],null],
            'lock-bearing read'=>['select * from cash_sessions for update',[9,7],null],
            'unrecognized table'=>['select * from pagos',[9,7],null],
            'extra predicate'=>['select * from cash_sessions where id = ? or 1=1',[9,7],null],
        ];
    }
    #[DataProvider('altered')]
    public function test_unknown_queries_bindings_and_sources_are_rejected(?string$sql,array$bindings,?string$source):void
    {
        [$contract,$builder]=$this->contract();$this->expectException(\DomainException::class);
        $contract->assertRead($sql??$builder->toSql(),$bindings,$source??__FILE__);
    }
    public static function registration():array{return[['DROP TABLE cash_refunds'],['select 1; select 2'],['select /* escape */ 1'],['select * from cash_sessions for update'],['select * into outfile ? from cash_sessions'],['select * from cash_sessions lock in share mode']];}
    #[DataProvider('registration')]
    public function test_unsafe_read_registration_denied(string$sql):void
    {
        $this->expectException(\DomainException::class);(new \LabCashDemoQueryContract)->registerRead($sql,[],__FILE__,hash_file('sha256',__FILE__));
    }
    public function test_changed_contract_hash_rejected():void
    {
        $this->expectException(\DomainException::class);(new \LabCashDemoQueryContract)->registerRead('select 1',[],__FILE__,str_repeat('0',64));
    }
    public static function contexts():array{return[['no owner'],['wrong PDO'],['wrong Connection'],['closed'],['no fund'],['actor mismatch'],['no transaction']];}
    #[DataProvider('contexts')]
    public function test_unaccredited_contexts_rejected(string$case):void
    {
        [$contract,,$db]=$this->contract();$pdo=$db->getRawPdo();
        if($case!=='no transaction')$db->beginTransaction();
        $scope=new CashDemoScope('9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b','salon_lab_core','127.0.0.1',3317,'E:/salon-lab-w01/data/',1,$case==='no fund'?0:9,7,'ISOLATED',1,'hash');
        $context=new CashDemoContext($scope,$case==='wrong Connection'?new ProbeConnection:$db,$case==='wrong PDO'?new \stdClass:$pdo,CashDemoOperation::Position,$case==='actor mismatch'?8:7,$case==='closed'?'closed':'armed',$case==='no owner'?'':'owner');
        try{$this->expectException(\DomainException::class);$contract->assertContext($context,$db,$pdo);}finally{if($db->transactionLevel())$db->rollBack();}
    }
}
