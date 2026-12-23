<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\RetiroPropietario;
use App\Services\DivisaService;
use App\Services\FondosService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioOperaciones;
use Tests\Support\FondosDeOrigen;
use Tests\TestCase;

/**
 * Fase 3, commit 12: el retiro del propietario indica su caja o cuenta bancaria de origen, se rechaza sin fondos y, en
 * dólares, se convierte (decisión 3 del arqueo): patrimonio 3.3 a la tasa oficial del día; los dólares salen del origen
 * a su valor en libros (costo promedio de la caja; en banco, la tasa oficial); la diferencia va a 4.6 o 7.5. Antes: el
 * asiento posteaba los dólares como córdobas (US$ 20 -> C$ 20) y «banco» acreditaba 1.1.2.1 fijo sin mover saldo.
 */
class RetiroConOrigenTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones, FondosDeOrigen;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // 2026-11-20, Álvaro con caja abierta: C$ 5,000
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function retiro(array $extra = [])
    {
        return $this->post('/retiros', $extra + ['fecha' => '2026-11-20', 'monto' => 750, 'moneda' => 'nio', 'metodo_pago' => 'efectivo', 'concepto' => 'Retiro quincenal']);
    }

    private function dolaresEnCaja(float $usd, float $costo): void
    {
        app(DivisaService::class)->ingresarDivisas('USD', FondosService::SESION, $this->caja->id, $usd, $costo);
    }

    private function asientoRet(): AsientoContable
    {
        return AsientoContable::where('modulo_origen', 'retiros')->sole();
    }

    public function test_en_cordobas_sale_de_la_caja_y_va_contra_patrimonio(): void
    {
        $this->retiro()->assertSessionHasNoErrors()->assertSessionHas('success');

        $retiro = RetiroPropietario::sole();
        $this->assertEquals(750, $retiro->monto_nio);
        $this->assertNull($retiro->tasa_oficial);
        $this->assertEquals(750, $this->salidaDeCaja('retiro_propietario', $retiro->id)->monto);
        $this->assertEquals(4250, $this->esperadoNio($this->caja));
        $this->assertSame([['3.3', 750.0, 0.0], ['1.1.1', 0.0, 750.0]], $this->lineasAsiento($this->asientoRet()->id));
    }

    public function test_en_dolares_de_la_caja_patrimonio_a_tasa_oficial_y_ganancia_cambiaria(): void
    {
        $this->dolaresEnCaja(100, 36.50);
        $this->tasaOficialDelDia(36.80);

        $this->retiro(['moneda' => 'usd', 'monto' => 20])->assertSessionHasNoErrors()->assertSessionHas('success');

        $retiro = RetiroPropietario::sole();
        $this->assertEquals(36.80, $retiro->tasa_oficial);
        $this->assertEquals(736, $retiro->monto_nio, 'US$ 20 x 36.80.');
        // Antes: [3.3 20, 1.1.1 20]. Ahora: patrimonio a la oficial, dólares al costo (730), diferencia 6 a 4.6.
        $this->assertSame([['3.3', 736.0, 0.0], ['1.1.1.2', 0.0, 730.0], ['4.6', 0.0, 6.0]], $this->lineasAsiento($this->asientoRet()->id));
        $this->assertEquals(80, app(DivisaService::class)->saldoDivisas('USD', FondosService::SESION, $this->caja->id)['saldo']);
        $salida = $this->salidaDeCaja('retiro_propietario', $retiro->id);
        $this->assertSame(['USD', 20.0, 36.5], [$salida->moneda, (float) $salida->monto, (float) $salida->tasa]);
        $this->assertEquals(5000, $this->esperadoNio($this->caja), 'Los córdobas de la caja no se tocan.');
    }

    public function test_en_dolares_con_costo_mayor_que_la_oficial_la_diferencia_es_perdida(): void
    {
        $this->dolaresEnCaja(100, 37.00);
        $this->tasaOficialDelDia(36.80);

        $this->retiro(['moneda' => 'usd', 'monto' => 20])->assertSessionHasNoErrors();

        $this->assertSame([['3.3', 736.0, 0.0], ['1.1.1.2', 0.0, 740.0], ['7.5', 4.0, 0.0]], $this->lineasAsiento($this->asientoRet()->id));
    }

    public function test_en_dolares_desde_una_cuenta_bancaria_en_dolares(): void
    {
        $usd = $this->cuentaBancaria('BAC', 'USD', '1.1.2.3', 100);
        $this->tasaOficialDelDia(36.80);

        $this->retiro(['moneda' => 'usd', 'monto' => 20, 'metodo_pago' => 'banco', 'cuenta_bancaria_id' => $usd->id])->assertSessionHasNoErrors();

        $this->assertEquals(80, $usd->fresh()->saldo_actual);
        $this->assertEquals(20, $this->retiroBancario('retiro_propietario', RetiroPropietario::sole()->id)->monto);
        $this->assertSame([['3.3', 736.0, 0.0], ['1.1.2.3', 0.0, 736.0]], $this->lineasAsiento($this->asientoRet()->id));
    }

    public function test_en_dolares_sin_tasa_oficial_se_rechaza_sin_efectos(): void
    {
        $this->dolaresEnCaja(100, 36.50);

        $this->retiro(['moneda' => 'usd', 'monto' => 20])->assertSessionHasErrors('error');

        $this->assertSame(0, RetiroPropietario::count());
        $this->assertSame(0, DB::table('asientos_contables')->where('modulo_origen', 'retiros')->count());
        $this->assertEquals(100, app(DivisaService::class)->saldoDivisas('USD', FondosService::SESION, $this->caja->id)['saldo']);
    }

    public function test_en_dolares_sin_dolares_en_la_caja_se_rechaza(): void
    {
        $this->tasaOficialDelDia(36.80);

        $this->retiro(['moneda' => 'usd', 'monto' => 20])
            ->assertSessionHasErrors(['error' => 'Fondos insuficientes en la caja #'.$this->caja->id.': disponible US$ 0.00, se necesitan US$ 20.00. No se registró nada.']);

        $this->assertSame(0, RetiroPropietario::count());
        $this->sinSalidas('retiro_propietario');
    }

    public function test_por_banco_sin_cuenta_o_sin_fondos_se_rechaza(): void
    {
        $nio = $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1', 100);

        $this->retiro(['metodo_pago' => 'banco'])->assertSessionHasErrors(['error' => 'Indique la cuenta bancaria de la que sale el dinero. No se registró nada.']);
        $this->retiro(['metodo_pago' => 'banco', 'cuenta_bancaria_id' => $nio->id])->assertSessionHasErrors('error');

        $this->assertEquals(100, $nio->fresh()->saldo_actual);
        $this->assertSame(0, RetiroPropietario::count());
        $this->sinSalidas('retiro_propietario');
    }
}
