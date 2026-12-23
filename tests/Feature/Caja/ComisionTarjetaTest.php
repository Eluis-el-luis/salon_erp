<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\Banco;
use App\Models\CuentaBancaria;
use App\Models\CuentaContable;
use App\Models\Moneda;
use App\Models\MovimientoBancario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 2c (2026-12-23): la venta con tarjeta entra a la cuenta bancaria por el TOTAL cobrado al cliente; la comisión del
 * procesador no se descuenta en la venta: se registra después, cuando el banco la aplica, como cargo bancario (CBA-*,
 * gasto 6.9), con su aviso de saldo negativo intacto.
 *
 * En una cuenta en dólares el cargo y el abono se asientan en córdobas a la tasa oficial del día del movimiento (antes
 * se asentaba el monto en dólares como si fueran córdobas: US$ 0.75 de comisión quedaban como C$ 0.75). Sin tasa
 * oficial de ese día se rechaza sin efectos.
 */
class ComisionTarjetaTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // 2026-11-20, Álvaro con caja abierta
        $this->prepararInventarioParaVender();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function cuentaBancaria(string $moneda, string $codigoContable): CuentaBancaria
    {
        return CuentaBancaria::create([
            'banco_id' => Banco::firstOrCreate(['codigo' => 'BAC'], ['nombre' => 'BAC prueba', 'activo' => true])->id,
            'numero_cuenta' => 'BAC-COM-'.$moneda.'-'.bin2hex(random_bytes(3)), 'tipo_cuenta' => 'Corriente', 'alias' => 'BAC '.$moneda,
            'moneda_id' => Moneda::idPorCodigo($moneda), 'cuenta_contable_id' => CuentaContable::where('codigo', $codigoContable)->firstOrFail()->id,
            'saldo_actual' => 0, 'activa' => true,
        ]);
    }

    private function asignar(string $moneda, CuentaBancaria $cuenta): void
    {
        DB::table('metodo_pago_cuentas')->insert(['metodo' => 'bac', 'moneda' => $moneda, 'cuenta_bancaria_id' => $cuenta->id, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function tasaOficial(float $venta): void
    {
        DB::table('tipos_cambio')->insert([
            'fecha' => now()->toDateString(), 'moneda_origen_id' => Moneda::idPorCodigo('USD'), 'moneda_destino_id' => Moneda::idPorCodigo('NIO'),
            'tasa_compra' => $venta - 0.3, 'tasa_venta' => $venta, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function movimientoDirecto(string $tipo, CuentaBancaria $cuenta, float $monto, string $codigo, array $extra = [])
    {
        return $this->post('/bancos/'.$tipo, ['cuenta_bancaria_id' => $cuenta->id, 'cuenta_contable_id' => CuentaContable::where('codigo', $codigo)->value('id'),
            'monto' => $monto, 'concepto' => $tipo === 'cargo' ? 'Comisión POS BAC' : 'Intereses BAC'] + $extra);
    }

    /** @return array<int, array{string, float, float}> */
    private function lineas(int $asientoId): array
    {
        return DB::table('detalle_asientos')->join('cuentas_contables', 'cuentas_contables.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $asientoId)->orderBy('detalle_asientos.id')->get()
            ->map(fn ($l) => [$l->codigo, (float) $l->debe, (float) $l->haber])->all();
    }

    private function ultimoMovimiento(CuentaBancaria $cuenta): MovimientoBancario
    {
        return MovimientoBancario::where('cuenta_bancaria_id', $cuenta->id)->orderByDesc('id')->first();
    }

    public function test_la_tarjeta_entra_por_el_total_y_la_comision_se_registra_despues_como_cargo(): void
    {
        $bac = $this->cuentaBancaria('NIO', '1.1.2.2');
        $this->asignar('NIO', $bac);

        $id = $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'nio', 'monto' => 1000, 'tasa' => 1]]]);

        $ing = AsientoContable::where('numero_asiento', 'like', 'ING-%')->where('modulo_origen', 'ventas')->where('referencia_id', $id)->sole();
        $this->assertSame([['1.1.2.2', 1000.0, 0.0], ['4.1', 0.0, 1000.0]], $this->lineas($ing->id), 'La venta no descuenta comisión: entra el total.');
        $this->assertEquals(1000, $bac->fresh()->saldo_actual);

        // Cuando el banco aplica la comisión (3 %), se registra como cargo bancario al gasto 6.9.
        $this->movimientoDirecto('cargo', $bac, 30, '6.9')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertEquals(970, $bac->fresh()->saldo_actual);
        $cargo = $this->ultimoMovimiento($bac);
        $this->assertSame('cargo', $cargo->tipo);
        $this->assertSame('cargos_bancarios', $cargo->modulo_origen);
        $this->assertSame([['6.9', 30.0, 0.0], ['1.1.2.2', 0.0, 30.0]], $this->lineas((int) $cargo->asiento_contable_id));
    }

    public function test_la_comision_de_una_cuenta_en_dolares_se_asienta_a_la_tasa_oficial(): void
    {
        $this->asignar('NIO', $this->cuentaBancaria('NIO', '1.1.2.2'));
        $usd = $this->cuentaBancaria('USD', '1.1.2.3');
        $this->asignar('USD', $usd);
        $this->tasaOficial(36.80);

        $this->vender(['cart' => $this->carritoSoloServicio(), 'discount' => 0, 'action' => 'pagar',
            'payments' => [['metodo' => 'bac', 'moneda' => 'usd', 'monto' => 25, 'tasa' => 40]]]);
        $this->assertEquals(25, $usd->fresh()->saldo_actual, 'La tarjeta en dólares entra por el total, en dólares.');

        $this->movimientoDirecto('cargo', $usd, 0.75, '6.9')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertEquals(24.25, $usd->fresh()->saldo_actual, 'El saldo de la cuenta baja en dólares.');
        // US$ 0.75 x 36.80 = C$ 27.60 (antes: C$ 0.75).
        $this->assertSame([['6.9', 27.6, 0.0], ['1.1.2.3', 0.0, 27.6]], $this->lineas((int) $this->ultimoMovimiento($usd)->asiento_contable_id));
    }

    public function test_el_abono_de_una_cuenta_en_dolares_se_asienta_a_la_tasa_oficial(): void
    {
        $usd = $this->cuentaBancaria('USD', '1.1.2.3');
        $this->tasaOficial(36.80);

        $this->movimientoDirecto('abono', $usd, 2, '4.7')->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertEquals(2, $usd->fresh()->saldo_actual);
        $this->assertSame([['1.1.2.3', 73.6, 0.0], ['4.7', 0.0, 73.6]], $this->lineas((int) $this->ultimoMovimiento($usd)->asiento_contable_id));
    }

    public function test_sin_tasa_oficial_del_dia_un_cargo_en_dolares_se_rechaza_sin_efectos(): void
    {
        $usd = $this->cuentaBancaria('USD', '1.1.2.3');
        $usd->update(['saldo_actual' => 10]);
        $asientos = DB::table('asientos_contables')->count();

        $this->movimientoDirecto('cargo', $usd, 0.75, '6.9')
            ->assertSessionHasErrors(['error' => 'No hay tasa oficial del dólar registrada para el 20/11/2026: regístrela en la Mesa de Cambio antes de registrar un movimiento de una cuenta en dólares.']);

        $this->assertEquals(10, $usd->fresh()->saldo_actual);
        $this->assertSame(0, MovimientoBancario::where('cuenta_bancaria_id', $usd->id)->count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count());
    }

    public function test_el_cargo_en_dolares_que_deja_saldo_negativo_conserva_su_aviso(): void
    {
        $usd = $this->cuentaBancaria('USD', '1.1.2.3');
        $this->tasaOficial(36.80);

        $this->movimientoDirecto('cargo', $usd, 1, '6.9')->assertSessionHasErrors('error');
        $this->assertSame(0, MovimientoBancario::where('cuenta_bancaria_id', $usd->id)->count());

        $this->movimientoDirecto('cargo', $usd, 1, '6.9', ['confirmar_saldo_negativo' => '1'])->assertSessionHas('success');
        $this->assertEquals(-1, $usd->fresh()->saldo_actual);
        $this->assertSame([['6.9', 36.8, 0.0], ['1.1.2.3', 0.0, 36.8]], $this->lineas((int) $this->ultimoMovimiento($usd)->asiento_contable_id));
    }
}
