<?php
declare(strict_types=1);
namespace Tests\Isolated\H04FundBoundaryR2A;

require_once dirname(__DIR__,2).'/LabWindows/W14R2AFrontier.php';

use App\Exceptions\ContabilidadException;
use App\Models\SesionCaja;
use App\Services\{CashRefundFunds,FondosService};
use App\Support\CashRefundMath as M;
use PHPUnit\Framework\TestCase;
use Tests\LabWindows\FundBoundary\{BoundaryEvidence,FrontierSpecification as F,FundOperation,FundState};

final class FundBoundaryTest extends TestCase
{
    private array $catalog;
    protected function setUp(): void
    {
        self::assertSame([],\PDO::getAvailableDrivers());
        $this->catalog=json_decode(file_get_contents(dirname(__DIR__,2).'/LabWindows/w14-r2a-writers.json'),true,512,JSON_THROW_ON_ERROR);
    }
    private function fund(string $state='abierta',?int $version=1):FundState
    {
        return new FundState(9,7,$version,$state,['version'=>1,'mode'=>'synthetic','confirmed'=>true,'reference'=>'R2A-OPEN','actor'=>7]);
    }
    private function reject(callable $action,string $message):void
    {
        try{$action();self::fail('Expected rejection');}catch(ContabilidadException$e){self::assertStringContainsString($message,$e->getMessage());}
    }
    public function test_attributed_hypothetical_fund_and_writer_require_all_three_witnesses():void
    {
        $connection=new \stdClass;$proof=new BoundaryDouble($connection,true);
        F::requireAdmissible($proof,$connection,$this->fund(),FundOperation::Receive,9,7,$this->catalog);
        self::assertSame(['coverage','coordinator','session:9'],$proof->trace);
    }
    public function test_current_inspected_inventory_does_not_prove_exclusivity():void
    {
        $connection=new \stdClass;$proof=new BoundaryDouble($connection,false);
        self::assertContains('C05',F::unresolved($this->catalog['writers']));
        self::assertContains('C06',F::unresolved($this->catalog['writers']));
        self::assertContains('C16',F::unresolved($this->catalog['writers']));
        $this->reject(fn()=>F::requireAdmissible($proof,$connection,$this->fund(),FundOperation::Refund,9,7,$this->catalog),'Escritores ambiguos');
        self::assertSame(['coverage'],$proof->trace);
    }
    public function test_missing_or_different_fund_rejects_before_witness_or_mutation():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);
        foreach([null,10]as$session)$this->reject(fn()=>F::requireAdmissible($p,$c,$this->fund(),FundOperation::Refund,$session,7,$this->catalog),'sin fondo');
        self::assertSame([],$p->trace);
    }
    public function test_other_owner_rejected():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);
        $this->reject(fn()=>F::requireAdmissible($p,$c,$this->fund(),FundOperation::Refund,9,8,$this->catalog),'propietario diferente');
    }
    public function test_traditional_session_is_not_converted():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);$fund=$this->fund(version:null);
        $this->reject(fn()=>F::requireAdmissible($p,$c,$fund,FundOperation::Open,9,7,$this->catalog),'tradicional');
        self::assertNull($fund->version);
        $traditional=new SesionCaja;$traditional->setRawAttributes(['cash_refund_version'=>null],true);
        CashRefundFunds::rejectLegacy($traditional);self::assertFalse(CashRefundFunds::marked($traditional));
    }
    public function test_real_public_legacy_availability_rejects_marked_fund_before_any_query():void
    {
        $session=new SesionCaja;$session->setRawAttributes(['id'=>9,'cash_refund_version'=>1],true);
        $this->reject(fn()=>(new FondosService)->efectivoNioDisponible($session),'escritor');
        self::assertTrue(CashRefundFunds::marked($session));
    }
    public function test_real_rejectLegacy_does_not_accept_an_unknown_marked_version():void
    {
        $session=new SesionCaja;$session->setRawAttributes(['cash_refund_version'=>2],true);
        $this->reject(fn()=>CashRefundFunds::rejectLegacy($session),'exclusivo');
    }
    public function test_opening_flag_and_matching_account_are_not_sufficient():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);
        $fund=new FundState(9,7,1,'abierta',['version'=>1,'mode'=>'synthetic','confirmed'=>true,'reference'=>'R2A-OPEN']);
        $this->reject(fn()=>F::requireAdmissible($p,$c,$fund,FundOperation::Receive,9,7,$this->catalog),'apertura atribuida');
    }
    public function test_cents_book_counts_cash_change_and_refund_once_using_real_math():void
    {
        $rows=[];foreach([1=>['pago','250.00'],2=>['vuelto','50.00']]as$id=>[$kind,$amount])$rows[]=['id'=>$id,'venta_id'=>1,'cash_session_id'=>9,'metodo'=>'efectivo','moneda'=>'nio','tipo'=>$kind,'monto'=>$amount,'valor_nio'=>$amount,'tasa'=>'1.000000'];
        $d=M::payments($rows,1,9,20000);$cash=array_column($d,'delta');
        self::assertSame([25000,-5000],$cash);self::assertSame(20000,F::projection(0,$cash,[]));
        self::assertSame(0,F::projection(0,$cash,[-20000]));
        // REV-ING is deliberately NOT an additional operational source.
        $this->reject(fn()=>F::projection(0,$cash,[-20000,-20000]),'negativo');
    }
    public function test_binary_fraction_and_insufficient_funds_are_rejected():void
    {
        self::assertSame(30,F::projection(0,[M::cents('0.10'),M::cents('0.20')],[]));
        $this->reject(fn()=>F::projection(0,[0.1],[]),'enteros');
        $this->reject(fn()=>F::projection(0,[10000],[-20000]),'negativo');
    }
    public function test_duplicate_sale_or_operation_cannot_request_a_new_exit():void
    {
        $rows=[['sale_id'=>1,'operation_id'=>'uuid-A','fingerprint'=>'fingerprint-A','state'=>'recorded']];
        foreach([[1,'uuid-B','fingerprint-B'],[2,'uuid-A','fingerprint-B'],[2,'uuid-B','fingerprint-A']]as[$sale,$uuid,$hash])$this->reject(fn()=>F::requireNewExit($sale,$uuid,$hash,$rows),'segunda salida');
        F::requireNewExit(2,'uuid-B','fingerprint-B',$rows);self::assertCount(1,$rows);
    }
    public function test_closed_session_refuses_refund_and_prepared_receipt_refuses_close():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);
        $this->reject(fn()=>F::requireAdmissible($p,$c,$this->fund('cerrada'),FundOperation::Refund,9,7,$this->catalog),'cerrada');
        $this->reject(fn()=>F::requireCloseable([['state'=>'prepared']],0,0),'preparada');
        F::requireCloseable([['state'=>'recorded']],0,0);self::assertSame([],$p->trace);
    }
    public function test_demo_close_cannot_hide_unattributed_difference_with_an_adjustment():void
    {
        $this->reject(fn()=>F::requireCloseable([],20000,18000),'diferencia');
    }
    public function test_proposed_direct_entry_without_coordinator_or_session_lock_cannot_bypass():void
    {
        foreach(['none','session']as$missing){
            $c=new \stdClass;$p=new BoundaryDouble($c,true,$missing);
            $this->reject(fn()=>F::requireAdmissible($p,$c,$this->fund(),FundOperation::Refund,9,7,$this->catalog),'mutex');
        }
    }
    public function test_proof_bound_to_another_connection_is_rejected():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);
        $this->reject(fn()=>F::requireAdmissible($p,new \stdClass,$this->fund(),FundOperation::Refund,9,7,$this->catalog),'conexión');
    }
    public function test_unknown_or_reclassified_writer_is_not_authorized_by_name():void
    {
        $c=new \stdClass;$p=new BoundaryDouble($c,true);$catalog=$this->catalog;
        foreach($catalog['writers']as&$row)if($row['id']==='A03')$row['category']='C';unset($row);
        $this->reject(fn()=>F::requireAdmissible($p,$c,$this->fund(),FundOperation::Refund,9,7,$catalog),'no atribuido');
    }
    public function test_real_mirror_validator_rejects_balanced_two_cash_lines_for_payment_and_change():void
    {
        // Vector follows ContabilidadService::contabilizarVenta's inspected per-payment/change branches.
        // This characterizes the real private validator, NOT a full posting/annulment integration.
        $app=new \Illuminate\Foundation\Application(dirname(__DIR__,3));
        \Illuminate\Support\Facades\Facade::clearResolvedInstances();\Illuminate\Support\Facades\Facade::setFacadeApplication($app);
        $db=new \Tests\Support\UnitInventoryMemory;
        $resolver=new class(['isolated'=>$db]) extends \Illuminate\Database\ConnectionResolver {
            public function __call($name,$arguments){return $this->connection()->$name(...$arguments);}
        };
        $resolver->setDefaultConnection('isolated');$app->instance('db',$resolver);
        $old=\Illuminate\Database\Eloquent\Model::getConnectionResolver();\Illuminate\Database\Eloquent\Model::setConnectionResolver($resolver);
        try{
            $db->rows['sales'][1]=['id'=>1];$db->rows['monedas'][1]=['id'=>1,'codigo'=>'NIO'];
            $db->rows['asientos_contables']=[1=>['id'=>1,'numero_asiento'=>'ING-00001','referencia_id'=>1,'estado'=>'contabilizado'],2=>['id'=>2,'numero_asiento'=>'REV-ING-00001','referencia_id'=>1,'estado'=>'contabilizado']];
            foreach([[1,3,'250.00','0.00'],[1,3,'0.00','50.00'],[1,4,'0.00','200.00'],[2,3,'0.00','250.00'],[2,3,'50.00','0.00'],[2,4,'200.00','0.00']]as$i=>[$entry,$account,$debit,$credit])
                $db->rows['detalle_asientos'][$i+1]=['id'=>$i+1,'asiento_id'=>$entry,'cuenta_id'=>$account,'moneda_id'=>1,'debe'=>$debit,'haber'=>$credit];
            $before=$db->rows;
            $method=new \ReflectionMethod(\App\Services\CashRefundService::class,'mirror');
            $sale=\App\Models\Venta::findOrFail(1);
            $this->reject(fn()=>$method->invoke(new \App\Services\CashRefundService,$sale,3,20000),'cuenta/fondo');
            self::assertSame($before,$db->rows);
            self::assertSame(0,$db->transactionLevel());
        }finally{
            if($old){\Illuminate\Database\Eloquent\Model::setConnectionResolver($old);}else{\Illuminate\Database\Eloquent\Model::unsetConnectionResolver();}
            \Illuminate\Support\Facades\Facade::clearResolvedInstances();\Illuminate\Support\Facades\Facade::setFacadeApplication(null);\Illuminate\Container\Container::setInstance(null);
        }
    }
}

/** Hypothetical witness double. Cannot be injected into CashRefundAuthorization and never opens PDO. */
final class BoundaryDouble implements BoundaryEvidence
{
    public array $trace=[];
    public function __construct(private object $connection,private bool $hypotheticalCoverage,private string $missing=''){}
    public function requireClosedWriterInventory(array $writers,string $hash):void
    {
        $this->trace[]='coverage';
        if(!$this->hypotheticalCoverage&&F::unresolved($writers))throw new ContabilidadException('Escritores ambiguos sin contención verificable.');
        if(strlen($hash)!==64)throw new \LogicException('Catalog hash');
    }
    public function requireCoordinator(object $connection):void
    {
        $this->trace[]='coordinator';
        if($connection!==$this->connection)throw new ContabilidadException('Otra conexión.');
        if($this->missing==='none')throw new ContabilidadException('Falta mutex coordinador anterior a escrituras.');
    }
    public function requireSessionLock(object $connection,int $session):void
    {
        $this->trace[]='session:'.$session;
        if($this->missing==='session')throw new ContabilidadException('Falta mutex sesión.');
    }
}
