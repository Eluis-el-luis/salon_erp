<?php

namespace Tests\Feature\Caja;

use App\Models\AsientoContable;
use App\Models\ComisionGenerada;
use App\Models\CorridaNomina;
use App\Models\Empleado;
use App\Models\MovimientoBancario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\Support\EscenarioOperaciones;
use Tests\Support\FondosDeOrigen;
use Tests\TestCase;

/**
 * Fase 3, commit 15: la nómina indica de qué caja abierta o cuenta bancaria sale el neto, se rechaza completa si ese
 * origen no cubre el total y el asiento NOM-* acredita la cuenta contable real (antes: «banco» era LAFISE 1.1.2.1 fijo y
 * ningún saldo bajaba). Anular la corrida devuelve el dinero al mismo origen. Escenario: neto C$ 10,590, de los cuales
 * C$ 500 son propinas pagadas desde la custodia 1.1.1.3; del origen salen C$ 10,090.
 */
class NominaConOrigenTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones, FondosDeOrigen;

    private Empleado $empleado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();               // 2026-11-20, Álvaro con caja abierta: C$ 5,000
        [$this->empleado] = $this->montarNomina();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function procesar(array $extra = [])
    {
        return $this->post('/nomina/procesar', $extra + ['periodo_inicio' => '2026-11-01', 'periodo_fin' => '2026-11-15',
            'metodo_pago' => 'banco', 'empleado_ids' => [$this->empleado->id]]);
    }

    private function lineaFondo(int $asientoId, string $codigo): array
    {
        return array_values(array_filter($this->lineasAsiento($asientoId), fn ($l) => $l[0] === $codigo));
    }

    public function test_por_banco_sale_de_la_cuenta_elegida_y_acredita_su_cuenta_contable(): void
    {
        $bac = $this->cuentaBancaria('BAC', 'NIO', '1.1.2.2', 20000);

        $this->procesar(['cuenta_bancaria_id' => $bac->id])->assertSessionHasNoErrors()->assertSessionHas('success');

        $colilla = CorridaNomina::sole()->colillas()->sole();
        $this->assertEquals(9910, $bac->fresh()->saldo_actual);
        $this->assertEquals(10090, $this->retiroBancario('colilla_nomina', $colilla->id)->monto);
        // Antes: HABER 1.1.2.1 (LAFISE fijo) sin bajar el saldo de ninguna cuenta.
        $this->assertSame([['1.1.2.2', 0.0, 10090.0]], $this->lineaFondo($colilla->asiento_contable_id, '1.1.2.2'));
        $this->assertSame([], $this->lineaFondo($colilla->asiento_contable_id, '1.1.2.1'));
    }

    public function test_en_efectivo_sale_de_la_caja_de_quien_procesa(): void
    {
        $this->caja->update(['monto_apertura' => 12000]);

        $this->procesar(['metodo_pago' => 'efectivo'])->assertSessionHasNoErrors();

        $colilla = CorridaNomina::sole()->colillas()->sole();
        $this->assertEquals(10090, $this->salidaDeCaja('colilla_nomina', $colilla->id)->monto);
        $this->assertEquals(1910, $this->esperadoNio($this->caja));
        $this->assertSame([['1.1.1', 0.0, 10090.0]], $this->lineaFondo($colilla->asiento_contable_id, '1.1.1'));
    }

    public function test_sin_fondos_o_sin_cuenta_se_rechaza_la_corrida_completa(): void
    {
        $lafise = $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1', 10000);

        $this->procesar()->assertSessionHasErrors(['error' => 'La nómina no fue contabilizada: Indique la cuenta bancaria de la que sale el dinero. No se registró nada.']);
        $this->procesar(['cuenta_bancaria_id' => $lafise->id])->assertSessionHasErrors(['error' =>
            'La nómina no fue contabilizada: Fondos insuficientes en la cuenta '.$lafise->etiqueta().': disponible C$ 10,000.00, se necesitan C$ 10,090.00. No se registró nada.']);
        $this->procesar(['metodo_pago' => 'efectivo'])->assertSessionHasErrors('error');   // la caja tiene C$ 5,000

        $this->assertSame(0, CorridaNomina::count());
        $this->assertSame(0, AsientoContable::where('modulo_origen', 'nomina')->count());
        $this->assertSame('pendiente', ComisionGenerada::sole()->estado, 'Las fuentes siguen abiertas.');
        $this->assertEquals(10000, $lafise->fresh()->saldo_actual);
        $this->sinSalidas('colilla_nomina');
    }

    public function test_anular_la_corrida_devuelve_el_neto_a_la_misma_cuenta(): void
    {
        $lafise = $this->cuentaBancaria('LAFISE', 'NIO', '1.1.2.1', 20000);
        $this->procesar(['cuenta_bancaria_id' => $lafise->id])->assertSessionHasNoErrors();
        $corrida = CorridaNomina::sole();
        $colilla = $corrida->colillas()->sole();
        $this->assertEquals(9910, $lafise->fresh()->saldo_actual);

        $this->post('/nomina/corrida/'.$corrida->id.'/anular', ['motivo' => 'Corrida duplicada'])->assertSessionHasNoErrors();

        $this->assertEquals(20000, $lafise->fresh()->saldo_actual);
        $deposito = MovimientoBancario::where('modulo_origen', 'colilla_nomina')->where('referencia_id', $colilla->id)->where('tipo', 'deposito')->sole();
        $this->assertEquals(10090, $deposito->monto);
        $rev = AsientoContable::where('numero_asiento', 'REV-NOM-'.str_pad((string) $colilla->id, 6, '0', STR_PAD_LEFT))->sole();
        $this->assertSame($rev->id, (int) $deposito->asiento_contable_id);
        $this->assertSame([['1.1.2.1', 10090.0, 0.0]], $this->lineaFondo($rev->id, '1.1.2.1'));
    }
}
