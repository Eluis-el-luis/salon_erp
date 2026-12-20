<?php

namespace Tests\Isolated\H04F1b;

use App\Contracts\UnitInventoryAuthorization;
use App\Exceptions\ContabilidadException;
use App\Http\Controllers\VentaController;
use App\Models\{Articulo, AsientoContable, DetalleAsiento, DetalleVenta, FacturaCompra, StockLedger, Venta};
use App\Services\{CompraService, ContabilidadService, InventarioService, NotificationService, UnitInventoryGate, UnitInventoryService};
use App\Support\{InventoryDecimal as D, UnitInventoryMath as M};
use Illuminate\Cache\{ArrayStore, RateLimiter, Repository as CacheRepository};
use Illuminate\Config\Repository;
use Illuminate\Database\{Connection, ConnectionResolver};
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Application;
use Illuminate\Hashing\BcryptHasher;
use Illuminate\Http\{RedirectResponse, Request};
use Illuminate\Session\{ArraySessionHandler, Store};
use Illuminate\Support\Facades\Facade;
use Illuminate\Translation\{ArrayLoader, Translator};
use Illuminate\Validation\{Factory, ValidationException};
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Support\UnitInventoryMemory;

/** Persistencia/locks y emisor de espejos son dobles explícitos; cero PDO/SQL. */
final class UnitInventoryTest extends TestCase
{
    private UnitInventoryMemory $db;
    private Application $app;
    private $previousResolver;
    private Store $session;

    protected function setUp(): void
    {
        self::assertSame([], \PDO::getAvailableDrivers());
        $this->app = new Application(dirname(__DIR__, 3)); $this->app->instance('env', 'testing');
        $this->app->instance('config', new Repository(['cuentas' => require dirname(__DIR__, 3).'/config/cuentas.php', 'salon' => ['inventory_fractional_v2' => false, 'unit_inventory' => ['enabled' => true],
            'shared_services' => ['enabled' => false, 'sql_verified' => false], 'seguridad' => ['roles_supervisor' => ['alvaro']]]]));
        Facade::clearResolvedInstances(); Facade::setFacadeApplication($this->app);
        $this->db = new UnitInventoryMemory;
        $resolver = new class(['isolated' => $this->db]) extends ConnectionResolver {
            public function __call($method, $args) { return $this->connection()->$method(...$args); }
        };
        $resolver->setDefaultConnection('isolated'); $this->app->instance('db', $resolver);
        $this->previousResolver = Model::getConnectionResolver(); Model::setConnectionResolver($resolver);
        $this->app->instance(UnitInventoryAuthorization::class, new class implements UnitInventoryAuthorization {
            public function assertFor(Connection $connection): void { if (! $connection instanceof UnitInventoryMemory) throw new \LogicException('Solo memoria, nunca permiso SQL.'); }
        });
        $auth = Mockery::mock(\Illuminate\Contracts\Auth\Factory::class);
        $auth->shouldReceive('id')->andReturn(7); $auth->shouldReceive('user')->andReturn((object) ['id' => 7, 'role' => 'alvaro']);
        $this->app->instance('auth', $auth); $this->app->instance(\Illuminate\Contracts\Auth\Factory::class, $auth);
        $hash = new BcryptHasher(['rounds' => 4]); $this->app->instance('hash', $hash);
        $this->app->instance(RateLimiter::class, new RateLimiter(new CacheRepository(new ArrayStore)));
        $this->db->rows['users'] = [7 => ['id' => 7, 'role' => 'alvaro', 'is_active' => true, 'pin_seguridad' => null],
            70 => ['id' => 70, 'role' => 'alvaro', 'is_active' => true, 'pin_seguridad' => $hash->make('4321')]];
        $validator = new Factory(new Translator(new ArrayLoader, 'es'));
        $this->app->instance('validator', $validator);
        $this->app->instance(\Illuminate\Contracts\Validation\Factory::class, $validator);
        (new \Illuminate\Foundation\Providers\FoundationServiceProvider($this->app))->registerRequestValidation();
        $log = Mockery::mock(); $log->shouldReceive('info')->zeroOrMoreTimes(); $log->shouldNotReceive('error'); $this->app->instance('log', $log);
        $this->session = new Store('f1b-memory', new ArraySessionHandler(120));
        $redirect = Mockery::mock(\Illuminate\Routing\Redirector::class);
        $redirect->shouldReceive('back')->andReturnUsing(function () { $r = new RedirectResponse('/ventas'); $r->setSession($this->session); return $r; });
        $this->app->instance('redirect', $redirect);
        $this->app->instance(ContabilidadService::class, new UnitMirrorDouble);
        \Carbon\Carbon::setTestNow('2026-12-03 18:00:00');
        foreach ([1 => '1.1.4', 2 => '5.1', 3 => '1.1.1', 4 => '4.4', 5 => '2.1.1'] as $id => $code) $this->db->rows['cuentas_contables'][$id] = ['id' => $id, 'codigo' => $code, 'activa' => 1, 'permite_movimiento' => 1];
        $this->db->rows['monedas'][1] = ['id' => 1, 'codigo' => 'NIO'];
        $this->db->rows['items'][30] = ['id' => 30, 'producto' => 'Synthetic ordinary product', 'type' => 'producto_venta', 'existencia_actual' => 0,
            'costo_promedio' => '0.000000', 'current_volume' => '0.00', 'is_fractionable' => false, 'inventory_representation_version' => null, 'deleted_at' => null, 'stock_min' => 0];
        $this->db->rows['sales'][8] = ['id' => 8, 'status' => 'pagada']; // Documento ajeno no visitado.
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        $this->db->afterWrite = null;
        while ($this->db->transactionLevel() > 0) $this->db->rollBack();
        \Carbon\Carbon::setTestNow();
        if ($this->previousResolver) Model::setConnectionResolver($this->previousResolver); else Model::unsetConnectionResolver();
        Mockery::close(); Facade::clearResolvedInstances(); Facade::setFacadeApplication(null); \Illuminate\Container\Container::setInstance(null);
    }

    private function purchase(int $quantity, string $cost): void
    {
        $invoice = new FacturaCompra; $invoice->setRawAttributes(['id' => 100 + count($this->db->rows['lotes']), 'fecha_factura' => '2026-12-03']);
        $line = new class extends Model {}; $line->setRawAttributes(['id' => $invoice->id, 'valor_neto' => D::text(D::ratio($quantity, D::scaled($cost, 6, 999999999999999), 10000))], true);
        // Método real de ingreso físico/ledger, no registrarFactura ni contabilización de compra.
        $method = new \ReflectionMethod(CompraService::class, 'ingresarStock');
        $method->invoke(new CompraService, Articulo::findOrFail(30), ['cantidad' => $quantity, 'costo_unitario_final' => $cost, 'lote' => 'L'.$invoice->id, 'fecha_vencimiento' => null], $line, $invoice, 7);
        // Proyección contable de compra explícitamente simulada, sin invocar su emisor.
        $header = AsientoContable::create(['numero_asiento' => 'COM-'.$invoice->id, 'modulo_origen' => 'compras', 'referencia_id' => $invoice->id, 'estado' => 'contabilizado', 'fecha' => now()]);
        DetalleAsiento::create(['asiento_id' => $header->id, 'cuenta_id' => 1, 'moneda_id' => 1, 'debe' => $line->getRawOriginal('valor_neto'), 'haber' => '0.00']);
        DetalleAsiento::create(['asiento_id' => $header->id, 'cuenta_id' => 5, 'moneda_id' => 1, 'debe' => '0.00', 'haber' => $line->getRawOriginal('valor_neto')]);
    }

    private function sale(array $quantities = [2]): Venta
    {
        $sale = Venta::create(['cashier_id' => 7, 'status' => 'pagada', 'currency' => 'nio', 'appointment_id' => null, 'total' => D::text(array_sum($quantities) * 10000)]);
        app(UnitInventoryService::class)->markNew($sale);
        foreach ($quantities as $q) DetalleVenta::create(['sale_id' => $sale->id, 'item_id' => 30, 'service_id' => null, 'stylist_id' => null, 'quantity' => $q, 'unit_price' => '100.00']);
        $sale->load('detalles'); return $sale;
    }

    private function originals(Venta $sale): void
    {
        $cost = 0;
        foreach ($this->db->rows['stock_unit_movements'] as $row) if ($row['sale_id'] === $sale->id) $cost -= D::signed($row['value_delta']);
        $total = D::signed($sale->getRawOriginal('total'));
        $this->db->rows['pagos'][$sale->id] = ['id' => $sale->id, 'venta_id' => $sale->id, 'tipo' => 'pago', 'moneda' => 'nio', 'metodo' => 'efectivo', 'valor_nio' => D::text($total)];
        foreach (['ING' => [[3, $total, 0], [4, 0, $total]], 'CMV' => [[2, $cost, 0], [1, 0, $cost]]] as $prefix => $lines) {
            $header = AsientoContable::create(['numero_asiento' => $prefix.'-'.str_pad((string) $sale->id, 5, '0', STR_PAD_LEFT), 'modulo_origen' => $prefix === 'ING' ? 'ventas' : 'inventario',
                'referencia_id' => $sale->id, 'estado' => 'contabilizado', 'fecha' => now(), 'periodo_id' => 1]);
            foreach ($lines as [$account, $debit, $credit]) DetalleAsiento::create(['asiento_id' => $header->id, 'cuenta_id' => $account, 'moneda_id' => 1, 'debe' => D::text($debit), 'haber' => D::text($credit)]);
        }
    }

    private function request(array $replace = []): Request
    {
        return Request::create('/ventas/9/anular', 'POST', array_replace(['motivo' => 'Recepción física sintética completa', 'pin_supervisor' => '4321', 'unit_return_version' => 1,
            'inventory_intent' => 'devolucion_completa', 'verification_reference' => 'ACTA-UNIT-TEST', 'verification_description' => 'Recepción de unidades de los lotes originales declarada solo en prueba',
            'verified_on' => '2026-12-03', 'verification_confirmed' => '1'], $replace));
    }

    private function prepareReturn(): Venta
    {
        $this->purchase(5, '20.000000'); $sale = $this->sale(); (new InventarioService)->descontarPorVenta($sale); $this->originals($sale); return $sale;
    }

    public function test_W11_equivalent_returns_to_original_lot_and_exact_value_through_real_controller(): void
    {
        $sale = $this->prepareReturn(); $this->purchase(5, '50.000000');
        $before = $this->db->rows; $source = array_values($before['stock_unit_movements'])[0];
        self::assertSame('38.750000', Articulo::findOrFail(30)->getRawOriginal('costo_promedio'));
        $this->db->commit(); // El controlador es dueño de su propia transacción simulada.
        $response = (new VentaController(Mockery::mock(NotificationService::class)))->anular($this->request(), $sale->id);
        self::assertSame(302, $response->getStatusCode()); self::assertTrue($this->session->has('success'));
        self::assertSame('anulada', Venta::findOrFail($sale->id)->status);
        $last = StockLedger::orderByDesc('id')->first();
        self::assertSame('40.00', $last->getRawOriginal('valor')); self::assertSame('350.00', $last->getRawOriginal('saldo_valor'));
        self::assertSame('35.000000', Articulo::findOrFail(30)->getRawOriginal('costo_promedio'));
        self::assertSame([5, 5], array_map(fn ($q) => M::units($q), array_values(array_column($this->db->rows['lotes'], 'cantidad_disponible'))));
        $inverse = array_values($this->db->rows['stock_unit_movements'])[1]; self::assertSame($source['id'], $inverse['reverses_movement_id']);
        foreach ($before['stock_ledger_entries'] as $id => $row) self::assertSame($row, $this->db->rows['stock_ledger_entries'][$id]);
        foreach ($before['asientos_contables'] as $id => $row) self::assertSame($row, $this->db->rows['asientos_contables'][$id]);
        $evidence = Venta::findOrFail($sale->id)->unit_return_evidence;
        self::assertSame(70, $evidence['supervisor_id']); self::assertFalse($evidence['refund_disbursed']);
        self::assertSame($before['pagos'], $this->db->rows['pagos']); self::assertSame($before['sales'][8], $this->db->rows['sales'][8]);
        self::assertSame(0, $this->db->transactionLevel());
        $inventoryGL = 0;
        foreach ($this->db->rows['detalle_asientos'] as $line) if ($line['cuenta_id'] === 1) $inventoryGL += D::signed($line['debe']) - D::signed($line['haber']);
        self::assertSame(35000, $inventoryGL);
        self::assertSame(0, D::signed($last->getRawOriginal('saldo_valor')) - $inventoryGL);
    }

    public function test_single_lot_and_multiple_lines_have_complete_independent_sources(): void
    {
        $this->purchase(5, '20.000000'); $sale = $this->sale([1, 2]);
        (new InventarioService)->descontarPorVenta($sale); $this->originals($sale);
        self::assertCount(2, $this->db->rows['stock_unit_movements']);
        app(UnitInventoryService::class)->annul($sale, $this->request(), 70);
        self::assertSame(5, Articulo::findOrFail(30)->existencia_actual);
        self::assertCount(4, $this->db->rows['stock_unit_movements']); self::assertCount(4, $this->db->rows['stock_unit_lot_allocations']);
        self::assertSame('100.00', StockLedger::orderByDesc('id')->first()->getRawOriginal('saldo_valor'));
    }

    public function test_multi_lot_physical_allocation_and_periodic_average_preserve_centavos(): void
    {
        $this->purchase(1, '0.010000'); $this->purchase(2, '0.010000');
        $sale = $this->sale([3]); (new InventarioService)->descontarPorVenta($sale); $this->originals($sale);
        $allocations = array_values($this->db->rows['stock_unit_lot_allocations']);
        self::assertSame([-1, -2], array_column($allocations, 'units_delta'));
        self::assertSame(['-0.01', '-0.02'], array_column($allocations, 'value_delta'));
        app(UnitInventoryService::class)->annul($sale, $this->request(), 70);
        self::assertSame([1, 2], array_values(array_column($this->db->rows['lotes'], 'cantidad_disponible')));
        self::assertSame('0.03', StockLedger::orderByDesc('id')->first()->getRawOriginal('saldo_valor'));
    }

    public function test_periodic_average_and_real_purchase_hook_after_return(): void
    {
        $this->purchase(3, '0.010000'); $this->purchase(2, '0.020000');
        $sale = $this->sale([1]); (new InventarioService)->descontarPorVenta($sale); $this->originals($sale);
        app(UnitInventoryService::class)->annul($sale, $this->request(), 70);
        $this->purchase(2, '0.030000');
        $last = StockLedger::orderByDesc('id')->first();
        self::assertSame('0.13', D::text(D::signed($last->getRawOriginal('saldo_valor'))));
        self::assertSame('0.018571', D::text(D::scaled(Articulo::findOrFail(30)->getRawOriginal('costo_promedio'), 6), 6));
        self::assertSame('0.018571', D::text(D::scaled($last->getRawOriginal('costo_promedio'), 6), 6));
    }

    public function test_second_return_and_uncertain_commit_retry_reject_without_changes(): void
    {
        $sale = $this->prepareReturn(); app(UnitInventoryService::class)->annul($sale, $this->request(), 70);
        $before = $this->db->rows;
        try { app(UnitInventoryService::class)->annul($sale, $this->request(), 70); self::fail('Duplicó retorno.'); }
        catch (ContabilidadException $e) { self::assertStringContainsString('ya anulada', $e->getMessage()); }
        self::assertSame($before, $this->db->rows);
    }

    public static function corruptions(): array { return [['no_source'], ['no_allocation'], ['quantity'], ['value'], ['wrong_lot'], ['original_CMV'], ['prior_inverse']]; }
    #[DataProvider('corruptions')]
    public function test_inconsistent_origin_rejects_before_new_writes(string $mode): void
    {
        $sale = $this->prepareReturn();
        if ($mode === 'no_source') $this->db->rows['stock_unit_movements'] = [];
        if ($mode === 'no_allocation') $this->db->rows['stock_unit_lot_allocations'] = [];
        if ($mode === 'quantity') $this->db->rows['stock_unit_lot_allocations'][1]['units_delta'] = -1;
        if ($mode === 'value') $this->db->rows['stock_unit_lot_allocations'][1]['value_delta'] = '-39.99';
        if ($mode === 'wrong_lot') $this->db->rows['stock_unit_lot_allocations'][1]['lote_id'] = 999;
        if ($mode === 'original_CMV') foreach ($this->db->rows['detalle_asientos'] as &$line) { if ($line['cuenta_id'] === 2) $line['debe'] = '39.99'; } unset($line);
        if ($mode === 'prior_inverse') $this->db->rows['stock_unit_lot_allocations'][2] = array_replace($this->db->rows['stock_unit_lot_allocations'][1], ['id' => 2, 'reverses_allocation_id' => 1]);
        $before = $this->db->rows; $traceCount = count($this->db->trace);
        try { app(UnitInventoryService::class)->annul($sale, $this->request(), 70); self::fail('Aceptó historia incompatible.'); } catch (ContabilidadException) {}
        self::assertSame($before, $this->db->rows);
        self::assertSame([], array_filter(array_slice($this->db->trace, $traceCount), fn ($q) => preg_match('/^(insert|update|delete)/i', $q[0])));
    }

    public function test_missing_receipt_rejects_and_client_cannot_choose_originals(): void
    {
        $sale = $this->prepareReturn(); $before = $this->db->rows;
        try { app(UnitInventoryService::class)->annul($sale, $this->request(['verification_confirmed' => '0']), 70); self::fail('Aceptó recepción no declarada.'); }
        catch (ValidationException $e) { self::assertArrayHasKey('verification_confirmed', $e->errors()); }
        self::assertSame($before, $this->db->rows);
        try { app(UnitInventoryService::class)->annul($sale, $this->request(['lote_id' => 999]), 70); self::fail('Aceptó elegir lote de origen.'); }
        catch (ValidationException $e) { self::assertArrayHasKey('lote_id', $e->errors()); }
        self::assertSame($before, $this->db->rows);
    }

    public static function failureStages(): array { return [['detalle_asientos'], ['sales']]; }
    #[DataProvider('failureStages')]
    public function test_simulated_failure_after_inventory_and_accounting_rolls_back_all(string $failureTable): void
    {
        $sale = $this->prepareReturn(); $this->db->commit(); $before = $this->db->rows; $during = null;
        $this->db->beginTransaction();
        $this->db->afterWrite = function ($table, $db) use (&$during, $failureTable) {
            if ($table === $failureTable) { $during = $db->rows; throw new \RuntimeException('post-accounting-sentinel'); }
        };
        try { app(UnitInventoryService::class)->annul($sale, $this->request(), 70); self::fail('Fallo no alcanzado.'); }
        catch (\RuntimeException $e) { self::assertSame('post-accounting-sentinel', $e->getMessage()); $this->db->rollBack(); }
        self::assertNotNull($during); self::assertNotSame($before['items'], $during['items']);
        self::assertGreaterThan(count($before['stock_unit_lot_allocations']), count($during['stock_unit_lot_allocations']));
        self::assertGreaterThan(count($before['detalle_asientos']), count($during['detalle_asientos']));
        self::assertSame($before, $this->db->rows); self::assertSame(0, $this->db->transactionLevel());
    }

    public function test_closed_gate_and_no_capability_cannot_be_enabled_by_flag_alone(): void
    {
        $this->app->forgetInstance(UnitInventoryAuthorization::class); $before = $this->db->trace;
        try { app(UnitInventoryGate::class)->assertAvailable(); self::fail('Flag fue suficiente.'); } catch (ContabilidadException) {}
        self::assertSame($before, $this->db->trace);
        $this->app['config']->set('salon.unit_inventory.enabled', false);
        try { app(UnitInventoryGate::class)->assertAvailable(); self::fail('Puerta cerrada permitió acceso.'); } catch (ContabilidadException) {}
        self::assertSame($before, $this->db->trace);
    }

    public function test_legacy_F1a_stays_blocked_even_when_unit_capability_is_present(): void
    {
        $this->purchase(5, '20.000000'); $sale = $this->sale(); $before = $this->db->rows;
        try { (new InventarioService)->revertirPorVenta($sale); self::fail('Desbloqueó legado.'); }
        catch (ContabilidadException $e) { self::assertStringContainsString('mecanismo heredado', $e->getMessage()); }
        self::assertSame($before, $this->db->rows);
    }

    public function test_mixed_or_fractional_sale_cannot_consume_partially(): void
    {
        $this->purchase(5, '20.000000'); $sale = $this->sale();
        $this->db->rows['sale_details'][2] = ['id' => 2, 'sale_id' => $sale->id, 'service_id' => 20, 'item_id' => null, 'quantity' => '1.00'];
        $before = $this->db->rows;
        try { app(UnitInventoryService::class)->consume($sale); self::fail('Aceptó mezcla.'); } catch (ContabilidadException) {}
        self::assertSame($before, $this->db->rows);
        unset($this->db->rows['sale_details'][2]); $this->db->rows['items'][30]['is_fractionable'] = true; $before = $this->db->rows;
        try { app(UnitInventoryService::class)->consume($sale); self::fail('Aceptó fraccionable.'); } catch (ContabilidadException) {}
        self::assertSame($before, $this->db->rows);
    }

    public function test_rounding_shares_and_source_value_are_exact_not_current_average(): void
    {
        self::assertSame([1, 0], M::shares(1, [1, 1])); self::assertSame([0, 1, 0], M::shares(1, [1, 1, 1]));
        self::assertSame(10001, array_sum(M::shares(10001, [1, 2, 4])));
        self::assertSame(['units' => 10, 'cents' => 35000, 'average' => '35.000000'], M::position(8 + 2, 31000 + 4000));
        self::assertSame('0.333333', M::position(3, 100)['average']);
    }

    public function test_multilot_rounding_assigns_moving_average_value_not_lot_acquisition_cost(): void
    {
        $this->purchase(3, '0.010000'); $this->purchase(2, '0.020000');
        $sale = $this->sale([4]); (new InventarioService)->descontarPorVenta($sale); $this->originals($sale);
        self::assertSame(['-0.05', '-0.01'], array_column(array_values($this->db->rows['stock_unit_lot_allocations']), 'value_delta'));
        self::assertSame('-0.06', StockLedger::orderByDesc('id')->first()->getRawOriginal('valor'));
        app(UnitInventoryService::class)->annul($sale, $this->request(), 70);
        self::assertSame('0.07', StockLedger::orderByDesc('id')->first()->getRawOriginal('saldo_valor'));
        self::assertSame('0.014000', Articulo::findOrFail(30)->getRawOriginal('costo_promedio'));
        self::assertSame([3, 2], array_map(fn ($q) => M::units($q), array_values(array_column($this->db->rows['lotes'], 'cantidad_disponible'))));
    }

    public static function creationContracts(): array
    {
        return [['valid', true], ['usd', false], ['held', false], ['draft', false], ['shared', false], ['service', false], ['fractional_units', false]];
    }
    #[DataProvider('creationContracts')]
    public function test_explicit_creation_contract_is_narrow_and_does_not_write(string $mode, bool $allowed): void
    {
        $cart = [['id' => 30, 'type' => $mode === 'service' ? 'servicio' : 'producto', 'quantity' => $mode === 'fractional_units' ? '1.5' : 2]];
        $request = Request::create('/ventas', 'POST', ['unit_inventory_version' => 1, 'currency' => $mode === 'usd' ? 'usd' : 'nio', 'draft_id' => $mode === 'draft' ? 9 : null]);
        $before = $this->db->rows; $accepted = true;
        try { app(UnitInventoryService::class)->validateCreation($request, $cart, $mode === 'held' ? 'pendiente_aprobacion' : 'pagada', $mode === 'shared'); }
        catch (ContabilidadException) { $accepted = false; }
        self::assertSame($allowed, $accepted); self::assertSame($before, $this->db->rows);
    }

    public function test_closing_gate_for_a_marked_sale_rejects_without_legacy_fallback(): void
    {
        $sale = $this->prepareReturn(); $this->app['config']->set('salon.unit_inventory.enabled', false);
        $this->db->commit(); $before = $this->db->rows;
        (new VentaController(Mockery::mock(NotificationService::class)))->anular($this->request(), $sale->id);
        self::assertStringContainsString('deshabilitada', $this->session->get('error'));
        self::assertStringNotContainsString('mecanismo heredado', $this->session->get('error'));
        self::assertSame($before, $this->db->rows); self::assertSame(0, $this->db->transactionLevel());
    }

    public function test_active_transaction_and_integer_limits_are_required_without_compensation(): void
    {
        $this->db->commit();
        try { app(UnitInventoryGate::class)->assertAvailable(); self::fail('Permitió falta de transacción.'); }
        catch (ContabilidadException $e) { self::assertStringContainsString('transacción activa', $e->getMessage()); }
        foreach ([fn () => M::output(20000, 20000, 1), fn () => M::position(0, 1), fn () => M::addCents(999999999999999, 1)] as $operation) {
            try { $operation(); self::fail('Compensó residuo o desbordamiento.'); } catch (ContabilidadException) { self::assertTrue(true); }
        }
        self::assertSame(0, $this->db->transactionLevel());
    }

    public function test_migration_constraints_are_declared_but_never_executed(): void
    {
        $ddl = file_get_contents(dirname(__DIR__, 3).'/database/migrations/2026_12_03_000001_create_unit_inventory_trace.php');
        foreach (['f1b_one_source_per_detail', 'f1b_movement_source_fk', 'f1b_allocation_source_fk', 'f1b_allocation_lot_fk', 'f1b_allocation_sign', "'reverses_movement_id')->nullable()->unique()", "'reverses_allocation_id')->nullable()->unique()"] as $constraint) self::assertStringContainsString($constraint, $ddl);
        self::assertStringNotContainsString('FOREIGN_KEY_CHECKS', $ddl);
        self::assertStringNotContainsString('stock_ledger_lot_allocations', $ddl);
    }

    public function test_creation_accounting_must_match_exact_source_before_commit(): void
    {
        $sale = $this->prepareReturn();
        app(UnitInventoryService::class)->verifyAppliedAccounting($sale);
        foreach ($this->db->rows['detalle_asientos'] as &$line) if ($line['cuenta_id'] === 2) $line['debe'] = '40.01';
        unset($line); $before = $this->db->rows;
        try { app(UnitInventoryService::class)->verifyAppliedAccounting($sale); self::fail('Confirmó CMV distinto.'); }
        catch (ContabilidadException) { self::assertSame($before, $this->db->rows); }
    }

    public function test_missing_original_payment_or_paid_commission_blocks_before_writes(): void
    {
        $sale = $this->prepareReturn(); $book = $this->db->rows['pagos']; $this->db->rows['pagos'] = [];
        $before = $this->db->rows;
        try { app(UnitInventoryService::class)->annul($sale, $this->request(), 70); self::fail('Aceptó pago no documentado.'); }
        catch (ContabilidadException $e) { self::assertStringContainsString('libro de pagos', $e->getMessage()); }
        self::assertSame($before, $this->db->rows);
        $this->db->rows['pagos'] = $book;
        $this->db->rows['comisiones_generadas'][1] = ['id' => 1, 'venta_id' => $sale->id, 'estado' => 'pagada']; $before = $this->db->rows;
        try { app(UnitInventoryService::class)->annul($sale, $this->request(), 70); self::fail('Aceptó comisión pagada.'); }
        catch (ContabilidadException $e) { self::assertStringContainsString('comisiones', $e->getMessage()); }
        self::assertSame($before, $this->db->rows);
    }
}

/** Solo proyección simulada de espejos para probar conciliación y orquestación F1b. */
final class UnitMirrorDouble extends ContabilidadService
{
    public function reversarVenta($venta, string $motivo, bool $conservarCostos = false): int
    {
        $sources = AsientoContable::where('referencia_id', $venta->id)->whereIn('modulo_origen', ['ventas', 'inventario'])->orderBy('id')->get();
        foreach ($sources as $source) {
            $mirror = AsientoContable::create(['numero_asiento' => 'REV-'.$source->numero_asiento, 'referencia_id' => $venta->id, 'modulo_origen' => 'ventas', 'estado' => 'contabilizado', 'fecha' => now()]);
            foreach (\Illuminate\Support\Facades\DB::table('detalle_asientos')->where('asiento_id', $source->id)->orderBy('id')->get() as $line) {
                DetalleAsiento::create(['asiento_id' => $mirror->id, 'cuenta_id' => $line->cuenta_id, 'moneda_id' => $line->moneda_id, 'debe' => $line->haber, 'haber' => $line->debe]);
            }
        }
        return $sources->count();
    }
}
