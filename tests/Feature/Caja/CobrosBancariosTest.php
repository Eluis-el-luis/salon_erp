<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\Banco;
use App\Models\Cliente;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\MovimientoBancario;
use App\Models\Pago;
use App\Models\Servicio;
use App\Models\Venta;
use App\Services\AprobacionService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 2a (2026-12-23): las ventas y los cobros con tarjeta o transferencia (métodos `bac` y `lafise`) y sus anulaciones
 * mueven el saldo de la cuenta bancaria REAL, crean su MovimientoBancario y se asientan en la cuenta contable de esa
 * cuenta bancaria. La cuenta sale de la tabla configurable `metodo_pago_cuentas` (método + moneda); si falta, el cobro
 * se rechaza con un mensaje claro y nunca se usa otra cuenta por defecto. Antes: solo el asiento, contra códigos fijos
 * (1.1.2.2 / 1.1.2.1) aunque el pago fuera en dólares, sin saldo ni libro bancario.
 */
class CobrosBancariosTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN = '4826';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // Álvaro con caja abierta: C$ 5,000
        $this->prepararInventarioParaVender();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN)]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function cuentaBancaria(string $banco, string $moneda, string $codigoContable, float $saldo = 0): CuentaBancaria
    {
        $b = Banco::firstOrCreate(['codigo' => $banco], ['nombre' => $banco.' prueba', 'activo' => true]);

        return CuentaBancaria::create([
            'banco_id' => $b->id, 'numero_cuenta' => $banco.'-'.$moneda.'-'.bin2hex(random_bytes(3)), 'tipo_cuenta' => 'Corriente',
            'alias' => $banco.' '.$moneda, 'moneda_id' => DB::table('monedas')->where('codigo', $moneda)->value('id'),
            'cuenta_contable_id' => CuentaContable::where('codigo', $codigoContable)->firstOrFail()->id, 'saldo_actual' => $saldo, 'activa' => true,
        ]);
    }

    private function asignar(string $metodo, string $moneda, CuentaBancaria $cuenta): void
    {
        DB::table('metodo_pago_cuentas')->insert([
            'metodo' => $metodo, 'moneda' => $moneda, 'cuenta_bancaria_id' => $cuenta->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<int, array{string, float, float}> */
    private function lineas(AsientoContable $asiento): array
    {
        return DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $asiento->id)->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
    }

    /**
     * Venta de un servicio SIN fórmula con el contrato de anulación documentada (V2): la restitución heredada está
     * bloqueada siempre (contención H04, ajena a esta fase), así que la anulación se prueba por el camino vigente.
     */
    private function venderSinInventario(array $pagos): int
    {
        config(['salon.inventory_fractional_v2' => true]);
        $corte = Servicio::create(['name' => 'Corte sin insumos', 'price' => 1300, 'duration' => 30, 'is_active' => true]);

        return $this->vender(['cart' => [['id' => $corte->id, 'precio_c' => 1300, 'quantity' => 1, 'type' => 'servicio']],
            'discount' => 0, 'action' => 'pagar', 'payments' => $pagos]);
    }

    /** Datos de la anulación documentada (motivo, PIN y la evidencia que exige AnulacionVentaService). */
    private function anulacion(): array
    {
        return ['motivo' => 'Cobro duplicado de prueba', 'pin_supervisor' => self::PIN, 'inventory_intent' => 'sin_restitucion',
            'execution_declaration' => 'prestada', 'execution_reference' => 'CONST-2A', 'execution_description' => 'Atención constatada en la prueba',
            'execution_verified_on' => today()->toDateString(), 'execution_confirmed' => '1'];
    }

    private function ing(int $ventaId): AsientoContable
    {
        return AsientoContable::where('numero_asiento', 'like', 'ING-%')->where('referencia_id', $ventaId)->where('modulo_origen', 'ventas')->sole();
    }

    public function test_la_venta_con_tarjeta_sube_el_saldo_crea_el_movimiento_y_usa_la_cuenta_real(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2');
        $this->asignar('bac', 'NIO', $bac);

        $id = $this->vender(['cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]]]);

        $this->assertEquals(1300, $bac->fresh()->saldo_actual, 'La tarjeta entra por el total a la cuenta bancaria.');
        $pago = Pago::where('venta_id', $id)->sole();
        $this->assertSame($bac->id, (int) $pago->cuenta_bancaria_id, 'El pago guarda la cuenta bancaria que lo recibió.');
        $mov = MovimientoBancario::where('cuenta_bancaria_id', $bac->id)->sole();
        $this->assertSame('deposito', $mov->tipo);
        $this->assertEquals(1300, $mov->monto);
        $this->assertSame('pagos', $mov->modulo_origen);
        $this->assertSame($pago->id, (int) $mov->referencia_id);
        $this->assertSame('pendiente', $mov->estado_conciliacion);
        $ing = $this->ing($id);
        $this->assertSame($ing->id, (int) $mov->asiento_contable_id, 'El movimiento queda ligado al asiento de la venta.');
        $this->assertSame(['1.1.2.2', 1300.0, 0.0], $this->lineas($ing)[0]);
    }

    public function test_la_tarjeta_en_dolares_entra_a_la_cuenta_en_dolares_y_a_su_cuenta_contable(): void
    {
        $this->asignar('bac', 'NIO', $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2'));
        $bacUsd = $this->cuentaBancaria('BAC', 'USD', '1.1.2.3');
        $this->asignar('bac', 'USD', $bacUsd);

        // US$ 25 a 40 = C$ 1,000 exactos.
        $id = $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'usd', 'monto' => 25, 'tasa' => 40]]]);

        $this->assertEquals(25, $bacUsd->fresh()->saldo_actual, 'El saldo de la cuenta en dólares sube en dólares.');
        $mov = MovimientoBancario::where('cuenta_bancaria_id', $bacUsd->id)->sole();
        $this->assertEquals(25, $mov->monto);
        $this->assertSame((int) $bacUsd->moneda_id, (int) $mov->moneda_id);
        $this->assertSame(['1.1.2.3', 1000.0, 0.0], $this->lineas($this->ing($id))[0], 'Antes iba a 1.1.2.2 (córdobas) aunque fuera en dólares.');
    }

    public function test_sin_cuenta_configurada_para_el_metodo_y_la_moneda_se_rechaza_sin_efectos(): void
    {
        // Solo BAC en córdobas: un cobro BAC en dólares no tiene cuenta y no cae en la de córdobas.
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2');
        $this->asignar('bac', 'NIO', $bac);
        $ventas = Venta::count();

        $r = $this->postJson('/sales', ['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'usd', 'monto' => 25, 'tasa' => 40]]]);

        $r->assertStatus(422);
        $this->assertStringContainsString('No hay una cuenta bancaria configurada para cobros BAC en USD', $r->json('error'));
        $this->assertSame($ventas, Venta::count());
        $this->assertSame(0, MovimientoBancario::count());
        $this->assertEquals(0, $bac->fresh()->saldo_actual);
    }

    public function test_una_asignacion_a_una_cuenta_de_otra_moneda_se_rechaza(): void
    {
        $this->asignar('lafise', 'USD', $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1'));

        $r = $this->postJson('/sales', ['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'lafise', 'moneda' => 'usd', 'monto' => 25, 'tasa' => 40]]]);

        $r->assertStatus(422);
        $this->assertStringContainsString('no es en USD', $r->json('error'));
        $this->assertSame(0, MovimientoBancario::count());
    }

    public function test_el_cobro_de_un_credito_por_transferencia_mueve_el_banco_real(): void
    {
        $lafise = $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1');
        $this->asignar('lafise', 'NIO', $lafise);
        $cliente = Cliente::create(['name' => 'Cliente Crédito']);
        $id = $this->vender(['cart' => $this->carritoServicioMasProducto(), 'discount' => 0, 'action' => 'credito', 'client_id' => $cliente->id]);

        $this->postJson("/ventas/{$id}/cobrar", ['payments' => [['metodo' => 'lafise', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]]])->assertOk();

        $this->assertEquals(1300, $lafise->fresh()->saldo_actual);
        $mov = MovimientoBancario::where('cuenta_bancaria_id', $lafise->id)->sole();
        $cob = AsientoContable::where('numero_asiento', 'like', 'COB-%')->where('referencia_id', $id)->sole();
        $this->assertSame($cob->id, (int) $mov->asiento_contable_id);
        $this->assertSame([['1.1.2.1', 1300.0, 0.0], ['1.1.3', 0.0, 1300.0]], $this->lineas($cob));
    }

    public function test_la_anulacion_devuelve_desde_la_misma_cuenta_bancaria(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2');
        $this->asignar('bac', 'NIO', $bac);
        $id = $this->venderSinInventario([['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]]);

        $this->post('/ventas/'.$id.'/anular', $this->anulacion())->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, Venta::find($id)->status);
        $this->assertEquals(0, $bac->fresh()->saldo_actual, 'La devolución sale del mismo banco.');
        $devolucion = MovimientoBancario::where('cuenta_bancaria_id', $bac->id)->where('tipo', 'retiro')->sole();
        $this->assertEquals(1300, $devolucion->monto);
        $this->assertSame('pagos', $devolucion->modulo_origen);
        $rev = AsientoContable::where('numero_asiento', 'REV-'.$this->ing($id)->numero_asiento)->sole();
        $this->assertSame($rev->id, (int) $devolucion->asiento_contable_id, 'La devolución queda ligada al asiento REV.');
        $this->assertContains(['1.1.2.2', 0.0, 1300.0], $this->lineas($rev));
    }

    public function test_la_anulacion_se_rechaza_si_el_banco_no_tiene_fondos_para_devolver(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2');
        $this->asignar('bac', 'NIO', $bac);
        $id = $this->venderSinInventario([['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1300, 'tasa' => 1]]);
        $bac->update(['saldo_actual' => 1000]);   // el banco ya no tiene los 1,300 (fixture: salidas no registradas)

        $this->post('/ventas/'.$id.'/anular', $this->anulacion())
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'no tiene fondos para devolver C$ 1,300.00'));

        $this->assertSame(Venta::ESTADO_PAGADA, Venta::find($id)->status);
        $this->assertEquals(1000, $bac->fresh()->saldo_actual);
        $this->assertSame(0, MovimientoBancario::where('tipo', 'retiro')->count());
        $this->assertSame(0, AsientoContable::where('numero_asiento', 'like', 'REV-%')->count());
    }

    public function test_la_venta_retenida_con_tarjeta_mueve_el_banco_al_aprobarse(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2');
        $this->asignar('bac', 'NIO', $bac);
        $recepcion = $this->crearUsuario('recep-banco@t.com', 'recepcion', 'Recepción / Caja');
        DB::table('cash_sessions')->insert(['user_id' => $recepcion->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($recepcion);
        $id = $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]]]);
        $this->assertEquals(0, $bac->fresh()->saldo_actual, 'Retenida: sin efectos hasta aprobar.');

        $this->actingAs($this->alvaro);
        app(AprobacionService::class)->aprobarVenta($id, $this->alvaro->id);

        $this->assertEquals(1000, $bac->fresh()->saldo_actual);
        $this->assertSame($this->ing($id)->id, (int) MovimientoBancario::where('cuenta_bancaria_id', $bac->id)->sole()->asiento_contable_id);
    }

    public function test_una_venta_retenida_sin_cuenta_configurada_se_rechaza_al_crearla(): void
    {
        $recepcion = $this->crearUsuario('recep-banco2@t.com', 'recepcion', 'Recepción / Caja');
        DB::table('cash_sessions')->insert(['user_id' => $recepcion->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now(), 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($recepcion);
        $ventas = Venta::count();

        $this->postJson('/sales', ['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]]])->assertStatus(422);

        $this->assertSame($ventas, Venta::count(), 'No se retiene una venta que no se podría aprobar.');
    }
}
