<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoIV;
require_once dirname(__DIR__,2).'/Support/CashDemoDoubles.php';
use App\Services\CashDemoDurable\{ClosedContract,Context,Claim,ArmedFund,Bridge,Journal,TargetProfile};
use PHPUnit\Framework\{TestCase,Attributes\DataProvider};
use Tests\Support\CashDemo\ProbeConnection;
use Illuminate\Database\{ConnectionResolver,Eloquent\Model};

final class ContractTest extends TestCase
{
    private array $files=[];
    protected function tearDown():void{foreach($this->files as$p)unlink($p);Model::unsetConnectionResolver();}
    private function contract(array $entries):ClosedContract
    {
        foreach($entries as&$e)$e+=['source'=>__FILE__,'source_hash'=>hash_file('sha256',__FILE__),'source_method'=>'submit','status'=>'SQL_ACCREDITED'];unset($e);
        $p=tempnam(sys_get_temp_dir(),'contract-');$this->files[]=$p;file_put_contents($p,json_encode(['protocol'=>2,'entries'=>$entries]));return ClosedContract::approvedFile($p,hash_file('sha256',$p));
    }
    private function submit(ClosedContract$c,?Context$ctx,string$sql,array$bindings,bool$control=true):void{$c->query($ctx,$sql,$bindings,$control);}
    public static function invalidQueries():array{return[['pending'],['binding type'],['extra binding'],['altered SQL'],['source hash'],['wrong operation'],['different source method']];}
    #[DataProvider('invalidQueries')]
    public function test_exact_sql_bindings_source_operation_and_pending_are_enforced(string$case):void
    {
        $entry=['type'=>'query','operation'=>$case==='wrong operation'?'OPEN':'CONTROL','sql'=>'select * from `cash_demo_runs` where `id` = ?','normalized'=>'select * from `cash_demo_runs` where `id` = ?','bindings'=>[101]];
        if($case==='pending')$entry['status']='PENDING_SQL_ACREDITATION';if($case==='source hash')$entry['source_hash']=str_repeat('0',64);if($case==='different source method')$entry['source_method']='notTheCaller';
        $c=$this->contract([$entry]);$this->expectException(\DomainException::class);$this->submit($c,null,$entry['sql'].($case==='altered SQL'?' for update':''),match($case){'binding type'=>['101'],'extra binding'=>[101,1],default=>[101]});
    }
    public function test_known_source_exact_control_tuple_is_accepted_only_as_a_predicate():void
    {
        $e=['type'=>'query','operation'=>'CONTROL','sql'=>'SELECT UUID() AS issued','normalized'=>'SELECT UUID() AS issued','bindings'=>[]];$c=$this->contract([$e]);$this->submit($c,null,$e['sql'],[]);self::assertSame([],\PDO::getAvailableDrivers());
    }
    public static function unsafeSql():array{return[['DROP TABLE cash_demo_runs'],['select 1; select 2'],['select /*x*/ 1'],['ALTER TABLE x ADD y int']];}
    #[DataProvider('unsafeSql')]
    public function test_destructive_or_multiple_sql_never_normalizes_into_a_permission(string$sql):void{$this->expectException(\DomainException::class);ClosedContract::normalized($sql);}
    private function submitModel(ClosedContract$c,Context$ctx,Model$m):void{$c->model($ctx,$m,'saving');}
    public function test_real_model_dirty_original_vector_and_bound_transaction_are_checked():void
    {
        $db=new ProbeConnection;$resolver=new ConnectionResolver(['model'=>$db]);$resolver->setDefaultConnection('model');Model::setConnectionResolver($resolver);
        $db->beginTransaction();$claim=new Claim(1,2,'offline-operation','SALE',1,7,'hash');$ctx=new Context($claim,new ArmedFund(1,'offline-run',7,9,1),$db,$db->getRawPdo(),'offline-owner',new \stdClass);
        $m=new \App\Models\CashDemoRun;$m->setRawAttributes(['id'=>1,'state'=>'PREPARED'],true);$m->forceFill(['state'=>'ARMED']);
        $e=['type'=>'model','operation'=>'SALE','model'=>get_class($m),'event'=>'saving','dirty'=>$m->getDirty(),'original'=>$m->getRawOriginal(),'source_method'=>'submitModel'];
        $c=$this->contract([$e]);$this->submitModel($c,$ctx,$m);self::assertSame(['state'=>'ARMED'],$m->getDirty());$m->forceFill(['state'=>'CLOSED']);
        try{$this->expectException(\DomainException::class);$this->submitModel($c,$ctx,$m);}finally{$db->rollBack();}
    }
    public function test_pending_profile_is_not_an_operational_target():void
    {
        $p=dirname(__DIR__,2).'/LabWindows/f1c-segregated-target.pending.json';$profile=TargetProfile::approvedFile($p,hash_file('sha256',$p));$this->expectException(\DomainException::class);$profile->assertOperational();
    }
}
