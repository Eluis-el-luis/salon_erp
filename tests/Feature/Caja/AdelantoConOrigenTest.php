<?php

namespace Tests\Feature\Caja;

use App\Models\Adelanto;
use App\Models\AsientoContable;
use App\Models\MovimientoBancario;
use App\Models\MovimientoCaja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\EscenarioOperaciones;
use Tests\Support\FondosDeOrigen;
use Tests\TestCase;

/**
 * Fase 3, commit 14: un adelanto o crédito (debe) sale de una caja abierta o cuenta bancaria, con fondos; un abono del
 * deudor (haber) entra en ella. El asiento CXC-* usa la cuenta de esa caja o cuenta. Revertirlo devuelve el dinero: el
 * adelanto vuelve a su origen; el abono sale de donde entró (con fondos). Antes: siempre 1.1.1 y ninguna caja lo veía.
 */
class AdelantoConOrigenTest extends TestCase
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

    private function movimiento(array $extra = [])
    {
        return $this->postJson('/adelantos', $extra + ['user_id' => $this->alvaro->id, 'type' => 'debe', 'date' => '2026-11-20',
            'amount' => 800, 'description' => 'Adelanto de quincena']);
    }

    private function asientoDe(Adelanto $a): AsientoContable
    {
        return AsientoContable::where('modulo_origen', 'adelantos')->where('referencia_id', $a->id)->sole();
    }

    public function test_un_adelanto_en_efectivo_sale_de_la_caja_de_quien_lo_registra(): void
    {
        $this->movimiento()->assertOk();

        $a = Adelanto::sole();
        $this->assertEquals(800, $this->salidaDeCaja('adelanto', $a->id)->monto);
        $this->assertEquals(4200, $this->esperadoNio($this->caja));
        $this->assertSame([['1.1.6', 800.0, 0.0], ['1.1.1', 0.0, 800.0]], $this->lineasAsiento($this->asientoDe($a)->id));
    }

    public function test_un_adelanto_por_banco_sale_de_la_cuenta_y_acredita_su_cuenta_contable(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 1000);

        $this->movimiento(['metodo_pago' => 'banco', 'cuenta_bancaria_id' => $bac->id])->assertOk();

        $a = Adelanto::sole();
        $this->assertEquals(200, $bac->fresh()->saldo_actual);
        $this->assertEquals(800, $this->retiroBancario('adelanto', $a->id)->monto);
        $this->assertSame([['1.1.6', 800.0, 0.0], ['1.1.2.2', 0.0, 800.0]], $this->lineasAsiento($this->asientoDe($a)->id));
    }

    public function test_sin_fondos_o_sin_cuenta_se_rechaza_sin_efectos(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 100);

        $this->movimiento(['amount' => 6000])->assertStatus(422)
            ->assertJsonPath('errors.general.0', 'Fondos insuficientes en la caja #'.$this->caja->id.': disponible C$ 5,000.00, se necesitan C$ 6,000.00. No se registró nada.');
        $this->movimiento(['metodo_pago' => 'banco'])->assertStatus(422)
            ->assertJsonPath('errors.general.0', 'Indique la cuenta bancaria de la que sale el dinero. No se registró nada.');
        $this->movimiento(['metodo_pago' => 'banco', 'cuenta_bancaria_id' => $bac->id])->assertStatus(422);

        $this->assertSame(0, Adelanto::count());
        $this->assertSame(0, AsientoContable::where('modulo_origen', 'adelantos')->count());
        $this->assertEquals(100, $bac->fresh()->saldo_actual);
        $this->sinSalidas('adelanto');
    }

    public function test_un_abono_del_deudor_entra_en_la_caja(): void
    {
        $this->movimiento(['type' => 'haber', 'amount' => 300, 'description' => 'Abono a su adelanto'])->assertOk();

        $a = Adelanto::sole();
        $entrada = MovimientoCaja::where('documento_tipo', 'adelanto')->where('documento_id', $a->id)->sole();
        $this->assertSame(['entrada', 300.0, $this->caja->id], [$entrada->sentido, (float) $entrada->monto, (int) $entrada->sesion_caja_id]);
        $this->assertEquals(5300, $this->esperadoNio($this->caja));
        $this->assertSame([['1.1.1', 300.0, 0.0], ['1.1.6', 0.0, 300.0]], $this->lineasAsiento($this->asientoDe($a)->id));
    }

    public function test_revertir_un_adelanto_devuelve_el_dinero_a_su_origen(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 1000);
        $this->movimiento(['metodo_pago' => 'banco', 'cuenta_bancaria_id' => $bac->id])->assertOk();
        $a = Adelanto::sole();

        $this->deleteJson('/adelantos/'.$a->id, ['motivo' => 'Registrado por error'])->assertOk();

        $this->assertEquals(1000, $bac->fresh()->saldo_actual);
        $this->assertSame(1, MovimientoBancario::where('modulo_origen', 'adelanto')->where('tipo', 'deposito')->count());
        $rev = Adelanto::where('reversa_de_id', $a->id)->sole();
        $this->assertSame([['1.1.2.2', 800.0, 0.0], ['1.1.6', 0.0, 800.0]], $this->lineasAsiento($this->asientoDe($rev)->id));
    }

    public function test_revertir_un_abono_saca_el_dinero_de_la_caja_donde_entro_y_sin_fondos_se_rechaza(): void
    {
        $this->movimiento(['type' => 'haber', 'amount' => 300, 'description' => 'Abono a su adelanto'])->assertOk();
        $abono = Adelanto::sole();

        $this->deleteJson('/adelantos/'.$abono->id, ['motivo' => 'Abono duplicado'])->assertOk();

        $this->assertEquals(5000, $this->esperadoNio($this->caja));
        $salida = MovimientoCaja::where('documento_tipo', 'adelanto')->where('sentido', 'salida')->sole();
        $this->assertSame([$this->caja->id, 300.0], [(int) $salida->sesion_caja_id, (float) $salida->monto]);
        $rev = Adelanto::where('reversa_de_id', $abono->id)->sole();
        $this->assertSame([['1.1.6', 300.0, 0.0], ['1.1.1', 0.0, 300.0]], $this->lineasAsiento($this->asientoDe($rev)->id));

        // Un abono por banco cuya cuenta ya no tiene el dinero no se revierte.
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 0);
        $this->movimiento(['type' => 'haber', 'amount' => 300, 'metodo_pago' => 'banco', 'cuenta_bancaria_id' => $bac->id, 'description' => 'Abono por transferencia'])->assertOk();
        $porBanco = Adelanto::latest('id')->first();
        $bac->forceFill(['saldo_actual' => 100])->save();
        $this->deleteJson('/adelantos/'.$porBanco->id, ['motivo' => 'Transferencia devuelta'])->assertStatus(422);
        $this->assertSame(0, Adelanto::where('reversa_de_id', $porBanco->id)->count());
        $this->assertEquals(100, $bac->fresh()->saldo_actual);
    }
}
