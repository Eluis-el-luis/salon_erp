<?php

namespace Tests\Feature\Caracterizacion;

use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\PeriodoContable;
use App\Models\Rol;
use App\Models\TipoGasto;
use App\Models\Usuario;
use App\Services\DashboardService;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FASE B, paso 2: el prefijo del código ya no decide la clase. Cuentas con códigos atípicos (que el bloque C podría
 * crear) se clasifican por su `tipo`:
 *  9.1 Ingreso atípico (ingreso, acreedora)  D 1.1.1 500 / H 9.1 500
 *  9.2 Gasto atípico (gasto, deudora)        D 9.2 70 / H 1.1.1 70
 *  8.1 Pasivo atípico (pasivo, acreedora)    D 1.1.1 300 / H 8.1 300
 * Con el código por prefijo, 9.x y 8.x no entraban en resultados, panel ni cierre, y en el balance caían como «otros».
 * Los totales del catálogo actual no cambian: lo fija ClasificacionPorTipoTest.
 */
class ClasePorTipoNoPorPrefijoTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $alvaro;

    private PeriodoContable $junio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->alvaro = Usuario::create([
            'name' => 'Propietario B2', 'email' => uniqid('fase-b2').'@b.test', 'password' => 'clave-segura-1',
            'role' => 'alvaro', 'role_id' => Rol::firstOrCreate(['name' => 'Propietario fase B'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->alvaro);

        foreach ([['9.1', 'Ingreso atípico', 'ingreso', 'acreedora'], ['9.2', 'Gasto atípico', 'gasto', 'deudora'], ['8.1', 'Pasivo atípico', 'pasivo', 'acreedora']] as [$codigo, $nombre, $tipo, $naturaleza]) {
            CuentaContable::create(['codigo' => $codigo, 'nombre' => $nombre, 'tipo' => $tipo, 'naturaleza' => $naturaleza,
                'nivel' => 1, 'permite_movimiento' => true, 'activa' => true]);
        }
        $this->junio = PeriodoContable::create(['nombre' => 'Junio 2026 (fase B2)', 'fecha_inicio' => '2026-06-01', 'fecha_fin' => '2026-06-30', 'estado' => 'abierto']);
        $this->asiento('B2-1', [['1.1.1', 500, 0], ['9.1', 0, 500]]);
        $this->asiento('B2-2', [['9.2', 70, 0], ['1.1.1', 0, 70]]);
        $this->asiento('B2-3', [['1.1.1', 300, 0], ['8.1', 0, 300]]);
    }

    private function asiento(string $numero, array $lineas): void
    {
        $base = (int) DB::table('monedas')->where('es_base', true)->value('id');
        $a = AsientoContable::create(['numero_asiento' => $numero, 'fecha' => '2026-06-15', 'concepto' => 'Fase B2 '.$numero,
            'modulo_origen' => 'manual', 'periodo_id' => $this->junio->id, 'usuario_id' => $this->alvaro->id]);
        foreach ($lineas as [$codigo, $debe, $haber]) {
            DB::table('detalle_asientos')->insert(['asiento_id' => $a->id, 'cuenta_id' => CuentaContable::where('codigo', $codigo)->value('id'),
                'moneda_id' => $base, 'debe' => $debe, 'haber' => $haber, 'descripcion' => $numero, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_el_estado_de_resultados_suma_por_tipo_y_la_vista_agrupa_por_tipo(): void
    {
        $r = $this->get('/contabilidad/resultados?mes=2026-06')->assertOk();

        $this->assertSame([500.0, 0.0, 70.0, 0.0, 430.0], array_map(fn ($k) => round((float) $r->viewData($k), 2),
            ['ingresos', 'costos', 'gastosOperativos', 'otrosEgresos', 'utilidadNeta']));
        $this->assertSame(['9.1' => 500.0, '9.2' => 70.0], $r->viewData('cuentasResultados')
            ->filter(fn ($c) => round((float) $c->saldo_final, 2) != 0.0)->mapWithKeys(fn ($c) => [$c->codigo => round((float) $c->saldo_final, 2)])->all());
        $r->assertSeeInOrder(['INGRESOS OPERATIVOS', 'Ingreso atípico', 'C$ 500.00', 'TOTAL INGRESOS',
            'GASTOS DE OPERACIÓN', 'Gasto atípico', 'C$ 70.00', 'TOTAL GASTOS DE OPERACIÓN']);
    }

    public function test_el_formulario_de_gasto_del_diario_ofrece_las_cuentas_por_tipo(): void
    {
        $codigos = $this->get('/contabilidad')->assertOk()->viewData('cuentasGasto')->pluck('codigo')->all();

        $this->assertContains('9.2', $codigos, 'Un gasto de código atípico se ofrece.');
        $this->assertContains('6.7', $codigos);
        $this->assertContains('5.1', $codigos);
        $this->assertNotContains('9.1', $codigos);
        $this->assertSame([], array_values(array_filter($codigos, fn ($c) => str_starts_with($c, '7'))),
            'Los otros egresos siguen fuera del formulario de gasto, como antes.');
    }

    public function test_el_balance_clasifica_por_tipo(): void
    {
        $r = $this->get('/contabilidad/balance?fecha_corte=2026-06-30')->assertOk();

        $this->assertSame([730.0, 300.0, 430.0], array_map(fn ($k) => round((float) $r->viewData($k), 2), ['totalActivo', 'totalPasivo', 'totalPatrimonio']));
        $this->assertSame(['8.1' => 300.0], $r->viewData('cuentasPasivoConSaldo')->mapWithKeys(fn ($c) => [$c->codigo => round((float) $c->saldo_calculado, 2)])->all(),
            'El pasivo de código atípico es pasivo, no «otros» resultados.');
        $this->assertSame(['3.99' => 430.0], $r->viewData('cuentasPatrimonioConSaldo')->mapWithKeys(fn ($c) => [$c->codigo => round((float) $c->saldo_calculado, 2)])->all(),
            'Utilidad del ejercicio: ingreso 9.1 500 − gasto 9.2 70.');
    }

    public function test_el_cierre_fiscal_cierra_por_tipo(): void
    {
        $this->post('/periodos/'.$this->junio->id.'/cierre', ['motivo' => 'Cierre con cuentas atípicas'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $cierre = AsientoContable::where('modulo_origen', 'cierre_fiscal')->where('referencia_id', $this->junio->id)->sole();
        $lineas = DB::table('detalle_asientos')->join('cuentas_contables as c', 'c.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $cierre->id)->get()
            ->mapWithKeys(fn ($l) => [$l->codigo => [(float) $l->debe, (float) $l->haber]])->sortKeys()->all();
        $this->assertSame(['3.2' => [0.0, 430.0], '9.1' => [500.0, 0.0], '9.2' => [0.0, 70.0]], $lineas,
            'El pasivo 8.1 no se cierra; el ingreso y el gasto atípicos sí.');
    }

    public function test_caja_chica_toma_la_primera_cuenta_de_gasto_por_tipo(): void
    {
        // Sin ningún gasto 6.x que acepte movimientos, el único gasto de operación es el atípico 9.2.
        CuentaContable::where('tipo', 'gasto')->where('codigo', '!=', '9.2')->update(['permite_movimiento' => false]);

        $this->get('/caja-chica')->assertOk();

        $this->assertSame(['TG-01' => '9.2', 'TG-02' => '9.2'], TipoGasto::orderBy('codigo')->get()
            ->mapWithKeys(fn ($t) => [$t->codigo => CuentaContable::whereKey($t->cuenta_contable_id)->value('codigo')])->all());
    }

    public function test_el_panel_suma_por_tipo(): void
    {
        $servicio = app(DashboardService::class);

        $this->assertSame(['ingresos' => 500.0, 'costos' => 0.0, 'gastos_operativos' => 70.0, 'otros_egresos' => 0.0,
            'utilidad_bruta' => 500.0, 'margen_bruto' => 100.0], $servicio->kpisRango(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')));
        $this->assertSame([500.0], $servicio->serieTemporal(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30'), 'mes')['ingresos']);
    }
}
