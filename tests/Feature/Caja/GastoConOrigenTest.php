<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\CuentaContable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioOperaciones;
use Tests\Support\FondosDeOrigen;
use Tests\TestCase;

/**
 * Fase 3, commit 11: el gasto contable (POST /contabilidad/gasto) indica de qué caja o cuenta bancaria sale, se rechaza
 * sin fondos y se asienta contra la cuenta contable del origen real. Antes: efectivo acreditaba 1.1.1 sin tocar ninguna
 * caja (el arqueo mostraba un faltante) y «banco» acreditaba 1.1.2.1 fijo sin mover ningún saldo bancario.
 */
class GastoConOrigenTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones, FondosDeOrigen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // Álvaro con caja abierta: C$ 5,000
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function gasto(array $extra = [])
    {
        return $this->post('/contabilidad/gasto', $extra + ['descripcion' => 'Pago de agua', 'monto' => 320.5,
            'cuenta_id' => CuentaContable::where('codigo', '6.9')->value('id'), 'metodo_pago' => 'efectivo']);
    }

    private function asientoGasto(): AsientoContable
    {
        return AsientoContable::where('modulo_origen', 'gastos')->sole();
    }

    public function test_en_efectivo_sale_de_la_caja_de_quien_registra(): void
    {
        $this->gasto()->assertSessionHasNoErrors()->assertSessionHas('success');

        $asiento = $this->asientoGasto();
        $salida = $this->salidaDeCaja('gasto', $asiento->id);
        $this->assertSame($this->caja->id, (int) $salida->sesion_caja_id);
        $this->assertEquals(320.5, $salida->monto);
        $this->assertEquals(4679.5, $this->esperadoNio($this->caja), 'El arqueo descuenta el gasto.');
        $this->assertSame([['6.9', 320.5, 0.0], ['1.1.1', 0.0, 320.5]], $this->lineasAsiento($asiento->id));
    }

    public function test_por_banco_sale_de_la_cuenta_elegida_y_usa_su_cuenta_contable(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 1000);

        $this->gasto(['metodo_pago' => 'banco', 'cuenta_bancaria_id' => $bac->id])->assertSessionHasNoErrors()->assertSessionHas('success');

        $asiento = $this->asientoGasto();
        $this->assertEquals(679.5, $bac->fresh()->saldo_actual);
        $retiro = $this->retiroBancario('gasto', $asiento->id);
        $this->assertEquals(320.5, $retiro->monto);
        $this->assertSame($asiento->id, (int) $retiro->asiento_contable_id);
        // Antes: 'banco' acreditaba 1.1.2.1 (LAFISE) fijo; ahora la cuenta contable de la cuenta elegida.
        $this->assertSame([['6.9', 320.5, 0.0], ['1.1.2.2', 0.0, 320.5]], $this->lineasAsiento($asiento->id));
        $this->assertEquals(5000, $this->esperadoNio($this->caja), 'La caja no se toca.');
    }

    public function test_por_banco_sin_cuenta_elegida_se_rechaza_sin_efectos(): void
    {
        $this->gasto(['metodo_pago' => 'bac'])->assertSessionHasErrors(['error' => 'Indique la cuenta bancaria de la que sale el dinero. No se registró nada.']);

        $this->assertSame(0, DB::table('asientos_contables')->where('modulo_origen', 'gastos')->count());
        $this->sinSalidas('gasto');
    }

    public function test_por_banco_sin_fondos_se_rechaza_sin_efectos(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 300);

        $this->gasto(['metodo_pago' => 'bac', 'cuenta_bancaria_id' => $bac->id])->assertSessionHasErrors('error');

        $this->assertEquals(300, $bac->fresh()->saldo_actual);
        $this->assertSame(0, DB::table('asientos_contables')->where('modulo_origen', 'gastos')->count());
        $this->sinSalidas('gasto');
    }

    public function test_en_efectivo_sin_fondos_en_la_caja_se_rechaza(): void
    {
        $chica = $this->cajaAbierta('recep-gst@t.com', 100);

        $this->gasto(['sesion_caja_id' => $chica->id])
            ->assertSessionHasErrors(['error' => 'Fondos insuficientes en la caja #'.$chica->id.': disponible C$ 100.00, se necesitan C$ 320.50. No se registró nada.']);

        $this->sinSalidas('gasto');
    }

    public function test_una_cuenta_de_otro_banco_o_en_dolares_se_rechaza(): void
    {
        $lafise = $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1', 1000);
        $usd = $this->cuentaBancaria('BAC', 'USD', '1.1.2.3', 1000);

        $this->gasto(['metodo_pago' => 'bac', 'cuenta_bancaria_id' => $lafise->id])->assertSessionHasErrors('error');
        $this->gasto(['metodo_pago' => 'bac', 'cuenta_bancaria_id' => $usd->id])->assertSessionHasErrors('error');

        $this->assertEquals(1000, $lafise->fresh()->saldo_actual);
        $this->assertEquals(1000, $usd->fresh()->saldo_actual);
        $this->sinSalidas('gasto');
    }
}
