<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\ComisionGenerada;
use App\Models\CorridaNomina;
use App\Models\Empleado;
use App\Models\Propina;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * POST /nomina/procesar y POST /rrhh/propinas: cada corrida procesada y cada registro de propinas dejan UNA fila
 * (`nomina.procesar`, `propina.registrar`) en la transacción de quien los ejecuta, con el importe en NIO y el enlace al
 * documento y a sus asientos. Una operación rechazada no deja fila; si la bitácora falla, todo se revierte.
 */
class NominaProcesarBitacoraTest extends TestCase
{
    use ComprobacionBitacoraOperacion, DatabaseTransactions, EscenarioOperaciones;

    private Empleado $empleado;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        [$this->empleado] = $this->montarNomina();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function procesar(array $extra = [])
    {
        // Fase 3 (dato de entrada): el pago por banco indica la cuenta bancaria de origen, con fondos.
        $cuenta = \App\Models\CuentaBancaria::create([
            'banco_id' => \App\Models\Banco::firstOrCreate(['codigo' => 'LAFISE'], ['nombre' => 'LAFISE', 'activo' => true])->id,
            'numero_cuenta' => 'LAF-NOM-'.uniqid(), 'tipo_cuenta' => 'Corriente', 'moneda_id' => \App\Models\Moneda::idPorCodigo('NIO'),
            'cuenta_contable_id' => \App\Models\CuentaContable::where('codigo', '1.1.2.1')->value('id'), 'saldo_actual' => 20000, 'activa' => true,
        ]);

        return $this->post('/nomina/procesar', $extra + [
            'periodo_inicio' => '2026-11-01', 'periodo_fin' => '2026-11-15', 'metodo_pago' => 'banco', 'empleado_ids' => [$this->empleado->id],
            'cuenta_bancaria_id' => $cuenta->id,
        ]);
    }

    public function test_procesar_una_corrida_deja_una_fila_con_neto_periodo_y_asientos(): void
    {
        $this->procesar()->assertSessionHas('success');

        $corrida = CorridaNomina::sole();
        $fila = $this->filasDe('nomina.procesar')->sole();
        $this->assertFilaDeOperacion($fila, 'corrida_nomina', (int) $corrida->id, '10590.00', 'NIO', null, $this->alvaro->id, [
            'estado' => 'contabilizada', 'periodo_inicio' => '2026-11-01', 'periodo_fin' => '2026-11-15', 'metodo_pago' => 'banco',
            'colillas' => 1, 'total_ingresos' => '13500.00', 'total_deducciones' => '2910.00',
        ]);
        $asientos = $corrida->colillas()->pluck('asiento_contable_id')->map(fn ($id) => (int) $id)->all();
        $this->assertCount(1, $asientos);
        $this->assertSame($asientos, $fila->despues['asientos_contables'], 'La fila enlaza al asiento NOM de cada colilla.');
        $this->assertSame('contable', $fila->ambito);
        $this->assertNull($fila->motivo, 'El motivo solo se exige al anular, revertir o ajustar.');
    }

    public function test_una_corrida_rechazada_no_deja_fila(): void
    {
        $this->procesar(['empleado_ids' => []])->assertSessionHasErrors('empleado_ids');
        $this->procesar(['periodo_fin' => '2026-10-01'])->assertSessionHasErrors('periodo_fin');

        $this->assertSame(0, BitacoraAccion::where('accion', 'nomina.procesar')->count());
        $this->assertSame(0, CorridaNomina::count());
    }

    public function test_si_la_bitacora_falla_la_corrida_se_revierte_y_las_fuentes_siguen_abiertas(): void
    {
        $this->fallarLaBitacora();

        $this->procesar()->assertSessionHasErrors('error');

        $this->assertSame(0, CorridaNomina::count());
        $this->assertSame(0, DB::table('salary_slips')->count());
        $this->assertSame(0, DB::table('asientos_contables')->where('numero_asiento', 'like', 'NOM-%')->count());
        $this->assertSame('pendiente', ComisionGenerada::sole()->estado, 'La comisión congelada no se paga.');
        $this->assertSame('pendiente', Propina::sole()->estado, 'La propina en custodia no se libera.');
        $this->assertSame('pendiente', DB::table('adelanto_cuotas')->sole()->estado, 'La cuota no se amortiza.');
    }

    public function test_el_registro_de_propinas_dejo_su_fila_con_empleado_y_asiento_de_custodia(): void
    {
        // montarNomina() ya registró la propina de 500 por la ruta real.
        $propina = Propina::sole();
        $fila = $this->filasDe('propina.registrar')->sole();
        $this->assertFilaDeOperacion($fila, 'propina', (int) $propina->id, '500.00', 'NIO', null, $this->alvaro->id, [
            'empleado_id' => (int) $this->empleado->id, 'fecha' => '2026-11-05', 'estado' => 'pendiente',
        ]);
        $this->assertSame((int) $propina->asiento_contable_id, $fila->despues['asiento_contable_id']);
        $this->assertNotNull($fila->despues['asiento_contable_id']);
        $this->assertSame('contable', $fila->ambito);
    }

    public function test_una_propina_invalida_no_deja_fila_adicional(): void
    {
        $antes = BitacoraAccion::where('accion', 'propina.registrar')->count();

        $this->post('/rrhh/propinas', ['employee_id' => $this->empleado->id, 'fecha' => '2026-11-05', 'monto' => 0])->assertSessionHasErrors('monto');
        $this->post('/rrhh/propinas', ['employee_id' => 999999, 'fecha' => '2026-11-05', 'monto' => 10])->assertSessionHasErrors('employee_id');

        $this->assertSame($antes, BitacoraAccion::where('accion', 'propina.registrar')->count());
        $this->assertSame(1, Propina::count());
    }

    public function test_si_la_bitacora_falla_la_propina_y_su_asiento_se_revierten(): void
    {
        $propinas = Propina::count();
        $asientos = DB::table('asientos_contables')->count();
        $this->fallarLaBitacora();

        $this->post('/rrhh/propinas', ['employee_id' => $this->empleado->id, 'fecha' => '2026-11-06', 'monto' => 80, 'observacion' => 'Cliente frecuente'])
            ->assertSessionHasErrors('error');

        $this->assertSame($propinas, Propina::count());
        $this->assertSame($asientos, DB::table('asientos_contables')->count(), 'El asiento de custodia se revierte.');
    }
}
