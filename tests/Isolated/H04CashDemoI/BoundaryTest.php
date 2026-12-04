<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoI;
require_once dirname(__DIR__,2).'/Support/CashDemoDoubles.php';

use App\Services\{CashDemoBoundary,ContabilidadService,PagoProveedorService,CashRefundGate};
use App\Support\CashDemoOperation as O;
use App\Exceptions\ContabilidadException;
use Illuminate\Foundation\Application;
use Illuminate\Config\Repository;
use Illuminate\Database\{ConnectionResolver,Events\ConnectionEstablished};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Events\Dispatcher;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\TestCase;
use Tests\Support\CashDemo\{ProbeConnection,MemoryAuthority,NoIoPdo};

final class BoundaryTest extends TestCase
{
    private ProbeConnection $db;
    private CashDemoBoundary $boundary;
    private MemoryAuthority $proof;
    private $oldResolver;
    private $oldEvents;
    protected function setUp():void
    {
        self::assertSame([],\PDO::getAvailableDrivers());
        $app=new Application(dirname(__DIR__,3));$app->instance('env','testing');
        $app->instance('config',new Repository(['salon'=>['cash_refund'=>['demo_boundary_enabled'=>true,'enabled'=>false]]]));
        $this->db=new ProbeConnection;
        $resolver=new class(['demo'=>$this->db]) extends ConnectionResolver{
            public function getConnections(){return $this->connections;}
            public function __call($m,$a){return$this->connection()->$m(...$a);}
        };
        $resolver->setDefaultConnection('demo');$app->instance('db',$resolver);
        $auth=\Mockery::mock(\Illuminate\Contracts\Auth\Factory::class);$auth->shouldReceive('id')->andReturn(7);$app->instance('auth',$auth);
        $app->instance('events',new Dispatcher($app));
        $this->oldResolver=Model::getConnectionResolver();$this->oldEvents=Model::getEventDispatcher();
        Model::setConnectionResolver($resolver);Model::setEventDispatcher($app['events']);
        Facade::clearResolvedInstances();Facade::setFacadeApplication($app);
        $provider=new \App\Providers\AppServiceProvider($app);$provider->register();$provider->boot();
        $this->boundary=$app->make(CashDemoBoundary::class);$this->proof=new MemoryAuthority($this->db);
    }
    protected function tearDown():void
    {
        if($this->oldResolver)Model::setConnectionResolver($this->oldResolver);else Model::unsetConnectionResolver();
        if($this->oldEvents)Model::setEventDispatcher($this->oldEvents);else Model::unsetEventDispatcher();
        Facade::clearResolvedInstances();Facade::setFacadeApplication(null);\Illuminate\Container\Container::setInstance(null);
        \Mockery::close();
    }
    private function arm():void{$this->boundary->arm($this->db,$this->proof);}
    private function rejected(callable$f,string$fragment=''):void
    {
        try{$f();self::fail('Expected rejection');}catch(ContabilidadException$e){if($fragment)self::assertStringContainsString($fragment,$e->getMessage());else self::assertNotSame('',$e->getMessage());}
    }
    public function test_default_off_and_flag_alone_do_not_enable_business_gate():void
    {
        config(['salon.cash_refund.demo_boundary_enabled'=>false]);$this->rejected(fn()=>$this->arm());
        self::assertFalse($this->boundary->active());$this->rejected(fn()=>(new CashRefundGate)->assertAvailable());
        self::assertFalse(app()->bound(\App\Contracts\CashRefundAuthorization::class));
    }
    public function test_external_fractional_or_shared_gates_cannot_arm_the_frontier():void
    {
        foreach(['salon.inventory_fractional_v2','salon.shared_services.enabled','salon.shared_services.sql_verified']as$key){config([$key=>true]);$this->rejected(fn()=>$this->arm(),'H03/H04-B/H06');config([$key=>false]);}
        self::assertFalse($this->boundary->active());
    }
    public function test_acquisition_precedes_business_transaction_and_release_follows_commit():void
    {
        $this->arm();$this->boundary->execute(O::Position,function(){self::assertTrue($this->proof->held);$this->db->beginTransaction();self::assertSame(1,$this->db->transactionLevel());$this->db->commit();});
        self::assertSame(['acquire','armed','release','acquire','release'],$this->proof->events);self::assertFalse($this->proof->held);
    }
    public function test_real_query_builder_and_unprepared_sink_deny_no_context_before_transport():void
    {
        $this->arm();
        $this->rejected(fn()=>$this->db->table('pagos')->insert(['venta_id'=>1,'cash_session_id'=>9]),'contexto');
        $this->rejected(fn()=>$this->db->unprepared('update cash_sessions set monto_apertura=999'),'contexto');
        self::assertSame([],$this->db->executed);
    }
    public function test_real_orm_save_is_denied_at_model_event_before_transport():void
    {
        $this->arm();foreach([new \App\Models\Pago,new \App\Models\SesionCaja,new \App\Models\DetalleAsiento]as$m){$m->setAttribute('id',9);$this->rejected(fn()=>$m->save(),'contexto');}
        self::assertSame([],$this->db->executed);
    }
    public function test_model_with_context_still_requires_a_valid_source():void
    {
        $this->arm();$this->boundary->execute(O::Sale,function(){
            $this->db->beginTransaction();$p=new \App\Models\Pago;$p->setRawAttributes(['cash_session_id'=>10,'venta_id'=>1]);
            $this->rejected(fn()=>$p->save(),'Model/source');$this->db->rollBack();
        });self::assertSame([],$this->db->executed);
    }
    public function test_inactive_hook_preserves_unarmed_writes_and_release_error_drains():void
    {
        self::assertTrue($this->db->table('pagos')->insert(['venta_id'=>1]));self::assertCount(1,$this->db->executed);
        $this->arm();$this->proof->failRelease=true;
        $this->rejected(fn()=>$this->boundary->execute(O::Position,fn()=>null),'Release failure');
        self::assertSame('draining',$this->boundary->state());$this->rejected(fn()=>CashDemoBoundary::rejectLegacy(),'escritor');
    }
    public function test_valid_context_still_requires_exact_query_and_binding_manifest():void
    {
        $this->arm();$sql='insert into `pagos` (`cash_session_id`, `venta_id`) values (?, ?)';
        $this->proof->allowedQueries[]=['sale',$sql,[9,1]];
        $this->boundary->execute(O::Sale,function()use($sql){$this->db->beginTransaction();self::assertTrue($this->db->table('pagos')->insert(['cash_session_id'=>9,'venta_id'=>1]));$this->rejected(fn()=>$this->db->insert($sql,[10,1]),'manifest');$this->db->rollBack();});
        self::assertCount(1,$this->db->executed);
    }
    public function test_even_manifested_writes_cannot_escape_the_outer_transaction():void
    {
        $this->arm();$sql='insert into `pagos` (`cash_session_id`) values (?)';$this->proof->allowedQueries[]=['sale',$sql,[9]];
        $this->boundary->execute(O::Sale,function()use($sql){
            $this->rejected(fn()=>$this->db->insert($sql,[9]),'transacción');
            $this->db->beginTransaction();$this->db->commit();
            $this->rejected(fn()=>$this->db->insert($sql,[9]),'transacción');
        });self::assertSame([],$this->db->executed);
    }
    public function test_direct_service_C_cannot_bypass_inside_an_allowed_operation():void
    {
        $this->arm();$this->boundary->execute(O::Sale,function(){
            $this->rejected(fn()=>(new PagoProveedorService(new ContabilidadService))->registrar(1,'80.00','efectivo',7),'escritor');
            $this->rejected(fn()=>(new \App\Http\Controllers\RetiroController)->store(new \Illuminate\Http\Request),'escritor');
            $this->rejected(fn()=>(new \App\Http\Controllers\AsientoManualController)->store(new \Illuminate\Http\Request),'escritor');
            $this->rejected(fn()=>(new ContabilidadService)->contabilizarGasto('x',10,1,'efectivo'),'escritor');
            $this->rejected(fn()=>(new ContabilidadService)->contabilizarColillaNomina(null,'efectivo'),'escritor');
        });self::assertSame([],$this->db->executed);
    }
    public static function legacyCatalog():array
    {
        $catalog=json_decode(file_get_contents(dirname(__DIR__,2).'/LabWindows/w14-r2a-writers.json'),true,512,JSON_THROW_ON_ERROR);$cases=[];
        foreach($catalog['writers']as$w)if($w['category']==='C')$cases[$w['id']]=[$w['file'],$w['method']];
        return$cases;
    }
    #[\PHPUnit\Framework\Attributes\DataProvider('legacyCatalog')]
    public function test_all_19_inspected_C_entries_reject_before_queries(string$file,string$method):void
    {
        $this->arm();$class=str_replace('/','\\',substr($file,0,-4));$class='App'.substr($class,3);
        $reflection=new \ReflectionClass($class);$instance=$reflection->newInstanceWithoutConstructor();
        $call=$reflection->getMethod($method);$args=[];
        foreach($call->getParameters()as$p){
            if($p->isDefaultValueAvailable()){$args[]=$p->getDefaultValue();continue;}
            $type=$p->getType();$name=$type instanceof \ReflectionNamedType?$type->getName():null;
            $args[]=match($name){'int'=>1,'float'=>10.0,'string'=>'synthetic','bool'=>false,'array'=>[],null=>1,default=>is_a($name,\Illuminate\Http\Request::class,true)?new \Illuminate\Http\Request:(new \ReflectionClass($name))->newInstanceWithoutConstructor()};
        }
        $this->rejected(fn()=>$call->invokeArgs($instance,$args));self::assertSame([],$this->db->executed);
        $this->boundary->execute(O::Sale,fn()=>$this->rejected(fn()=>$call->invokeArgs($instance,$args)));
        self::assertSame([],$this->db->executed);
    }
    public function test_forged_context_object_cannot_be_injected_and_unknown_operation_is_not_accepted():void
    {
        $this->arm();$fake=new \App\Support\CashDemoContext($this->proof->scope($this->db),$this->db,$this->db->getRawPdo(),O::Sale,7,'armed','client-owned');
        self::assertSame('client-owned',$fake->transactionOwner);
        $this->rejected(fn()=>$this->boundary->requireContext($this->db),'contexto');
        try{$this->boundary->execute('other',fn()=>null);self::fail();}catch(\TypeError){self::assertSame([],$this->db->executed);}
    }
    public function test_new_session_identity_is_bound_only_from_the_created_model_and_failed_open_drains():void
    {
        $this->proof=new MemoryAuthority($this->db,0);$this->arm();
        try{$this->boundary->execute(O::Open,function(){
            $this->db->beginTransaction();$s=new \App\Models\SesionCaja;$s->setRawAttributes(['id'=>19,'user_id'=>7,'cash_refund_version'=>1],true);$s->wasRecentlyCreated=true;
            $this->boundary->recordOpenedSession($s);
            self::assertSame(19,$this->boundary->requireContext($this->db,O::Open,19)->scope->sessionId);
            throw new \RuntimeException('opening sentinel');
        });self::fail();}catch(\RuntimeException$e){self::assertSame('opening sentinel',$e->getMessage());}
        self::assertSame('draining',$this->boundary->state());self::assertSame(0,$this->db->transactionLevel());self::assertFalse($this->proof->held);
    }
    public function test_another_manager_connection_is_fenced_by_real_established_event():void
    {
        $this->arm();$other=new ProbeConnection;app('events')->dispatch(new ConnectionEstablished($other));
        $this->boundary->execute(O::Sale,fn()=>$this->rejected(fn()=>$other->table('pagos')->insert(['venta_id'=>1]),'sustituido'));
        self::assertSame('draining',$this->boundary->state());self::assertSame([],$other->executed);
    }
    public function test_transport_replacement_and_late_mutex_invalidate_or_reject():void
    {
        $this->arm();$this->db->beginTransaction();$this->rejected(fn()=>$this->boundary->execute(O::Sale,fn()=>null),'tardío');$this->db->rollBack();
        $this->db->setPdo(new NoIoPdo);$this->rejected(fn()=>$this->boundary->execute(O::Sale,fn()=>null),'sustituido');self::assertSame('draining',$this->boundary->state());
    }
    public function test_alternate_read_PDO_is_rejected_before_arm_and_if_added_later():void
    {
        $this->db->setReadPdo(new NoIoPdo);$this->rejected(fn()=>$this->arm(),'lectura alternativo');
        self::assertFalse($this->boundary->active());$this->db->setReadPdo(null);$this->arm();
        $this->db->setReadPdo(new NoIoPdo);$this->rejected(fn()=>$this->boundary->execute(O::Position,fn()=>null),'sustituido');
        self::assertSame('draining',$this->boundary->state());
    }
    public function test_wrong_fund_operation_and_nested_context_are_denied():void
    {
        $this->arm();$this->boundary->execute(O::Sale,function(){
            $this->rejected(fn()=>$this->boundary->requireContext($this->db,O::Refund),'Operación');
            $this->rejected(fn()=>$this->boundary->requireContext($this->db,session:10),'fondo');
            $this->rejected(fn()=>$this->boundary->execute(O::Refund,fn()=>null),'anidado');
        });
    }
    public function test_sentinel_rolls_back_before_context_release_and_closed_state_denies_reuse():void
    {
        $this->arm();try{$this->boundary->execute(O::Refund,function(){$this->db->beginTransaction();throw new \RuntimeException('sentinel');});self::fail();}catch(\RuntimeException$e){self::assertSame('sentinel',$e->getMessage());}
        self::assertSame(0,$this->db->transactionLevel());self::assertFalse($this->proof->held);
        $this->rejected(fn()=>$this->boundary->requireContext($this->db),'contexto');
        $this->boundary->close();self::assertSame('closed',$this->boundary->state());$this->rejected(fn()=>$this->boundary->execute(O::Sale,fn()=>null));
    }
}
