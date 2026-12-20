<?php
declare(strict_types=1);
namespace Tests\Isolated\H04CashDemoI;

use App\Exceptions\ContabilidadException;
use App\Models\{Venta,AsientoContable,DetalleVenta,Pago};
use App\Services\{CashRefundService,ContabilidadService};
use App\Support\CashRefundMath as M;
use Illuminate\Database\{ConnectionResolver,Eloquent\Model};
use Illuminate\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use PHPUnit\Framework\{TestCase,Attributes\DataProvider};
use Tests\Support\UnitInventoryMemory;

final class MirrorTest extends TestCase
{
    private UnitInventoryMemory $db;
    private $old;
    protected function setUp():void
    {
        self::assertSame([],\PDO::getAvailableDrivers());
        $app=new Application(dirname(__DIR__,3));$app->instance('config',new \Illuminate\Config\Repository(['cuentas'=>require dirname(__DIR__,3).'/config/cuentas.php']));$this->db=new UnitInventoryMemory;
        $resolver=new class(['isolated'=>$this->db]) extends ConnectionResolver{public function __call($m,$a){return$this->connection()->$m(...$a);}};
        $resolver->setDefaultConnection('isolated');$app->instance('db',$resolver);
        $auth=\Mockery::mock(\Illuminate\Contracts\Auth\Factory::class);$auth->shouldReceive('id')->andReturn(7);$app->instance('auth',$auth);
        $this->old=Model::getConnectionResolver();Model::setConnectionResolver($resolver);
        Facade::clearResolvedInstances();Facade::setFacadeApplication($app);
        $this->db->rows['sales'][1]=['id'=>1,'refund_cash_session_id'=>9,'total'=>'200.00'];
        $this->db->rows['monedas'][1]=['id'=>1,'codigo'=>'NIO'];
        $this->db->rows['asientos_contables']=[1=>['id'=>1,'numero_asiento'=>'ING-00001','referencia_id'=>1,'modulo_origen'=>'ventas','estado'=>'contabilizado'],2=>['id'=>2,'numero_asiento'=>'REV-ING-00001','referencia_id'=>1,'modulo_origen'=>'ventas','estado'=>'contabilizado']];
        $this->shape([[3,'250.00','0.00'],[3,'0.00','50.00'],[4,'0.00','200.00']]);
        $this->payments([['pago','250.00'],['vuelto','50.00']]);
    }
    protected function tearDown():void
    {
        if($this->old){Model::setConnectionResolver($this->old);}else{Model::unsetConnectionResolver();}
        Facade::clearResolvedInstances();Facade::setFacadeApplication(null);\Illuminate\Container\Container::setInstance(null);
        \Mockery::close();
    }
    private function shape(array$lines):void
    {
        $this->db->rows['detalle_asientos']=[];
        foreach($lines as[$account,$d,$h])foreach([1,2]as$entry){$id=count($this->db->rows['detalle_asientos'])+1;$this->db->rows['detalle_asientos'][$id]=['id'=>$id,'asiento_id'=>$entry,'cuenta_id'=>$account,'moneda_id'=>1,'debe'=>$entry===1?$d:$h,'haber'=>$entry===1?$h:$d];}
    }
    private function payments(array$lines):void
    {
        $this->db->rows['pagos']=[];
        foreach($lines as$i=>[$kind,$amount])$this->db->rows['pagos'][$i+1]=['id'=>$i+1,'venta_id'=>1,'cash_session_id'=>9,'tipo'=>$kind,'metodo'=>'efectivo','moneda'=>'nio','monto'=>$amount,'valor_nio'=>$amount,'tasa'=>'1.000000'];
    }
    private function validate():int
    {
        return(new \ReflectionMethod(CashRefundService::class,'mirror'))->invoke(new CashRefundService,Venta::findOrFail(1),3,20000);
    }
    public static function positive():array{return['without change'=>['exact'],'cash with change'=>['change'],'multiple cash lines'=>['multiple']];}
    #[DataProvider('positive')]
    public function test_real_validator_accepts_exact_multiset_and_source_net_without_writes(string$mode):void
    {
        if($mode==='exact'){$this->shape([[3,'200.00','0.00'],[4,'0.00','200.00']]);$this->payments([['pago','200.00']]);}
        if($mode==='multiple'){$this->shape([[3,'100.00','0.00'],[3,'150.00','0.00'],[3,'0.00','50.00'],[4,'0.00','200.00']]);$this->payments([['pago','100.00'],['pago','150.00'],['vuelto','50.00']]);}
        $before=$this->db->rows;self::assertSame(2,$this->validate());self::assertSame($before,$this->db->rows);
    }
    public static function negatives():array{return array_map(fn($x)=>[$x],['missing','duplicate','amount','account','original account','currency','all foreign currency','reference','unbalanced','same net other vector','extra cash credit','payment net','wrong payment sale','wrong fund']);}
    #[DataProvider('negatives')]
    public function test_corrupt_vectors_or_sources_reject_without_changes(string$mode):void
    {
        // IDs: original/reverse cash receipt 1/2, cash change 3/4, income 5/6.
        switch($mode){
            case'missing':unset($this->db->rows['detalle_asientos'][4]);break;
            case'duplicate':$r=$this->db->rows['detalle_asientos'][2];$r['id']=7;$this->db->rows['detalle_asientos'][7]=$r;break;
            case'amount':$this->db->rows['detalle_asientos'][2]['haber']='251.00';$this->db->rows['detalle_asientos'][6]['debe']='201.00';break;
            case'account':$this->db->rows['detalle_asientos'][2]['cuenta_id']=5;break;
            case'original account':foreach($this->db->rows['detalle_asientos']as&$r)if($r['cuenta_id']===3)$r['cuenta_id']=5;unset($r);break;
            case'currency':$this->db->rows['detalle_asientos'][2]['moneda_id']=2;break;
            case'all foreign currency':foreach($this->db->rows['detalle_asientos']as&$r)$r['moneda_id']=2;unset($r);break;
            case'reference':$this->db->rows['asientos_contables'][2]['referencia_id']=2;break;
            case'unbalanced':$this->db->rows['detalle_asientos'][6]['debe']='199.00';break;
            case'same net other vector':unset($this->db->rows['detalle_asientos'][4]);$this->db->rows['detalle_asientos'][2]['haber']='200.00';break;
            case'extra cash credit':$this->db->rows['detalle_asientos'][7]=['id'=>7,'asiento_id'=>2,'cuenta_id'=>3,'moneda_id'=>1,'debe'=>'0.00','haber'=>'20.00'];$this->db->rows['detalle_asientos'][8]=['id'=>8,'asiento_id'=>2,'cuenta_id'=>6,'moneda_id'=>1,'debe'=>'20.00','haber'=>'0.00'];break;
            case'payment net':$this->db->rows['pagos'][2]['monto']=$this->db->rows['pagos'][2]['valor_nio']='40.00';break;
            case'wrong payment sale':$this->db->rows['pagos'][1]['venta_id']=2;break;
            case'wrong fund':$this->db->rows['pagos'][1]['cash_session_id']=10;break;
        }
        $before=$this->db->rows;try{$this->validate();self::fail('Invalid vector accepted');}catch(ContabilidadException$e){self::assertNotSame('',$e->getMessage());}self::assertSame($before,$this->db->rows);
    }
    public function test_real_cash_posting_and_real_reversal_preserve_the_250_50_vector():void
    {
        // Only summary/reference lookups and database aggregate are replaced; cash posting and mirror emitter are real.
        $this->db->rows['asientos_contables']=[];$this->db->rows['detalle_asientos']=[];
        $this->db->afterWrite=function(string$table){if($table==='asientos_contables')foreach($this->db->rows[$table]as&$r)$r['estado']??='contabilizado';};
        $sale=Venta::findOrFail(1);$sale->setRelation('pagos',Pago::where('venta_id',1)->get());$sale->created_at='2026-12-04';
        $service=new ReferenceAccountingDouble;$this->db->beginTransaction();$service->contabilizarVenta($sale);$service->reversarVenta($sale,'Synthetic test');$this->db->commit();
        self::assertCount(2,$this->db->rows['asientos_contables']);self::assertCount(6,$this->db->rows['detalle_asientos']);
        $before=$this->db->rows;self::assertSame(2,$this->validate());self::assertSame($before,$this->db->rows);
    }
}

final class ReferenceAccountingDouble extends ContabilidadService
{
    protected function resolverPeriodo($date):object{return(object)['id'=>1];}
    protected function getMonedaBaseId():int{return 1;}
    protected function getCuentaIdByCodigo(string$code):int{return match($code){'1.1.1'=>3,'4.4'=>4,default=>throw new \LogicException('Unexpected account')};}
    protected function desgloseIngresoVenta($sale,float$tasa):array{return['servicios_bruto'=>0,'productos_bruto'=>200,'descuento_servicios'=>0,'descuento_productos'=>0,'costo_insumos'=>0,'costo_mercaderia'=>0];}
    public function validarCuadre($id,?int$originalId=null)
    {
        $d=0;$h=0;foreach(\App\Models\DetalleAsiento::where('asiento_id',$id)->get()as$l){$d+=M::cents($l->getRawOriginal('debe'));$h+=M::cents($l->getRawOriginal('haber'));}
        if($d!==$h)throw new ContabilidadException('Unbalanced fixture');
    }
}
