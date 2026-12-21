<?php

namespace Tests\Feature\Permisos;

use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
use App\Models\CuentaContable;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Fase D: el cierre de un periodo contable (POST /periodos/{id}/cierre) exige motivo y queda en la
 * bitacora, dentro de la transaccion del cierre (si el cierre falla, no queda rastro de "cerrado").
 */
class PeriodoCierreBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $actor;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->actor = Usuario::create([
            'name' => 'D6 contador', 'email' => uniqid('d6').'@d6.test', 'password' => 'clave-segura-1',
            'role' => 'contador', 'role_id' => Rol::firstOrCreate(['name' => 'D6 contador'])->id, 'is_active' => true,
        ]);
        $this->actingAs($this->actor);
    }

    /** Un asiento manual en enero de 2025 crea el periodo (abierto, ya vencido) con un ingreso en 4.x. */
    private function periodoConMovimiento(): int
    {
        $this->post('/asientos', [
            'fecha' => '2025-01-15',
            'concepto' => 'Ingreso de prueba D6',
            'motivo' => 'Dato de prueba del cierre',
            'lineas' => [
                ['cuenta_id' => CuentaContable::where('codigo', '1.1.1')->value('id'), 'debe' => '75.25', 'haber' => 0],
                ['cuenta_id' => CuentaContable::where('codigo', '4.1')->value('id'), 'debe' => 0, 'haber' => '75.25'],
            ],
        ])->assertSessionHasNoErrors();

        $id = DB::table('periodos_contables')->where('fecha_inicio', '2025-01-01')->value('id');
        $this->assertNotNull($id);

        return (int) $id;
    }

    public function test_sin_motivo_o_con_motivo_corto_no_se_cierra_el_periodo(): void
    {
        $id = $this->periodoConMovimiento();
        $asientos = AsientoContable::count();

        foreach ([[], ['motivo' => ''], ['motivo' => '   '], ['motivo' => 'abc']] as $cuerpo) {
            $this->post('/periodos/'.$id.'/cierre', $cuerpo)->assertSessionHasErrors('motivo');
        }

        $this->assertSame('abierto', DB::table('periodos_contables')->where('id', $id)->value('estado'));
        $this->assertSame($asientos, AsientoContable::count(), 'Sin motivo no se genera el asiento de cierre.');
        $this->assertSame(0, BitacoraAccion::where('accion', 'periodo.cierre')->count());
    }

    public function test_el_cierre_con_motivo_queda_en_la_bitacora_con_antes_y_despues(): void
    {
        $id = $this->periodoConMovimiento();

        $this->post('/periodos/'.$id.'/cierre', ['motivo' => 'Cierre mensual de enero'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('cerrado', DB::table('periodos_contables')->where('id', $id)->value('estado'));
        $fila = BitacoraAccion::where('accion', 'periodo.cierre')->where('documento_id', $id)->sole();
        $this->assertSame('contable', $fila->ambito);
        $this->assertSame('ejecutada', $fila->resultado);
        $this->assertSame($this->actor->id, $fila->usuario_id);
        $this->assertSame('periodo_contable', $fila->documento_tipo);
        $this->assertSame('Cierre mensual de enero', $fila->motivo);
        $this->assertSame('abierto', $fila->antes['estado']);
        $this->assertSame('cerrado', $fila->despues['estado']);
        $this->assertSame('75.25', $fila->despues['ingresos']);
        $this->assertSame('75.25', $fila->despues['utilidad_neta']);
        $this->assertDatabaseHas('asientos_contables', ['numero_asiento' => $fila->despues['asiento'], 'modulo_origen' => 'cierre_fiscal']);
    }

    public function test_un_periodo_ya_cerrado_no_deja_una_segunda_fila(): void
    {
        $id = $this->periodoConMovimiento();
        $this->post('/periodos/'.$id.'/cierre', ['motivo' => 'Primer cierre válido'])->assertSessionHasNoErrors();

        $this->post('/periodos/'.$id.'/cierre', ['motivo' => 'Segundo intento'])->assertSessionHasErrors('error');

        $this->assertSame(1, BitacoraAccion::where('accion', 'periodo.cierre')->where('documento_id', $id)->count());
    }

    public function test_si_la_bitacora_falla_el_cierre_completo_se_revierte(): void
    {
        $id = $this->periodoConMovimiento();
        $asientos = AsientoContable::count();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->post('/periodos/'.$id.'/cierre', ['motivo' => 'Cierre que debe revertirse'])->assertSessionHasErrors('error');

        $this->assertSame('abierto', DB::table('periodos_contables')->where('id', $id)->value('estado'));
        $this->assertSame($asientos, AsientoContable::count(), 'El asiento de cierre no debe sobrevivir al rollback.');
        $this->assertSame(0, BitacoraAccion::where('accion', 'periodo.cierre')->count());
    }
}
