<?php

namespace Tests\Feature\Caracterizacion;

use App\Http\Controllers\ContabilidadController;
use App\Http\Controllers\PeriodoContableController;
use App\Models\Adelanto;
use App\Models\AdelantoCuota;
use App\Models\Articulo;
use App\Models\AsientoContable;
use App\Models\Cliente;
use App\Models\ComisionGenerada;
use App\Models\Empleado;
use App\Models\FacturaCompra;
use App\Models\FormulaServicio;
use App\Models\OperacionCambio;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\SaldoMoneda;
use App\Models\Servicio;
use App\Models\SesionCaja;
use App\Models\Usuario;
use App\Services\NominaService;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * PRUEBAS DE CARACTERIZACIÓN (Plan A, paso 1, decisión D6).
 *
 * Fijan el comportamiento contable ACTUAL, con los códigos de cuenta actuales,
 * para que el refactor a `config/cuentas.php` (paso 2) lo deje idéntico.
 *
 * - Cada asiento se compara como lista de (código, debe, haber), ordenada. Los
 *   montos de aquí se calcularon a mano, no a partir del código de producción.
 * - Los asientos se buscan por prefijo + módulo + referencia, nunca por el
 *   número completo (varios incluyen time()).
 * - Cuando cambien los códigos (despliegue 5+8) solo debe cambiar la columna de
 *   código mediante la tabla de mapeo; los montos NO se tocan.
 * - Todas las ventas las hace `alvaro`, exento de la retención de aprobación.
 * - Usa DatabaseTransactions: nada de lo que crea persiste.
 */
class CatalogoActualTest extends TestCase
{
    use DatabaseTransactions;

    protected Usuario $alvaro;
    protected SesionCaja $caja;
    protected Servicio $servicio;
    protected Articulo $shampoo;   // producto_venta, no fraccionable, costo 50
    protected Articulo $tinte;     // insumo fraccionable, botella 1000 ml, costo 200
    protected Proveedor $proveedor;

    protected function setUp(): void
    {
        parent::setUp();

        // Fecha fija: todo el escenario cae en noviembre de 2026.
        Carbon::setTestNow('2026-11-20 10:00:00');

        $this->seed(RoleSeeder::class);
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);

        $this->alvaro = $this->crearUsuario('alvaro@t.com', 'alvaro', 'Álvaro (Propietario)');
        $this->actingAs($this->alvaro);

        $this->caja = SesionCaja::create([
            'user_id' => $this->alvaro->id,
            'monto_apertura' => 5000,
            'estado' => 'abierta',
            'fecha_apertura' => now(),
        ]);

        $this->proveedor = Proveedor::create(['name' => 'Distribuidora Test', 'credit_days' => 15]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // =====================================================================
    // HELPERS
    // =====================================================================

    protected function crearUsuario(string $email, string $role, string $nombreRol, array $extra = []): Usuario
    {
        return Usuario::create(array_merge([
            'name' => ucfirst($role),
            'email' => $email,
            'password' => 'password',
            'role' => $role,
            'role_id' => Rol::where('name', $nombreRol)->firstOrFail()->id,
            'is_active' => true,
        ], $extra));
    }

    /** Compra por HTTP (el flujo real) y devuelve la factura. */
    protected function comprar(array $lineas, array $extra = []): FacturaCompra
    {
        $r = $this->postJson('/inventario/comprar', array_merge([
            'provider_id' => $this->proveedor->id,
            'condicion_pago' => 'credito',
            'articulos' => $lineas,
        ], $extra));
        $r->assertStatus(201);

        return FacturaCompra::findOrFail($r->json('factura_id'));
    }

    protected function crearShampoo(): Articulo
    {
        return $this->shampoo = Articulo::create([
            'producto' => 'Shampoo Test', 'type' => 'producto_venta', 'precio_c' => 300, 'precio_usd' => 0,
            'existencia_actual' => 0, 'is_fractionable' => false, 'unit_measure' => 'und',
            'total_volume' => 0, 'current_volume' => 0,
        ]);
    }

    protected function crearTinte(): Articulo
    {
        return $this->tinte = Articulo::create([
            'producto' => 'Tinte Test 1L', 'type' => 'producto_interno', 'precio_c' => 0, 'precio_usd' => 0,
            'existencia_actual' => 0, 'is_fractionable' => true, 'unit_measure' => 'ml',
            'total_volume' => 1000, 'current_volume' => 0,
        ]);
    }

    /**
     * Inventario para vender: 10 shampoo a costo 50 y 5 botellas de tinte a costo 200
     * (compra de contado, sin IVA). El servicio (precio 1000) consume 100 ml de tinte,
     * es decir 20.00 de costo; el shampoo (precio 300) cuesta 50.00.
     */
    protected function prepararInventarioParaVender(): void
    {
        $this->crearShampoo();
        $this->crearTinte();
        $this->comprar([
            ['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50],
            ['id' => $this->tinte->id, 'cantidad' => 5, 'costo' => 200],
        ], ['condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo']);

        $this->servicio = Servicio::create(['name' => 'Tinte y Peinado', 'price' => 1000, 'duration' => 60, 'is_active' => true]);
        FormulaServicio::create(['service_id' => $this->servicio->id, 'item_id' => $this->tinte->id, 'quantity_used' => 100]);
    }

    protected function carritoServicioMasProducto(): array
    {
        return [
            ['id' => $this->servicio->id, 'precio_c' => 1000, 'quantity' => 1, 'type' => 'servicio'],
            ['id' => $this->shampoo->id, 'precio_c' => 300, 'quantity' => 1, 'type' => 'producto_venta'],
        ];
    }

    protected function carritoSoloServicio(): array
    {
        return [['id' => $this->servicio->id, 'precio_c' => 1000, 'quantity' => 1, 'type' => 'servicio']];
    }

    /** Vende por el endpoint real y devuelve el id de la venta creada. */
    protected function vender(array $payload, int $status = 201): int
    {
        $this->postJson('/sales', $payload)->assertStatus($status);

        return (int) DB::table('sales')->max('id');
    }

    /** Normaliza líneas a "codigo | debe | haber", ordenadas, para comparar y leer diffs. */
    protected function normalizar(iterable $lineas): array
    {
        $out = [];
        foreach ($lineas as [$codigo, $debe, $haber]) {
            $out[] = sprintf('%s | D %s | H %s', $codigo, number_format((float) $debe, 2, '.', ''), number_format((float) $haber, 2, '.', ''));
        }
        sort($out);

        return $out;
    }

    protected function lineasDeAsiento(AsientoContable $asiento): array
    {
        $filas = DB::table('detalle_asientos as d')
            ->join('cuentas_contables as c', 'c.id', '=', 'd.cuenta_id')
            ->where('d.asiento_id', $asiento->id)
            ->get(['c.codigo', 'd.debe', 'd.haber']);

        return $this->normalizar($filas->map(fn ($f) => [$f->codigo, $f->debe, $f->haber]));
    }

    protected function asiento(string $prefijo, string $modulo, int $referencia): AsientoContable
    {
        $a = AsientoContable::where('numero_asiento', 'like', $prefijo.'-%')
            ->where('modulo_origen', $modulo)->where('referencia_id', $referencia)->get();
        $this->assertCount(1, $a, "Se esperaba exactamente un asiento {$prefijo}-* ({$modulo}, ref {$referencia}).");

        return $a->first();
    }

    protected function assertAsiento(array $esperado, AsientoContable $asiento, string $que = ''): void
    {
        $this->assertSame($this->normalizar($esperado), $this->lineasDeAsiento($asiento), "Líneas del asiento {$que}.");
        $t = DB::table('detalle_asientos')->where('asiento_id', $asiento->id)->selectRaw('ROUND(SUM(debe)*100) d, ROUND(SUM(haber)*100) h')->first();
        $this->assertSame((int) $t->d, (int) $t->h, "El asiento {$que} no cuadra.");
    }

    /** No debe existir asiento con ese prefijo para la referencia (p. ej. sin costo). */
    protected function assertSinAsiento(string $prefijo, string $modulo, int $referencia): void
    {
        $this->assertSame(0, AsientoContable::where('numero_asiento', 'like', $prefijo.'-%')
            ->where('modulo_origen', $modulo)->where('referencia_id', $referencia)->count());
    }

    protected function pagosDeVenta(int $ventaId): array
    {
        return DB::table('pagos')->where('venta_id', $ventaId)->orderBy('id')
            ->get(['tipo', 'metodo', 'moneda', 'monto', 'tasa', 'valor_nio'])
            ->map(fn ($p) => sprintf('%s %s %s monto=%s tasa=%s valor_nio=%s', $p->tipo, $p->metodo, $p->moneda,
                number_format((float) $p->monto, 2, '.', ''), number_format((float) $p->tasa, 2, '.', ''), number_format((float) $p->valor_nio, 2, '.', '')))
            ->all();
    }

    protected function saldoUsdCaja(): ?SaldoMoneda
    {
        $usd = (int) DB::table('monedas')->where('codigo', 'USD')->value('id');

        return SaldoMoneda::where('moneda_id', $usd)->where('ubicacion_tipo', SesionCaja::class)
            ->where('ubicacion_id', $this->caja->id)->first();
    }

    // =====================================================================
    // C1 — VENTA EN EFECTIVO NIO
    // =====================================================================

    public function test_c1a_venta_efectivo_nio_servicio_y_producto(): void
    {
        $this->prepararInventarioParaVender();

        $id = $this->vender(['cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar']);

        $this->assertAsiento([
            ['1.1.1', 1300, 0],
            ['4.1', 0, 1000],
            ['4.4', 0, 300],
        ], $this->asiento('ING', 'ventas', $id), 'ING');

        // Costo de insumos del servicio: 100 ml × (200/1000) = 20.00
        $this->assertAsiento([
            ['5.2', 20, 0],
            ['1.1.5', 0, 20],
        ], $this->asiento('CST', 'inventario', $id), 'CST');

        // Costo de mercadería: 1 shampoo a costo 50
        $this->assertAsiento([
            ['5.1', 50, 0],
            ['1.1.4', 0, 50],
        ], $this->asiento('CMV', 'inventario', $id), 'CMV');

        $this->assertSame(['pago efectivo nio monto=1300.00 tasa=1.00 valor_nio=1300.00'], $this->pagosDeVenta($id));
    }

    public function test_c1b_venta_con_descuento_conserva_ingreso_bruto_y_contra_ingreso(): void
    {
        $this->prepararInventarioParaVender();

        // Descuento 130 sobre 1300: 100 a servicios y 30 a productos (reparto proporcional).
        // Fase D: el descuento manual exige motivo (Álvaro, exento del PIN, no lo está del motivo).
        $id = $this->vender(['cart' => $this->carritoServicioMasProducto(), 'discount' => 130, 'motivo_descuento' => 'Caracterización del descuento', 'action' => 'pagar']);

        $this->assertAsiento([
            ['1.1.1', 1170, 0],
            ['4.5', 100, 0],
            ['4.5', 30, 0],
            ['4.1', 0, 1000],
            ['4.4', 0, 300],
        ], $this->asiento('ING', 'ventas', $id), 'ING con descuento');

        // El costo no depende del descuento.
        $this->assertAsiento([['5.2', 20, 0], ['1.1.5', 0, 20]], $this->asiento('CST', 'inventario', $id), 'CST');
        $this->assertAsiento([['5.1', 50, 0], ['1.1.4', 0, 50]], $this->asiento('CMV', 'inventario', $id), 'CMV');
    }

    // =====================================================================
    // C2 — VENTA CON TARJETA (BAC / LAFISE)
    // =====================================================================

    /**
     * Fase 2a (2026-12-23): un cobro con tarjeta o transferencia entra a la cuenta bancaria REAL asignada a su método y
     * moneda (metodo_pago_cuentas) y se asienta en la cuenta contable de esa cuenta bancaria. Dato de entrada nuevo: las
     * cuatro cuentas bancarias del salón (BAC y LAFISE, NIO y USD) y su asignación por MetodoPagoCuentasSeeder. Los
     * montos no cambian. Códigos: C2a y C2b siguen en 1.1.2.2 y 1.1.2.1 (la cuenta real en córdobas tiene ese código);
     * C2c es nuevo: el cobro BAC en dólares va a 1.1.2.3 (antes, el mismo cobro se asentaba en 1.1.2.2, la de córdobas).
     */
    protected function configurarCuentasBancarias(): void
    {
        $nio = (int) DB::table('monedas')->where('codigo', 'NIO')->value('id');
        $usd = (int) DB::table('monedas')->where('codigo', 'USD')->value('id');
        foreach (['BAC' => ['1.1.2.2', '1.1.2.3'], 'LAFISE' => ['1.1.2.1', '1.1.2.4']] as $codigo => [$cuentaNio, $cuentaUsd]) {
            $banco = \App\Models\Banco::firstOrCreate(['codigo' => $codigo], ['nombre' => $codigo, 'activo' => true]);
            foreach ([[$nio, $cuentaNio, 'NIO'], [$usd, $cuentaUsd, 'USD']] as [$moneda, $cuenta, $etiqueta]) {
                \App\Models\CuentaBancaria::create([
                    'banco_id' => $banco->id, 'numero_cuenta' => $codigo.'-CARACT-'.$etiqueta, 'tipo_cuenta' => 'Corriente', 'alias' => $codigo.' '.$etiqueta,
                    'moneda_id' => $moneda, 'cuenta_contable_id' => DB::table('cuentas_contables')->where('codigo', $cuenta)->value('id'),
                    'saldo_actual' => 0, 'activa' => true,
                ]);
            }
        }
        $this->seed(\Database\Seeders\MetodoPagoCuentasSeeder::class);
    }

    public function test_c2a_venta_con_tarjeta_bac_debita_1_1_2_2(): void
    {
        $this->prepararInventarioParaVender();
        $this->configurarCuentasBancarias();

        $id = $this->vender([
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]],
        ]);

        $this->assertAsiento([
            ['1.1.2.2', 1300, 0],
            ['4.1', 0, 1000],
            ['4.4', 0, 300],
        ], $this->asiento('ING', 'ventas', $id), 'ING BAC');
        $this->assertSame(['pago bac nio monto=1300.00 tasa=1.00 valor_nio=1300.00'], $this->pagosDeVenta($id));
    }

    public function test_c2b_venta_con_tarjeta_lafise_debita_1_1_2_1(): void
    {
        $this->prepararInventarioParaVender();
        $this->configurarCuentasBancarias();

        $id = $this->vender([
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'lafise', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]],
        ]);

        $this->assertAsiento([
            ['1.1.2.1', 1300, 0],
            ['4.1', 0, 1000],
            ['4.4', 0, 300],
        ], $this->asiento('ING', 'ventas', $id), 'ING LAFISE');
        $this->assertSame(['pago lafise nio monto=1300.00 tasa=1.00 valor_nio=1300.00'], $this->pagosDeVenta($id));
    }

    public function test_c2c_venta_con_tarjeta_bac_en_dolares_debita_1_1_2_3(): void
    {
        $this->prepararInventarioParaVender();
        $this->configurarCuentasBancarias();

        // US$ 25 a 40.00 = C$ 1,000 (el servicio), sin vuelto.
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'usd', 'monto' => 25, 'tasa' => 40]],
        ]);

        $this->assertAsiento([
            ['1.1.2.3', 1000, 0],
            ['4.1', 0, 1000],
        ], $this->asiento('ING', 'ventas', $id), 'ING BAC USD');
        $this->assertSame(['pago bac usd monto=25.00 tasa=40.00 valor_nio=1000.00'], $this->pagosDeVenta($id));
    }

    // =====================================================================
    // C3 — VENTA A CRÉDITO Y SU COBRO
    // =====================================================================

    public function test_c3a_venta_a_credito_reconoce_ingreso_contra_cxc(): void
    {
        $this->prepararInventarioParaVender();
        $cliente = Cliente::create(['name' => 'Cliente Crédito']);

        $id = $this->vender([
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'credito', 'client_id' => $cliente->id,
        ]);

        $this->assertSame('emitida', DB::table('sales')->where('id', $id)->value('status'));
        $this->assertAsiento([
            ['1.1.3', 1300, 0],
            ['4.1', 0, 1000],
            ['4.4', 0, 300],
        ], $this->asiento('ING', 'ventas', $id), 'ING crédito');
        $this->assertAsiento([['5.2', 20, 0], ['1.1.5', 0, 20]], $this->asiento('CST', 'inventario', $id), 'CST');
        $this->assertAsiento([['5.1', 50, 0], ['1.1.4', 0, 50]], $this->asiento('CMV', 'inventario', $id), 'CMV');
        $this->assertSinAsiento('COB', 'ventas', $id);
        $this->assertSame([], $this->pagosDeVenta($id), 'Una venta a crédito no tiene libro de pagos hasta su cobro.');
    }

    public function test_c3b_cobro_posterior_cancela_la_cxc(): void
    {
        $this->prepararInventarioParaVender();
        $cliente = Cliente::create(['name' => 'Cliente Crédito']);
        $id = $this->vender([
            'cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'credito', 'client_id' => $cliente->id,
        ]);

        $this->postJson("/ventas/{$id}/cobrar", [
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]],
        ])->assertOk();

        $this->assertSame('pagada', DB::table('sales')->where('id', $id)->value('status'));
        $this->assertAsiento([
            ['1.1.1', 1300, 0],
            ['1.1.3', 0, 1300],
        ], $this->asiento('COB', 'ventas', $id), 'COB');
        $this->assertSame(['pago efectivo nio monto=1300.00 tasa=1.00 valor_nio=1300.00'], $this->pagosDeVenta($id));
    }

    // =====================================================================
    // C4 — COBRO EN USD CON VUELTO
    // =====================================================================

    public function test_c4a_cobro_en_usd_con_vuelto_en_cordobas(): void
    {
        $this->prepararInventarioParaVender();

        // $30 a 36.50 = C$ 1095 recibidos por una venta de C$ 1000 → vuelto C$ 95 en NIO.
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'usd', 'monto' => 30, 'tasa' => 36.50]],
            'change_currency' => 'nio',
        ]);

        $this->assertAsiento([
            ['1.1.1.2', 1095, 0],
            ['4.1', 0, 1000],
            ['1.1.1', 0, 95],
        ], $this->asiento('ING', 'ventas', $id), 'ING USD con vuelto NIO');

        $this->assertSame([
            'pago efectivo usd monto=30.00 tasa=36.50 valor_nio=1095.00',
            // La línea de vuelto en NIO hereda la tasa de la venta (36.50); su valor_nio es 95.00.
            'vuelto efectivo nio monto=95.00 tasa=36.50 valor_nio=95.00',
        ], $this->pagosDeVenta($id));

        // Saldo físico de dólares: entraron 30, no salió ninguno. Costo promedio = tasa del cobro.
        $saldo = $this->saldoUsdCaja();
        $this->assertNotNull($saldo);
        $this->assertSame(30.0, (float) $saldo->saldo_actual);
        $this->assertSame(36.5, (float) $saldo->costo_promedio_ponderado);
    }

    public function test_c4b_cobro_en_usd_con_vuelto_en_dolares(): void
    {
        $this->prepararInventarioParaVender();

        // Mismo cobro, pero el vuelto de C$ 95 se entrega en USD: 95 / 36.50 = $2.60.
        $id = $this->vender([
            'cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'efectivo', 'moneda' => 'usd', 'monto' => 30, 'tasa' => 36.50]],
            'change_currency' => 'usd',
        ]);

        $this->assertAsiento([
            ['1.1.1.2', 1095, 0],
            ['4.1', 0, 1000],
            ['1.1.1.2', 0, 95],
        ], $this->asiento('ING', 'ventas', $id), 'ING USD con vuelto USD');

        $this->assertSame([
            'pago efectivo usd monto=30.00 tasa=36.50 valor_nio=1095.00',
            'vuelto efectivo usd monto=2.60 tasa=36.50 valor_nio=95.00',
        ], $this->pagosDeVenta($id));

        $saldo = $this->saldoUsdCaja();
        $this->assertSame(27.4, round((float) $saldo->saldo_actual, 2));
        $this->assertSame(36.5, (float) $saldo->costo_promedio_ponderado);
    }

    // =====================================================================
    // C5 — COMPRA DE INVENTARIO
    // =====================================================================

    public function test_c5a_compra_a_credito_con_iva(): void
    {
        $this->crearShampoo();
        $this->crearTinte();

        // A: 10 × 50 = 500 (reventa → 1.1.4). B: 4 × 200 = 800 (insumo → 1.1.5). IVA 15%: 75 + 120.
        $f = $this->comprar([
            ['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50, 'impuesto_porcentaje' => 15],
            ['id' => $this->tinte->id, 'cantidad' => 4, 'costo' => 200, 'impuesto_porcentaje' => 15],
        ]);

        $this->assertSame(1495.0, (float) $f->total);
        $this->assertAsiento([
            ['1.1.4', 500, 0],
            ['1.1.5', 800, 0],
            ['1.1.7', 195, 0],
            ['2.1.1', 0, 1495],
        ], $this->asiento('COM', 'compras', $f->id), 'COM crédito');

        // CxP por el total con IVA; kárdex y lotes valorados SIN IVA.
        $this->assertSame(1495.0, (float) DB::table('cuentas_por_pagar')->where('purchase_invoice_id', $f->id)->value('monto_original'));
        $this->assertSame(500.0, (float) DB::table('stock_ledger_entries')->where('item_id', $this->shampoo->id)->sum('valor'));
        $this->assertSame(800.0, (float) DB::table('stock_ledger_entries')->where('item_id', $this->tinte->id)->sum('valor'));
    }

    public function test_c5b_compra_de_contado_acredita_caja(): void
    {
        $this->crearShampoo();

        $f = $this->comprar(
            [['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50]],
            ['condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo'],
        );

        $this->assertAsiento([
            ['1.1.4', 500, 0],
            ['1.1.1', 0, 500],
        ], $this->asiento('COM', 'compras', $f->id), 'COM contado');
        $this->assertNull($f->cuenta_por_pagar_id, 'El contado no genera CxP.');
    }

    public function test_c5c_anulacion_de_compra_genera_asiento_espejo(): void
    {
        $this->crearShampoo();
        $this->crearTinte();
        $f = $this->comprar([
            ['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50, 'impuesto_porcentaje' => 15],
            ['id' => $this->tinte->id, 'cantidad' => 4, 'costo' => 200, 'impuesto_porcentaje' => 15],
        ]);

        $this->post(route('compras.anular', $f->id), ['motivo' => 'Compra de prueba'])->assertSessionHas('success');

        $this->assertSame('anulada', $f->fresh()->estado);
        $this->assertAsiento([
            ['2.1.1', 1495, 0],
            ['1.1.4', 0, 500],
            ['1.1.5', 0, 800],
            ['1.1.7', 0, 195],
        ], $this->asiento('REINV-COM', 'compras', $f->id), 'REINV-COM');
    }

    // =====================================================================
    // C6 — NÓMINA CON ANULACIÓN Y PROPINAS
    // =====================================================================

    /** Estilista con salario 10000, comisión 3000, propina 500 (registrada por el endpoint) y cuota de adelanto 2000. */
    protected function montarNomina(): array
    {
        $colaborador = $this->crearUsuario('estilista@t.com', 'estilista', 'Estilista', ['salario_fijo' => 10000]);
        $empleado = Empleado::crearParaUsuario($colaborador, ['salario_base' => 10000, 'fecha_ingreso' => '2026-01-01']);

        $ventaId = DB::table('sales')->insertGetId([
            'cashier_id' => $colaborador->id, 'subtotal' => 10000, 'total' => 10000, 'created_at' => now(), 'updated_at' => now(),
        ]);
        ComisionGenerada::create([
            'empleado_id' => $colaborador->id, 'venta_id' => $ventaId, 'monto_venta' => 10000,
            'porcentaje_aplicado' => 30, 'monto_comision' => 3000, 'fecha' => '2026-11-05', 'estado' => 'pendiente',
        ]);

        $adelanto = Adelanto::create([
            'user_id' => $colaborador->id, 'date' => '2026-11-01', 'amount' => 2000, 'type' => 'debe', 'description' => 'Adelanto (test)',
        ]);
        AdelantoCuota::create([
            'adelanto_id' => $adelanto->id, 'numero_cuota' => 1, 'fecha_vencimiento' => '2026-11-10',
            'monto' => 2000, 'estado' => 'pendiente', 'monto_pagado' => 0,
        ]);

        $this->post('/rrhh/propinas', ['employee_id' => $empleado->id, 'fecha' => '2026-11-05', 'monto' => 500])->assertRedirect();

        return [$empleado, $colaborador];
    }

    protected function procesarNomina(Empleado $empleado)
    {
        // Fase 3 (dato de entrada): el pago por banco sale de una cuenta bancaria real con fondos. Se usa la cuenta LAFISE
        // en córdobas (1.1.2.1, la misma del asiento esperado) y se le dan fondos; los montos y códigos no cambian.
        $cuentaContable = DB::table('cuentas_contables')->where('codigo', '1.1.2.1')->value('id');
        $cuenta = \App\Models\CuentaBancaria::where('cuenta_contable_id', $cuentaContable)->where('activa', true)->first()
            ?? \App\Models\CuentaBancaria::create([
                'banco_id' => \App\Models\Banco::firstOrCreate(['codigo' => 'LAFISE'], ['nombre' => 'LAFISE', 'activo' => true])->id,
                'numero_cuenta' => 'LAFISE-CARACT-NOMINA', 'tipo_cuenta' => 'Corriente', 'alias' => 'LAFISE NIO nómina',
                'moneda_id' => (int) DB::table('monedas')->where('codigo', 'NIO')->value('id'), 'cuenta_contable_id' => $cuentaContable,
                'saldo_actual' => 0, 'activa' => true,
            ]);
        $cuenta->forceFill(['saldo_actual' => (float) $cuenta->saldo_actual + 20000])->save();

        return app(NominaService::class)->procesar([
            'periodo_inicio' => '2026-11-01',
            'periodo_fin' => '2026-11-15',
            'metodo_pago' => 'banco',
            'cuenta_bancaria_id' => $cuenta->id,
            'empleado_ids' => [$empleado->id],
        ]);
    }

    public function test_c6a_nomina_contabiliza_la_colilla(): void
    {
        [$empleado] = $this->montarNomina();

        $corrida = $this->procesarNomina($empleado);
        $colilla = $corrida->colillas()->firstOrFail();

        $this->assertSame(13500.0, (float) $colilla->total_ingresos);
        $this->assertSame(2910.0, (float) $colilla->total_deducciones);
        $this->assertSame(10590.0, (float) $colilla->neto_pagar);

        $this->assertAsiento([
            ['6.7', 10000, 0],      // sueldo base
            ['5.3', 3000, 0],       // comisión congelada
            ['2.1.6', 500, 0],      // extingue propinas por pagar
            ['1.1.6', 0, 2000],     // amortiza anticipo
            ['2.1.5', 0, 910],      // INSS 7% de 13000
            ['1.1.1.3', 0, 500],    // libera propinas en custodia
            ['1.1.2.1', 0, 10090],  // neto por banco
        ], AsientoContable::findOrFail($colilla->asiento_contable_id), 'NOM');
    }

    public function test_c6b_anulacion_de_nomina_genera_espejo_exacto(): void
    {
        [$empleado] = $this->montarNomina();
        $corrida = $this->procesarNomina($empleado);
        $colilla = $corrida->colillas()->firstOrFail();
        $original = AsientoContable::findOrFail($colilla->asiento_contable_id);

        app(NominaService::class)->anular($corrida, 'Prueba de caracterización');

        $espejo = AsientoContable::where('numero_asiento', 'REV-'.$original->numero_asiento)->firstOrFail();
        $this->assertAsiento([
            ['6.7', 0, 10000],
            ['5.3', 0, 3000],
            ['2.1.6', 0, 500],
            ['1.1.6', 2000, 0],
            ['2.1.5', 910, 0],
            ['1.1.1.3', 500, 0],
            ['1.1.2.1', 10090, 0],
        ], $espejo, 'REV-NOM');
    }

    public function test_c6c_registro_de_propinas_en_custodia(): void
    {
        $colaborador = $this->crearUsuario('estilista@t.com', 'estilista', 'Estilista', ['salario_fijo' => 10000]);
        $empleado = Empleado::crearParaUsuario($colaborador, ['salario_base' => 10000, 'fecha_ingreso' => '2026-01-01']);

        $this->post('/rrhh/propinas', ['employee_id' => $empleado->id, 'fecha' => '2026-11-05', 'monto' => 500])->assertRedirect();

        $propina = \App\Models\Propina::first();
        $this->assertNotNull($propina);
        $this->assertAsiento([
            ['1.1.1.3', 500, 0],
            ['2.1.6', 0, 500],
        ], AsientoContable::findOrFail($propina->asiento_contable_id), 'PRO');
    }

    // =====================================================================
    // C7 — ARQUEO CON FALTANTE (Y SOBRANTE)
    // =====================================================================

    /** Cierra el turno de un admin (que registra el monto físico) con su propio PIN. */
    protected function cerrarArqueoComoAdmin(float $apertura, float $fisico): SesionCaja
    {
        $admin = $this->crearUsuario('admin@t.com', 'admin', 'Administrador', ['pin_seguridad' => Hash::make('1234')]);
        $this->actingAs($admin);
        $sesion = SesionCaja::create([
            'user_id' => $admin->id, 'monto_apertura' => $apertura, 'estado' => 'abierta', 'fecha_apertura' => now(),
        ]);

        // Fase D: un cierre con diferencia exige motivo (dato de entrada nuevo; los montos y asientos no cambian).
        // CAJ-01: el conteo es obligatorio en ambas monedas (aquí sin dólares); los montos y asientos no cambian.
        $this->post('/caja/cerrar', ['monto_fisico' => $fisico, 'monto_fisico_usd' => 0, 'motivo' => 'Caracterización del arqueo', 'pin_supervisor' => '1234'])->assertSessionHas('success');

        return $sesion->fresh();
    }

    public function test_c7a_arqueo_con_faltante_va_a_7_4_contra_caja(): void
    {
        $sesion = $this->cerrarArqueoComoAdmin(1000, 900);

        $this->assertSame(-100.0, (float) $sesion->diferencia);
        $this->assertAsiento([
            ['7.4', 100, 0],
            ['1.1.1', 0, 100],
        ], $this->asiento('ARQ', 'caja', $sesion->id), 'ARQ faltante');
    }

    public function test_c7b_arqueo_con_sobrante_va_a_7_3_contra_caja(): void
    {
        $sesion = $this->cerrarArqueoComoAdmin(1000, 1150);

        $this->assertSame(150.0, (float) $sesion->diferencia);
        $this->assertAsiento([
            ['1.1.1', 150, 0],
            ['7.3', 0, 150],
        ], $this->asiento('ARQ', 'caja', $sesion->id), 'ARQ sobrante');
    }

    // =====================================================================
    // C8 — CAMBIO DE DIVISAS
    // =====================================================================

    protected function operarCambio(string $tipo, float $usd, float $tasa): OperacionCambio
    {
        $this->post('/mesa-cambio/operar', [
            'tipo' => $tipo, 'monto_usd' => $usd, 'tasa_aplicada' => $tasa,
            'origen_tipo' => 'sesion', 'origen_id' => $this->caja->id,
            'destino_tipo' => 'sesion', 'destino_id' => $this->caja->id,
        ])->assertSessionHas('success');

        return OperacionCambio::orderByDesc('id')->firstOrFail();
    }

    public function test_c8a_compra_de_dolares(): void
    {
        $op = $this->operarCambio('compra', 100, 36.8);

        $this->assertAsiento([
            ['1.1.1.2', 3680, 0],
            ['1.1.1', 0, 3680],
        ], $this->asiento('CAM', 'mesa_cambio', $op->id), 'CAM compra');

        $saldo = $this->saldoUsdCaja();
        $this->assertSame(100.0, (float) $saldo->saldo_actual);
        $this->assertSame(36.8, (float) $saldo->costo_promedio_ponderado);
    }

    public function test_c8b_venta_de_dolares_con_ganancia_va_a_4_6(): void
    {
        $this->operarCambio('compra', 100, 36.8);
        $op = $this->operarCambio('venta', 100, 37.2);

        $this->assertAsiento([
            ['1.1.1', 3720, 0],
            ['1.1.1.2', 0, 3680],   // a costo promedio (valor libro)
            ['4.6', 0, 40],
        ], $this->asiento('CAM', 'mesa_cambio', $op->id), 'CAM venta con ganancia');
        $this->assertSame(0.0, (float) $this->saldoUsdCaja()->saldo_actual);
    }

    public function test_c8c_venta_de_dolares_con_perdida_va_a_7_5(): void
    {
        $this->operarCambio('compra', 100, 36.8);
        $op = $this->operarCambio('venta', 100, 36.5);

        $this->assertAsiento([
            ['1.1.1', 3650, 0],
            ['7.5', 30, 0],
            ['1.1.1.2', 0, 3680],
        ], $this->asiento('CAM', 'mesa_cambio', $op->id), 'CAM venta con pérdida');
        $this->assertSame(0.0, (float) $this->saldoUsdCaja()->saldo_actual);
    }

    // =====================================================================
    // T1 / T2 — TOTALES DE ESTADO DE RESULTADOS Y BALANCE
    // =====================================================================

    /**
     * Un mes completo con los flujos C1a, C5a, C6a, C7a y C8b, más un asiento
     * `cierre_fiscal` sintético (D 4.1 / H 3.2 por 1000) para comprobar su trato.
     *
     * Movimientos del mes (calculados a mano):
     *  Compra     D 1.1.4 500 | D 1.1.5 800 | D 1.1.7 195 | H 2.1.1 1495
     *  Venta      D 1.1.1 1300 | H 4.1 1000 | H 4.4 300
     *  Costos     D 5.2 20 / H 1.1.5 20 | D 5.1 50 / H 1.1.4 50
     *  Propina    D 1.1.1.3 500 / H 2.1.6 500
     *  Nómina     D 6.7 10000 | D 5.3 3000 | D 2.1.6 500 | H 1.1.6 2000 | H 2.1.5 910 | H 1.1.1.3 500 | H 1.1.2.1 10090
     *  Cambio     D 1.1.1.2 3680 / H 1.1.1 3680 ; D 1.1.1 3720 / H 1.1.1.2 3680 | H 4.6 40
     *  Arqueo     D 7.4 100 / H 1.1.1 100
     *  Cierre     D 4.1 1000 / H 3.2 1000
     *
     * Nota: el anticipo (1.1.6) y los fondos bancarios quedan en saldo negativo porque
     * el escenario no registra el desembolso del adelanto ni fondea el banco. No afecta
     * el cuadre; lo que se fija es el comportamiento de los reportes.
     */
    protected function montarMes(): void
    {
        $this->crearShampoo();
        $this->crearTinte();
        $this->comprar([
            ['id' => $this->shampoo->id, 'cantidad' => 10, 'costo' => 50, 'impuesto_porcentaje' => 15],
            ['id' => $this->tinte->id, 'cantidad' => 4, 'costo' => 200, 'impuesto_porcentaje' => 15],
        ]);
        $this->servicio = Servicio::create(['name' => 'Tinte y Peinado', 'price' => 1000, 'duration' => 60, 'is_active' => true]);
        FormulaServicio::create(['service_id' => $this->servicio->id, 'item_id' => $this->tinte->id, 'quantity_used' => 100]);

        $this->vender(['cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar']);

        [$empleado] = $this->montarNomina();
        $this->procesarNomina($empleado);

        $this->operarCambio('compra', 100, 36.8);
        $this->operarCambio('venta', 100, 37.2);

        $base = (int) DB::table('monedas')->where('es_base', true)->value('id');
        $periodo = app(\App\Services\ContabilidadService::class)->periodoParaFecha(now());
        $cierre = AsientoContable::create([
            'numero_asiento' => 'CIERRE-CARACTERIZACION', 'fecha' => '2026-11-30', 'concepto' => 'Cierre sintético',
            'modulo_origen' => 'cierre_fiscal', 'periodo_id' => $periodo->id, 'usuario_id' => $this->alvaro->id,
        ]);
        foreach ([['4.1', 1000, 0], ['3.2', 0, 1000]] as [$codigo, $debe, $haber]) {
            DB::table('detalle_asientos')->insert([
                'asiento_id' => $cierre->id, 'cuenta_id' => DB::table('cuentas_contables')->where('codigo', $codigo)->value('id'),
                'moneda_id' => $base, 'debe' => $debe, 'haber' => $haber, 'descripcion' => 'Cierre sintético',
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // El arqueo cambia de usuario al final.
        $this->cerrarArqueoComoAdmin(1000, 900);
    }

    protected function resultados(string $mes): array
    {
        $d = app(ContabilidadController::class)->resultados(Request::create('/contabilidad/resultados', 'GET', ['mes' => $mes]))->getData();
        $porCuenta = [];
        foreach ($d['cuentasResultados'] as $c) {
            $s = round((float) $c->saldo_final, 2);
            if ($s != 0.0) {
                $porCuenta[$c->codigo] = $s;
            }
        }
        ksort($porCuenta);

        return [
            'ingresos' => round((float) $d['ingresos'], 2),
            'costos' => round((float) $d['costos'], 2),
            'gastos' => round((float) $d['gastosOperativos'], 2),
            'otros' => round((float) $d['otrosEgresos'], 2),
            'utilidad_bruta' => round((float) $d['utilidadBruta'], 2),
            'utilidad_operativa' => round((float) $d['utilidadOperativa'], 2),
            'utilidad_neta' => round((float) $d['utilidadNeta'], 2),
            'por_cuenta' => $porCuenta,
        ];
    }

    public function test_t1_totales_del_estado_de_resultados_por_mes(): void
    {
        $this->montarMes();

        $esperado = [
            'ingresos' => 1340.0,          // 4.1 1000 + 4.4 300 + 4.6 40 (el cierre fiscal se excluye)
            'costos' => 3070.0,            // 5.1 50 + 5.2 20 + 5.3 3000
            'gastos' => 10000.0,           // 6.7
            'otros' => 100.0,              // 7.4
            'utilidad_bruta' => -1730.0,
            'utilidad_operativa' => -11730.0,
            'utilidad_neta' => -11830.0,
            'por_cuenta' => ['4.1' => 1000.0, '4.4' => 300.0, '4.6' => 40.0, '5.1' => 50.0, '5.2' => 20.0, '5.3' => 3000.0, '6.7' => 10000.0, '7.4' => 100.0],
        ];

        $this->assertSame($esperado, $this->resultados('2026-11'));
        $this->assertSame($esperado, $this->resultados('todo'), 'El histórico coincide: no hay otros meses con movimiento.');

        $vacio = $this->resultados('2026-10');
        $this->assertSame(0.0, $vacio['utilidad_neta']);
        $this->assertSame([], $vacio['por_cuenta']);
    }

    public function test_t2_totales_del_balance_y_utilidad_del_ejercicio(): void
    {
        $this->montarMes();

        $d = app(PeriodoContableController::class)->balanceGeneral(Request::create('/contabilidad/balance', 'GET', ['fecha_corte' => '2026-11-30']))->getData();

        $saldos = [];
        foreach (['cuentasActivoConSaldo', 'cuentasPasivoConSaldo', 'cuentasPatrimonioConSaldo'] as $grupo) {
            foreach ($d[$grupo] as $c) {
                $saldos[$c->codigo] = round((float) $c->saldo_calculado, 2);
            }
        }
        ksort($saldos);

        $this->assertSame([
            '1.1.1' => 1240.0,       // 1300 − 3680 + 3720 − 100
            '1.1.2.1' => -10090.0,   // neto de nómina sin fondeo previo
            '1.1.4' => 450.0,        // 500 − 50
            '1.1.5' => 780.0,        // 800 − 20
            '1.1.6' => -2000.0,      // anticipo amortizado sin desembolso previo
            '1.1.7' => 195.0,
            '2.1.1' => 1495.0,
            '2.1.5' => 910.0,
            '3.2' => 1000.0,         // cierre fiscal sintético
            '3.99' => -12830.0,      // utilidad del ejercicio calculada, ya sin los 1000 trasladados a 3.2
        ], $saldos);

        $this->assertSame(-9425.0, round((float) $d['totalActivo'], 2));
        $this->assertSame(2405.0, round((float) $d['totalPasivo'], 2));
        $this->assertSame(-11830.0, round((float) $d['totalPatrimonio'], 2));
        $this->assertSame(
            round((float) $d['totalActivo'], 2),
            round((float) $d['totalPasivo'] + (float) $d['totalPatrimonio'], 2),
            'Activo = Pasivo + Patrimonio.'
        );
    }
}
