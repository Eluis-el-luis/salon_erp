<?php

namespace Tests\Feature\Caracterizacion;

use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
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
 * FASE B, paso 1: prueba de EQUIVALENCIA. Fija, con el código que clasifica por prefijo, los totales del Estado de
 * Resultados, el Balance General, el cierre fiscal y el panel. Clasificar por `tipo` no puede mover un centavo.
 *
 * Cubre lo que el plan omitía: las cuentas 7.x («otros egresos»: tipo `gasto`, pero con su propio total, fuera de los
 * gastos de operación) y las de naturaleza contraria (`4.5` descuentos, deudora dentro de ingresos; `3.3` retiros,
 * deudora dentro de patrimonio; `7.3` con saldo acreedor; un `6.9` revertido; y una depreciación acumulada sintética,
 * activo acreedor). Todas conservan el signo de su CLASE, no el de su naturaleza.
 *
 * Asientos (todos cuadran), junio de 2026 salvo el de mayo:
 *  E1  D 1.1.1 1500 | D 4.5 100 | H 4.1 1200 | H 4.4 400     venta con descuento
 *  E2  D 5.1 150 / H 1.1.4 150                                costo
 *  E3  D 4.1 200 / H 1.1.1 200                                reversión parcial de ingreso
 *  E4  D 6.7 3000 / H 1.1.2.1 3000                            sueldos
 *  E5  D 6.9 25 / H 1.1.2.2 25 ; E6 D 1.1.2.2 10 / H 6.9 10   cargo bancario y su reverso
 *  E7  D 7.4 80 / H 1.1.1 80                                  faltante
 *  E8  D 7.5 30 / H 1.1.1.2 30                                pérdida cambiaria
 *  E9  D 1.1.1 20 / H 7.3 20                                  sobrante (7.3 queda acreedora)
 *  E10 D 1.1.1 45 / H 4.6 45                                  ganancia cambiaria
 *  E11 D 3.3 500 / H 1.1.1 500                                retiro del propietario
 *  E12 D 1.1.4 700 / H 2.1.1 700 ; E13 D 2.1.1 300 / H 1.1.2.1 300
 *  E14 D 1.1.2.1 10000 / H 3.1 10000                          aporte de capital
 *  E15 D 6.6 40 / H 1.2.9 40                                  depreciación (1.2.9 sintética, activo acreedora)
 *  E16 D 4.1 100 / H 3.2 100  (modulo cierre_fiscal)          cierre sintético: fuera de resultados y panel
 *  E17 D 1.1.1 60 / H 4.1 60  (mayo)
 */
class ClasificacionPorTipoTest extends TestCase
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
            'name' => 'Propietario B', 'email' => uniqid('fase-b').'@b.test', 'password' => 'clave-segura-1',
            'role' => 'alvaro', 'role_id' => Rol::firstOrCreate(['name' => 'Propietario fase B'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->alvaro);
        $this->montarAsientos();
    }

    private function id(string $codigo): int
    {
        return (int) CuentaContable::where('codigo', $codigo)->value('id');
    }

    private function asiento(string $numero, string $fecha, ?PeriodoContable $periodo, array $lineas, string $modulo = 'manual'): void
    {
        $base = (int) DB::table('monedas')->where('es_base', true)->value('id');
        $a = AsientoContable::create(['numero_asiento' => $numero, 'fecha' => $fecha, 'concepto' => 'Fase B '.$numero,
            'modulo_origen' => $modulo, 'periodo_id' => $periodo?->id, 'usuario_id' => $this->alvaro->id]);
        foreach ($lineas as [$codigo, $debe, $haber]) {
            DB::table('detalle_asientos')->insert(['asiento_id' => $a->id, 'cuenta_id' => $this->id($codigo), 'moneda_id' => $base,
                'debe' => $debe, 'haber' => $haber, 'descripcion' => $numero, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function montarAsientos(): void
    {
        CuentaContable::create(['codigo' => '1.2.9', 'nombre' => 'Depreciación Acumulada (sintética fase B)', 'tipo' => 'activo',
            'naturaleza' => 'acreedora', 'cuenta_padre_id' => $this->id('1.2'), 'nivel' => 3, 'permite_movimiento' => true, 'activa' => true]);
        $mayo = PeriodoContable::create(['nombre' => 'Mayo 2026 (fase B)', 'fecha_inicio' => '2026-05-01', 'fecha_fin' => '2026-05-31', 'estado' => 'abierto']);
        $this->junio = PeriodoContable::create(['nombre' => 'Junio 2026 (fase B)', 'fecha_inicio' => '2026-06-01', 'fecha_fin' => '2026-06-30', 'estado' => 'abierto']);

        $j = '2026-06-15';
        $this->asiento('B-E1', $j, $this->junio, [['1.1.1', 1500, 0], ['4.5', 100, 0], ['4.1', 0, 1200], ['4.4', 0, 400]]);
        $this->asiento('B-E2', $j, $this->junio, [['5.1', 150, 0], ['1.1.4', 0, 150]]);
        $this->asiento('B-E3', $j, $this->junio, [['4.1', 200, 0], ['1.1.1', 0, 200]]);
        $this->asiento('B-E4', $j, $this->junio, [['6.7', 3000, 0], ['1.1.2.1', 0, 3000]]);
        $this->asiento('B-E5', $j, $this->junio, [['6.9', 25, 0], ['1.1.2.2', 0, 25]]);
        $this->asiento('B-E6', $j, $this->junio, [['1.1.2.2', 10, 0], ['6.9', 0, 10]]);
        $this->asiento('B-E7', $j, $this->junio, [['7.4', 80, 0], ['1.1.1', 0, 80]]);
        $this->asiento('B-E8', $j, $this->junio, [['7.5', 30, 0], ['1.1.1.2', 0, 30]]);
        $this->asiento('B-E9', $j, $this->junio, [['1.1.1', 20, 0], ['7.3', 0, 20]]);
        $this->asiento('B-E10', $j, $this->junio, [['1.1.1', 45, 0], ['4.6', 0, 45]]);
        $this->asiento('B-E11', $j, $this->junio, [['3.3', 500, 0], ['1.1.1', 0, 500]]);
        $this->asiento('B-E12', $j, $this->junio, [['1.1.4', 700, 0], ['2.1.1', 0, 700]]);
        $this->asiento('B-E13', $j, $this->junio, [['2.1.1', 300, 0], ['1.1.2.1', 0, 300]]);
        $this->asiento('B-E14', $j, $this->junio, [['1.1.2.1', 10000, 0], ['3.1', 0, 10000]]);
        $this->asiento('B-E15', $j, $this->junio, [['6.6', 40, 0], ['1.2.9', 0, 40]]);
        $this->asiento('B-E16', '2026-06-30', $this->junio, [['4.1', 100, 0], ['3.2', 0, 100]], 'cierre_fiscal');
        $this->asiento('B-E17', '2026-05-20', $mayo, [['1.1.1', 60, 0], ['4.1', 0, 60]]);
    }

    private function resultados(string $mes): array
    {
        $d = $this->get('/contabilidad/resultados?mes='.$mes)->assertOk()->viewData('cuentasResultados');
        $vista = $this->get('/contabilidad/resultados?mes='.$mes);
        $porCuenta = [];
        foreach ($d as $c) {
            if (round((float) $c->saldo_final, 2) != 0.0) {
                $porCuenta[$c->codigo] = round((float) $c->saldo_final, 2);
            }
        }
        ksort($porCuenta);

        return [
            'ingresos' => round((float) $vista->viewData('ingresos'), 2),
            'costos' => round((float) $vista->viewData('costos'), 2),
            'gastos' => round((float) $vista->viewData('gastosOperativos'), 2),
            'otros' => round((float) $vista->viewData('otrosEgresos'), 2),
            'utilidad_bruta' => round((float) $vista->viewData('utilidadBruta'), 2),
            'utilidad_operativa' => round((float) $vista->viewData('utilidadOperativa'), 2),
            'utilidad_neta' => round((float) $vista->viewData('utilidadNeta'), 2),
            'por_cuenta' => $porCuenta,
        ];
    }

    private function balance(string $corte): array
    {
        $r = $this->get('/contabilidad/balance?fecha_corte='.$corte)->assertOk();
        $saldos = [];
        foreach (['cuentasActivoConSaldo' => 'A', 'cuentasPasivoConSaldo' => 'P', 'cuentasPatrimonioConSaldo' => 'K'] as $grupo => $letra) {
            foreach ($r->viewData($grupo) as $c) {
                $saldos[$letra.' '.$c->codigo] = round((float) $c->saldo_calculado, 2);
            }
        }
        ksort($saldos);

        return ['activo' => round((float) $r->viewData('totalActivo'), 2), 'pasivo' => round((float) $r->viewData('totalPasivo'), 2),
            'patrimonio' => round((float) $r->viewData('totalPatrimonio'), 2), 'saldos' => $saldos];
    }

    private function panel(): array
    {
        $servicio = app(DashboardService::class);

        return [
            'kpis' => $servicio->kpisRango(Carbon::parse('2026-06-01'), Carbon::parse('2026-06-30')),
            'serie' => $servicio->serieTemporal(Carbon::parse('2026-05-01'), Carbon::parse('2026-06-30'), 'mes'),
        ];
    }

    private const RESULTADOS_JUNIO = [
        'ingresos' => 1345.0,            // 4.1 1000 + 4.4 400 − 4.5 100 + 4.6 45 (el cierre sintético se excluye)
        'costos' => 150.0,               // 5.1
        'gastos' => 3055.0,              // 6.6 40 + 6.7 3000 + 6.9 15
        'otros' => 90.0,                 // 7.3 −20 + 7.4 80 + 7.5 30 (la 7.x es gasto, pero con total propio)
        'utilidad_bruta' => 1195.0,
        'utilidad_operativa' => -1860.0,
        'utilidad_neta' => -1950.0,
        'por_cuenta' => ['4.1' => 1000.0, '4.4' => 400.0, '4.5' => -100.0, '4.6' => 45.0, '5.1' => 150.0,
            '6.6' => 40.0, '6.7' => 3000.0, '6.9' => 15.0, '7.3' => -20.0, '7.4' => 80.0, '7.5' => 30.0],
    ];

    private const SALDOS_ACTIVO_PASIVO = [
        'A 1.1.1' => 845.0,              // 1500 − 200 − 80 + 20 + 45 − 500 + 60
        'A 1.1.1.2' => -30.0,
        'A 1.1.2.1' => 6700.0,           // −3000 − 300 + 10000
        'A 1.1.2.2' => -15.0,            // −25 + 10
        'A 1.1.4' => 550.0,              // −150 + 700
        'A 1.2.9' => -40.0,              // activo de naturaleza acreedora: resta del activo
        'P 2.1.1' => 400.0,
    ];

    public function test_estado_de_resultados_por_mes_e_historico(): void
    {
        $this->assertSame(self::RESULTADOS_JUNIO, $this->resultados('2026-06'));

        $todo = self::RESULTADOS_JUNIO;
        $todo['ingresos'] = 1405.0;
        $todo['utilidad_bruta'] = 1255.0;
        $todo['utilidad_operativa'] = -1800.0;
        $todo['utilidad_neta'] = -1890.0;
        $todo['por_cuenta']['4.1'] = 1060.0;
        $this->assertSame($todo, $this->resultados('todo'));

        $this->assertSame(['ingresos' => 60.0, 'costos' => 0.0, 'gastos' => 0.0, 'otros' => 0.0, 'utilidad_bruta' => 60.0,
            'utilidad_operativa' => 60.0, 'utilidad_neta' => 60.0, 'por_cuenta' => ['4.1' => 60.0]], $this->resultados('2026-05'));
    }

    public function test_la_vista_de_resultados_agrupa_cada_cuenta_en_su_seccion(): void
    {
        $this->get('/contabilidad/resultados?mes=2026-06')->assertOk()->assertSeeInOrder([
            'INGRESOS OPERATIVOS', 'Ingresos por Servicios de Peluquería', 'C$ 1,000.00', 'Venta de Productos', 'C$ 400.00',
            'Descuentos sobre Ventas', 'C$ -100.00', 'Ganancia por Diferencial de Cambio', 'C$ 45.00', 'TOTAL INGRESOS', 'C$ 1,345.00',
            'COSTOS DIRECTOS', 'Costo de Productos Vendidos', 'C$ 150.00', 'TOTAL COSTOS', '(C$ 150.00)',
            'UTILIDAD BRUTA', 'C$ 1,195.00',
            'GASTOS DE OPERACIÓN', 'Licencias, Permisos y Seguros', 'C$ 40.00', 'Sueldos y Salarios', 'C$ 3,000.00',
            'Comisiones y Cargos Bancarios', 'C$ 15.00', 'TOTAL GASTOS DE OPERACIÓN', '(C$ 3,055.00)',
            'UTILIDAD OPERATIVA', 'C$ -1,860.00',
            'OTROS EGRESOS', 'Otros Gastos Varios', 'C$ -20.00', 'Pérdidas por Robo o Extravío', 'C$ 80.00',
            'Pérdida por Diferencial de Cambio', 'C$ 30.00', 'TOTAL OTROS EGRESOS', '(C$ 90.00)',
            'PÉRDIDA NETA', 'C$ -1,950.00',
        ]);
    }

    public function test_balance_general_con_contra_naturaleza_y_utilidad_del_ejercicio(): void
    {
        $this->assertSame($this->sortSaldos([
            'activo' => 8010.0, 'pasivo' => 400.0, 'patrimonio' => 7610.0,
            'saldos' => self::SALDOS_ACTIVO_PASIVO + [
                'K 3.1' => 10000.0,
                'K 3.2' => 100.0,        // cierre sintético
                'K 3.3' => -500.0,       // patrimonio de naturaleza deudora: resta
                'K 3.99' => -1990.0,     // utilidad del ejercicio: 1305 − 150 − 3055 − 90 (la 7.x resta)
            ],
        ]), $this->balance('2026-06-30'));

        $this->assertSame(['activo' => 60.0, 'pasivo' => 0.0, 'patrimonio' => 60.0, 'saldos' => ['A 1.1.1' => 60.0, 'K 3.99' => 60.0]],
            $this->balance('2026-05-31'));
    }

    public function test_cierre_fiscal_del_periodo_y_balance_posterior(): void
    {
        $this->post('/periodos/'.$this->junio->id.'/cierre', ['motivo' => 'Cierre de la prueba de equivalencia'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $cierre = AsientoContable::where('modulo_origen', 'cierre_fiscal')->where('referencia_id', $this->junio->id)->sole();
        $lineas = DB::table('detalle_asientos')->join('cuentas_contables as c', 'c.id', '=', 'detalle_asientos.cuenta_id')
            ->where('asiento_id', $cierre->id)->get()
            ->mapWithKeys(fn ($l) => [$l->codigo => [(float) $l->debe, (float) $l->haber]])->sortKeys()->all();
        $this->assertSame([
            '3.2' => [1950.0, 0.0],      // pérdida del período
            '4.1' => [1000.0, 0.0], '4.4' => [400.0, 0.0], '4.5' => [0.0, 100.0], '4.6' => [45.0, 0.0],
            '5.1' => [0.0, 150.0], '6.6' => [0.0, 40.0], '6.7' => [0.0, 3000.0], '6.9' => [0.0, 15.0],
            '7.3' => [20.0, 0.0], '7.4' => [0.0, 80.0], '7.5' => [0.0, 30.0],
        ], $lineas);

        $fila = BitacoraAccion::where('accion', 'periodo.cierre')->where('documento_id', $this->junio->id)->sole();
        $cifras = array_intersect_key($fila->despues, array_flip(['ingresos', 'egresos', 'utilidad_neta']));
        ksort($cifras);
        $this->assertSame(['egresos' => '3295.00', 'ingresos' => '1345.00', 'utilidad_neta' => '-1950.00'], $cifras);

        // Resultados y panel excluyen el cierre: no cambian.
        $this->assertSame(self::RESULTADOS_JUNIO, $this->resultados('2026-06'));
        $this->assertSame(1345.0, $this->panel()['kpis']['ingresos']);

        // Balance: el resultado pasó a 3.2; queda en 3.99 lo de mayo (60) menos el cierre sintético (100).
        $this->assertSame($this->sortSaldos([
            'activo' => 8010.0, 'pasivo' => 400.0, 'patrimonio' => 7610.0,
            'saldos' => self::SALDOS_ACTIVO_PASIVO + ['K 3.1' => 10000.0, 'K 3.2' => -1850.0, 'K 3.3' => -500.0, 'K 3.99' => -40.0],
        ]), $this->balance('2026-06-30'));
    }

    public function test_panel_kpis_y_serie_mensual(): void
    {
        $this->assertSame([
            'kpis' => ['ingresos' => 1345.0, 'costos' => 150.0, 'gastos_operativos' => 3055.0, 'otros_egresos' => 90.0,
                'utilidad_bruta' => 1195.0, 'margen_bruto' => 88.8],
            'serie' => ['labels' => [Carbon::parse('2026-05-01')->isoFormat('MMM YY'), Carbon::parse('2026-06-01')->isoFormat('MMM YY')],
                'ingresos' => [60.0, 1345.0], 'costos' => [0.0, 150.0]],
        ], $this->panel());
    }

    /**
     * FASE B, paso 7: vista del balance general portada de la demo (solo presentación: mismas variables, mismos
     * cálculos). Tarjetas de resumen con borde por grupo, tablas neutras y el título de la verificación bien cerrado
     * (la vista anterior cerraba ese <h3> con </div>).
     */
    public function test_la_vista_del_balance_portada_de_la_demo_muestra_los_mismos_totales(): void
    {
        $r = $this->get('/contabilidad/balance?fecha_corte=2026-06-30')->assertOk();

        $r->assertSeeInOrder([
            'border-l-emerald-600', 'TOTAL ACTIVO', 'C$ 8,010.00',
            'border-l-amber-600', 'TOTAL PASIVO', 'C$ 400.00',
            'border-l-blue-600', 'TOTAL PATRIMONIO', 'C$ 7,610.00',
            'ACTIVO (Clase 1)', '1.1.1', 'C$ 845.00', '1.2.9', 'C$ -40.00', 'TOTAL ACTIVO', 'C$ 8,010.00',
            'PASIVO (Clase 2)', '2.1.1', 'C$ 400.00', 'TOTAL PASIVO', 'C$ 400.00',
            'PATRIMONIO (Clase 3)', '3.1', 'C$ 10,000.00', '3.3', 'C$ -500.00', '3.99', 'C$ -1,990.00', 'TOTAL PATRIMONIO', 'C$ 7,610.00',
        ], false);
        $r->assertSee('Verificación de Cuadre (Activo = Pasivo + Patrimonio)</h3>', false);
        $r->assertSee('CUADRADO ✓');
    }

    public function test_caja_chica_crea_sus_tipos_de_gasto_iniciales_contra_la_6_1(): void
    {
        $this->assertSame(0, TipoGasto::count(), 'Precondición: la base de pruebas no trae tipos de gasto.');

        $this->get('/caja-chica')->assertOk();

        $this->assertSame(['TG-01' => '6.1', 'TG-02' => '6.1'], TipoGasto::orderBy('codigo')->get()
            ->mapWithKeys(fn ($t) => [$t->codigo => CuentaContable::whereKey($t->cuenta_contable_id)->value('codigo')])->all());
    }

    private function sortSaldos(array $b): array
    {
        ksort($b['saldos']);

        return $b;
    }
}
