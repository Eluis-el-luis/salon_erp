<?php

namespace Tests\Isolated\H04F1c;

use App\Contracts\{CashRefundAuthorization, UnitInventoryAuthorization};
use App\Exceptions\ContabilidadException;
use App\Models\{AsientoContable, CashRefund, DetalleAsiento, SesionCaja, Venta};
use App\Services\{CashRefundFunds, CashRefundGate, CashRefundService, ContabilidadService, FondosService, InventarioService, UnitInventoryService};
use App\Support\CashRefundMath as M;
use Illuminate\Config\Repository;
use Illuminate\Database\{Connection, ConnectionResolver};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\{ArrayLoader, Translator};
use Illuminate\Validation\{Factory, ValidationException};
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\UnitInventoryMemory;

/** Real F1c and F1b logic; persistence, locks, transactions and mirror emitter are doubles. */
final class CashRefundTest extends TestCase
{
    private UnitInventoryMemory $db;
    private $oldResolver;
    protected function setUp(): void
    {
        self::assertSame([], \PDO::getAvailableDrivers());
        $app = new Application(dirname(__DIR__, 3)); $app->instance('env', 'testing');
        $app->instance('config', new Repository(['salon' => ['unit_inventory' => ['enabled' => true], 'cash_refund' => ['enabled' => true], 'inventory_fractional_v2' => false,
            'shared_services' => ['enabled' => false, 'sql_verified' => false], 'seguridad' => ['roles_supervisor' => ['alvaro']]]]));
        Facade::clearResolvedInstances(); Facade::setFacadeApplication($app);
        $this->db = new UnitInventoryMemory;
        foreach (['cash_sessions','cash_refunds','cash_refund_payments'] as $t) $this->db->rows[$t] = [];
        $resolver = new class(['isolated' => $this->db]) extends ConnectionResolver { public function __call($m, $a) { return $this->connection()->$m(...$a); } };
        $resolver->setDefaultConnection('isolated'); $app->instance('db', $resolver); $this->oldResolver = Model::getConnectionResolver(); Model::setConnectionResolver($resolver);
        $auth = Mockery::mock(\Illuminate\Contracts\Auth\Factory::class); $auth->shouldReceive('id')->andReturn(7); $auth->shouldReceive('user')->andReturn((object) ['id'=>7,'role'=>'admin']);$app->instance('auth',$auth);$app->instance(\Illuminate\Contracts\Auth\Factory::class,$auth);
        $validator = new Factory(new Translator(new ArrayLoader,'es'));$app->instance('validator',$validator);$app->instance(\Illuminate\Contracts\Validation\Factory::class,$validator);
        $app->instance(UnitInventoryAuthorization::class,new class implements UnitInventoryAuthorization {public function assertFor(Connection$c):void{if(!$c instanceof UnitInventoryMemory)throw new \LogicException('Memory only');}});
        $app->instance(CashRefundAuthorization::class,new class implements CashRefundAuthorization {
            public function assertFor(Connection$c):void{if(!$c instanceof UnitInventoryMemory)throw new \LogicException('Memory only');}
            public function assertFund(Connection$c,SesionCaja$s):void{$this->assertFor($c);if((int)$s->id!==9)throw new ContabilidadException('Fund not authorized by isolated provider');}
        });
        $app->scoped(CashRefundService::class);$app->instance(ContabilidadService::class,new RefundMirrorDouble);
        \Carbon\Carbon::setTestNow('2026-12-04 18:00:00');
        $this->db->rows['users']=[7=>['id'=>7,'role'=>'admin','is_active'=>true],70=>['id'=>70,'role'=>'alvaro','is_active'=>true]];
        $this->db->rows['cash_sessions'][9]=['id'=>9,'user_id'=>7,'estado'=>'abierta','monto_apertura'=>'0.00','cash_refund_version'=>1,'fund_evidence'=>json_encode(['version'=>1,'mode'=>'synthetic','reference'=>'FUND-TEST','confirmed'=>true])];
        $this->db->rows['sales'][1]=['id'=>1,'cashier_id'=>7,'status'=>'pagada','currency'=>'nio','unit_inventory_version'=>1,'cash_refund_version'=>1,'refund_cash_session_id'=>9,'unit_return_evidence'=>null,'appointment_id'=>null,'total'=>'200.00'];
        $this->db->rows['sale_details'][1]=['id'=>1,'sale_id'=>1,'item_id'=>30,'service_id'=>null,'stylist_id'=>null,'quantity'=>2,'unit_price'=>'100.00'];
        $this->db->rows['items'][30]=['id'=>30,'type'=>'producto_venta','is_fractionable'=>false,'inventory_representation_version'=>null,'existencia_actual'=>3,'current_volume'=>'0.00','costo_promedio'=>'20.000000','deleted_at'=>null,'stock_min'=>0];
        $this->db->rows['lotes'][10]=['id'=>10,'item_id'=>30,'cantidad_entrada'=>'5.0000','cantidad_disponible'=>'3.0000','costo_unitario'=>'20.000000','fecha_entrada'=>'2026-12-04','inventory_representation_version'=>null];
        $this->db->rows['stock_ledger_entries'][1]=['id'=>1,'item_id'=>30,'referencia_tipo'=>'venta','referencia_id'=>1,'origen'=>'venta','movimiento'=>'salida','cantidad'=>'-2.0000','valor'=>'-40.00','volumen'=>null,'saldo_volumen'=>null,'saldo_cantidad'=>'3.0000','saldo_valor'=>'60.00','costo_unitario'=>'20.000000','costo_promedio'=>'20.000000','inventory_representation_version'=>null];
        $this->db->rows['stock_unit_movements'][1]=['id'=>1,'stock_ledger_entry_id'=>1,'sale_id'=>1,'sale_detail_id'=>1,'item_id'=>30,'quantity_delta'=>-2,'value_delta'=>'-40.00','inventory_account_id'=>1,'reverses_movement_id'=>null];
        $this->db->rows['stock_unit_lot_allocations'][1]=['id'=>1,'unit_movement_id'=>1,'sale_id'=>1,'sale_detail_id'=>1,'item_id'=>30,'lote_id'=>10,'units_delta'=>-2,'units_before'=>5,'units_after'=>3,'value_delta'=>'-40.00','reverses_allocation_id'=>null];
        foreach ([1=>['pago','250.00'],2=>['vuelto','50.00']] as $id=>[$kind,$value])$this->db->rows['pagos'][$id]=['id'=>$id,'venta_id'=>1,'cash_session_id'=>9,'tipo'=>$kind,'metodo'=>'efectivo','moneda'=>'nio','monto'=>$value,'valor_nio'=>$value,'tasa'=>'1.000000'];
        foreach ([1=>'1.1.4',2=>'5.1',3=>'1.1.1',4=>'4.4'] as $id=>$code)$this->db->rows['cuentas_contables'][$id]=['id'=>$id,'codigo'=>$code,'activa'=>1,'permite_movimiento'=>1];$this->db->rows['monedas'][1]=['id'=>1,'codigo'=>'NIO'];
        $this->db->rows['asientos_contables']=[1=>['id'=>1,'numero_asiento'=>'ING-00001','referencia_id'=>1,'modulo_origen'=>'ventas','estado'=>'contabilizado'],2=>['id'=>2,'numero_asiento'=>'CMV-00001','referencia_id'=>1,'modulo_origen'=>'inventario','estado'=>'contabilizado']];
        foreach ([[1,3,'200.00','0.00'],[1,4,'0.00','200.00'],[2,2,'40.00','0.00'],[2,1,'0.00','40.00']]as$i=>[$journal,$account,$d,$h])$this->db->rows['detalle_asientos'][$i+1]=['id'=>$i+1,'asiento_id'=>$journal,'cuenta_id'=>$account,'moneda_id'=>1,'debe'=>$d,'haber'=>$h];
    }
    protected function tearDown():void
    {
        $this->db->afterWrite=null;while($this->db->transactionLevel()>0)$this->db->rollBack();
        if($this->oldResolver)Model::setConnectionResolver($this->oldResolver);else Model::unsetConnectionResolver();
        \Carbon\Carbon::setTestNow();Mockery::close();Facade::clearResolvedInstances();Facade::setFacadeApplication(null);\Illuminate\Container\Container::setInstance(null);
    }
    private function request(array $extra=[]):Request{return Request::create('/ventas/1/anular','POST',array_replace(['cash_refund_version'=>1,'refund_operation_id'=>'de305d54-75b4-431b-adb2-eb6b9e546014','refund_reference'=>'REFUND-TEST','refund_recipient'=>'Synthetic customer receipt','refund_mode'=>'synthetic','refund_confirmed'=>true,'motivo'=>'Synthetic complete return','unit_return_version'=>1,'inventory_intent'=>'devolucion_completa','verification_reference'=>'RETURN-TEST','verification_description'=>'Full physical reception, synthetic test','verified_on'=>'2026-12-04','verification_confirmed'=>true],$extra));}
    private function runRefund(?Request $request=null):CashRefund
    {
        $this->db->beginTransaction();try{$r=app(CashRefundService::class)->annul(1,$request??$this->request(),70);$this->db->commit();return$r;}catch(\Throwable$e){$this->db->rollBack();throw$e;}
    }
    private function balance():int{$this->db->beginTransaction();try{return app(CashRefundFunds::class)->position(SesionCaja::findOrFail(9))['cents'];}finally{$this->db->rollBack();}}
    public function test_complete_cash_refund_links_original_book_and_one_mirror_without_double_count():void
    {
        self::assertSame(20000,$this->balance());$payments=$this->db->rows['pagos'];$receipt=$this->runRefund();
        self::assertSame('recorded',$receipt->state);self::assertSame('200.00',$receipt->getRawOriginal('amount'));self::assertSame('-200.00',$receipt->getRawOriginal('fund_delta'));self::assertSame(0,$this->balance());
        self::assertSame($payments,$this->db->rows['pagos']);self::assertCount(1,$this->db->rows['cash_refunds']);self::assertCount(2,$this->db->rows['cash_refund_payments']);self::assertCount(4,$this->db->rows['asientos_contables']);
        self::assertSame('anulada',$this->db->rows['sales'][1]['status']);self::assertSame(5,$this->db->rows['items'][30]['existencia_actual']);
        $e=json_decode($this->db->rows['sales'][1]['unit_return_evidence'],true);self::assertTrue($e['refund_disbursed']);self::assertFalse($e['refund']['business_verified']);self::assertSame('synthetic',$receipt->delivery_evidence['mode']);
    }
    public function test_identical_retry_returns_same_receipt_and_does_not_write_or_consume_funds_again():void
    {
        $r=$this->runRefund();$before=$this->db->rows;$again=$this->runRefund();self::assertSame($r->id,$again->id);self::assertSame($before,$this->db->rows);
    }
    public function test_conflicting_identity_cannot_make_a_second_exit():void
    {
        $this->runRefund();$before=$this->db->rows;
        foreach([['refund_operation_id'=>'de305d54-75b4-431b-adb2-eb6b9e546015'],['refund_reference'=>'DIFFERENT-INTENT']]as$change){try{$this->runRefund($this->request($change));self::fail('Second exit');}catch(ContabilidadException$e){self::assertStringContainsString('conflictiva',$e->getMessage());}self::assertSame($before,$this->db->rows);}
    }
    public static function invalid():array{return [
        'closed'=>['closed'],'incompatible session'=>['session'],'USD'=>['usd'],'mixed method'=>['card'],'missing payment'=>['missing'],'incompatible mirror'=>['mirror'],
        'insufficient cash'=>['insufficient'],'missing fund proof'=>['proof'],'legacy'=>['legacy'],'paid commission'=>['commission'],'no supervisor'=>['supervisor'],
        'fractional product'=>['fractional'],'service'=>['service']];}
    #[DataProvider('invalid')]
    public function test_invalid_contract_rolls_back_every_change(string $case):void
    {
        switch($case){
            case'closed':$this->db->rows['cash_sessions'][9]['estado']='cerrada';break;
            case'session':$this->db->rows['pagos'][1]['cash_session_id']=10;break;
            case'usd':$this->db->rows['pagos'][1]['moneda']='usd';break;
            case'card':$this->db->rows['pagos'][1]['metodo']='tarjeta';break;
            case'missing':$this->db->rows['pagos']=[];break;
            case'mirror':app()->instance(ContabilidadService::class,new RefundMirrorDouble(true));break;
            case'insufficient':app()->instance(CashRefundFunds::class,new class extends CashRefundFunds {public function position(SesionCaja $session):array{return ['cents'=>10000];}});break; // Explicit insufficient-availability boundary double, no fabricated source row.
            case'proof':$this->db->rows['cash_sessions'][9]['fund_evidence']=null;break;
            case'legacy':$this->db->rows['sales'][1]['cash_refund_version']=null;break;
            case'commission':$this->db->rows['comisiones_generadas'][1]=['id'=>1,'venta_id'=>1,'estado'=>'pagada'];break;
            case'supervisor':$this->db->rows['users'][70]['role']='recepcion';break;
            case'fractional':$this->db->rows['items'][30]['is_fractionable']=true;break;
            case'service':$this->db->rows['items'][30]['type']='servicio';break;
        }
        $before=$this->db->rows;try{$this->runRefund();self::fail('Accepted invalid '.$case);}catch(ContabilidadException){self::assertSame($before,$this->db->rows);}self::assertSame(0,$this->db->transactionLevel());
    }
    public static function failpoints():array{return [['stock_unit_lot_allocations'],['cash_refunds'],['cash_exit']];}
    #[DataProvider('failpoints')]
    public function test_sentinel_after_joint_writes_rolls_back_physical_accounting_receipt_and_fund(string $point):void
    {
        $before=$this->db->rows;$hit=false;$this->db->afterWrite=function($table,$db)use($point,&$hit):void{
            $row=$db->rows['cash_refunds']?end($db->rows['cash_refunds']):null;
            if(($point===$table)||($point==='cash_exit'&&$table==='cash_refunds'&&$row['state']==='recorded')){$hit=true;self::assertGreaterThan(0,$db->transactionLevel());throw new \RuntimeException('sentinel');}
        };
        try{$this->runRefund();self::fail('Sentinel not hit');}catch(\RuntimeException$e){self::assertSame('sentinel',$e->getMessage());}self::assertTrue($hit);self::assertSame($before,$this->db->rows);self::assertSame(0,$this->db->transactionLevel());
    }
    public function test_direct_f1b_call_cannot_omit_required_cash_refund():void
    {
        $this->db->beginTransaction();$before=$this->db->rows;try{app(UnitInventoryService::class)->annul(Venta::findOrFail(1),$this->request(),70);self::fail('Bypass');}catch(ContabilidadException$e){self::assertStringContainsString('atómicos',$e->getMessage());}self::assertSame($before,$this->db->rows);$this->db->rollBack();
    }
    public function test_legacy_containment_and_foreign_fund_writers_stay_closed():void
    {
        $this->db->beginTransaction();$before=$this->db->rows;
        try{app(InventarioService::class)->revertirPorVenta(Venta::findOrFail(1));self::fail('F1a bypass');}catch(ContabilidadException){}self::assertSame($before,$this->db->rows);
        try{app(FondosService::class)->efectivoNioDisponible(SesionCaja::findOrFail(9));self::fail('Legacy fund writer');}catch(ContabilidadException$e){self::assertStringContainsString('exclusivo',$e->getMessage());}$this->db->rollBack();
    }
    public function test_closed_capability_and_missing_typed_provider_block_without_effects():void
    {
        $before=$this->db->rows;config(['salon.cash_refund.enabled'=>false]);try{$this->runRefund();self::fail();}catch(ContabilidadException){}self::assertSame($before,$this->db->rows);
        config(['salon.cash_refund.enabled'=>true]);app()->forgetInstance(CashRefundAuthorization::class);try{$this->runRefund();self::fail();}catch(ContabilidadException){}self::assertSame($before,$this->db->rows);
    }
    public function test_incomplete_delivery_or_client_amount_rejected():void
    {
        foreach([['refund_confirmed'=>false],['refund_amount'=>'999.00'],['refund_mode'=>'business'],['verification_reference'=>'']]as$change){$before=$this->db->rows;try{$this->runRefund($this->request($change));self::fail();}catch(ValidationException){}self::assertSame($before,$this->db->rows);}
    }
    public function test_no_transaction_and_non_testing_environment_are_rejected():void
    {
        try{app(CashRefundGate::class)->assertAvailable();self::fail();}catch(ContabilidadException){}
        app()->instance('env','production');try{$this->runRefund();self::fail();}catch(ContabilidadException){}self::assertSame(0,$this->db->transactionLevel());
    }
    public function test_external_V2_or_shared_capabilities_cannot_be_combined():void
    {
        foreach(['salon.inventory_fractional_v2','salon.shared_services.enabled','salon.shared_services.sql_verified']as$key){config([$key=>true]);$before=$this->db->rows;try{$this->runRefund();self::fail();}catch(ContabilidadException){}self::assertSame($before,$this->db->rows);config([$key=>false]);}
    }
    public function test_prospective_creation_keeps_a_server_selected_session_and_rejects_old_documents():void
    {
        $this->db->beginTransaction();$request=Request::create('/ventas','POST',['cash_refund_version'=>1,'refund_cash_session_id'=>9,'unit_inventory_version'=>1,'action'=>'pagar']);
        $session=app(CashRefundService::class)->prepareCreation($request);self::assertSame(9,$session->id);
        $sale=Venta::findOrFail(1);try{app(CashRefundService::class)->markNew($sale,$session);self::fail('Historical conversion');}catch(ContabilidadException){}
        $new=Venta::create(['cashier_id'=>7,'status'=>'pagada','currency'=>'nio','total'=>'200.00']);$new->forceFill(['unit_inventory_version'=>1])->save();app(CashRefundService::class)->markNew($new,$session);self::assertSame(1,$new->getRawOriginal('cash_refund_version'));$this->db->rollBack();
    }
    public function test_cash_book_handles_change_and_cents_without_binary_rounding():void
    {
        self::assertSame(0,M::available(0,[25000,-5000],[-20000]));self::assertSame(123,M::available(123,[1001,-1],[-1000]));
        self::assertSame(101,M::cents('1.01'));$this->expectException(ContabilidadException::class);M::cents('1.001');
    }
    public function test_fund_mutex_precedes_sale_payment_and_inventory_locks():void
    {
        $this->runRefund();$trace=array_column($this->db->trace,0);$find=static function(string$part)use($trace):int{foreach($trace as$i=>$sql)if(str_contains($sql,$part)&&str_contains($sql,'for update'))return$i;throw new \RuntimeException('Missing lock '.$part);};
        self::assertLessThan($find('from `sales`'),$find('from `cash_sessions`'));self::assertLessThan($find('from `items`'),$find('from `cash_sessions`'));
    }
}

final class RefundMirrorDouble extends ContabilidadService
{
    public function __construct(private bool $bad=false){}
    public function cuentaIdPorCodigo(string $codigo):int{return 3;}
    public function reversarVenta($venta,string $motivo,bool $conservarCostos=false):int
    {
        $originals=AsientoContable::where('referencia_id',$venta->id)->orderBy('id')->get();
        foreach($originals as$o){$r=AsientoContable::create(['numero_asiento'=>'REV-'.$o->numero_asiento,'referencia_id'=>$venta->id,'modulo_origen'=>'ventas','estado'=>'contabilizado']);
            foreach(DetalleAsiento::where('asiento_id',$o->id)->orderBy('id')->get()as$l)DetalleAsiento::create(['asiento_id'=>$r->id,'cuenta_id'=>$this->bad&&(int)$l->cuenta_id===3?99:$l->cuenta_id,'moneda_id'=>$l->moneda_id,'debe'=>$l->getRawOriginal('haber'),'haber'=>$l->getRawOriginal('debe')]);}
        return $originals->count();
    }
}
