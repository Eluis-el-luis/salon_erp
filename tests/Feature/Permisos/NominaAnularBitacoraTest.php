<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\CorridaNomina;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\NominaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * POST /nomina/corrida/{id}/anular deja rastro en la bitacora (accion nomina.anular): quien anulo, cuando y por que,
 * dentro de la misma transaccion. El servicio de nomina se sustituye por uno que solo cambia el estado de la corrida:
 * aqui se prueba el cableado de la bitacora; la reversion contable la prueba NominaCorridaTest.
 */
class NominaAnularBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'NA '.$role, 'email' => uniqid('na'.$role).'@na.test', 'password' => 'clave-segura-1',
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'NA '.$role])->id, 'is_active' => true,
        ]);
    }

    private function corrida(Usuario $creador): CorridaNomina
    {
        return CorridaNomina::create([
            'periodo_inicio' => '2026-12-01', 'periodo_fin' => '2026-12-15', 'metodo_pago' => 'efectivo',
            'estado' => 'contabilizada', 'total_ingresos' => 1000, 'total_deducciones' => 100, 'total_neto' => 900,
            'creado_por' => $creador->id,
        ]);
    }

    /** Sustituye NominaService::anular por una version que solo marca la corrida como anulada. */
    private function servicioQueAnula(): void
    {
        $this->mock(NominaService::class, function ($m) {
            $m->shouldReceive('anular')->andReturnUsing(function (CorridaNomina $corrida, string $motivo) {
                CorridaNomina::whereKey($corrida->id)->update(['estado' => 'anulada', 'motivo_anulacion' => $motivo]);
            });
        });
    }

    public function test_anular_con_motivo_deja_la_fila_con_quien_cuando_y_por_que(): void
    {
        $admin = $this->usuario('admin');
        $corrida = $this->corrida($admin);
        $this->servicioQueAnula();

        $this->actingAs($admin)->post('/nomina/corrida/'.$corrida->id.'/anular', ['motivo' => 'Periodo duplicado con la corrida anterior'])
            ->assertRedirect('/nomina')->assertSessionHas('success');

        $fila = BitacoraAccion::where('accion', 'nomina.anular')->where('documento_id', $corrida->id)->sole();
        $this->assertSame($admin->id, $fila->usuario_id);
        $this->assertSame('corrida_nomina', $fila->documento_tipo);
        $this->assertSame('Periodo duplicado con la corrida anterior', $fila->motivo);
        $this->assertSame('contabilizada', $fila->antes['estado']);
        $this->assertSame('900.00', $fila->antes['total_neto']);
        $this->assertSame('anulada', $fila->despues['estado']);
        $this->assertSame('contable', $fila->ambito);
    }

    public function test_sin_motivo_o_con_motivo_corto_no_se_anula_ni_queda_fila(): void
    {
        $admin = $this->usuario('admin');
        $corrida = $this->corrida($admin);
        $this->mock(NominaService::class, fn ($m) => $m->shouldReceive('anular')->never());

        foreach ([[], ['motivo' => 'abc']] as $cuerpo) {
            $this->actingAs($admin)->post('/nomina/corrida/'.$corrida->id.'/anular', $cuerpo)->assertSessionHasErrors('motivo');
        }

        $this->assertSame('contabilizada', $corrida->fresh()->estado);
        $this->assertSame(0, BitacoraAccion::where('accion', 'nomina.anular')->count());
    }

    public function test_si_la_bitacora_falla_la_anulacion_se_revierte_completa(): void
    {
        $admin = $this->usuario('admin');
        $corrida = $this->corrida($admin);
        $this->servicioQueAnula();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->actingAs($admin)->post('/nomina/corrida/'.$corrida->id.'/anular', ['motivo' => 'Motivo valido para anular'])
            ->assertSessionHasErrors('error');

        $c = $corrida->fresh();
        $this->assertSame('contabilizada', $c->estado, 'La corrida no debe quedar anulada si la bitácora falló.');
        $this->assertNull($c->motivo_anulacion);
    }

    public function test_el_contador_y_recepcion_no_anulan(): void
    {
        $corrida = $this->corrida($this->usuario('admin'));
        $this->mock(NominaService::class, fn ($m) => $m->shouldReceive('anular')->never());

        foreach (['contador', 'recepcion', 'estilista'] as $rol) {
            $this->actingAs($this->usuario($rol))->post('/nomina/corrida/'.$corrida->id.'/anular', ['motivo' => 'Motivo valido para anular'])->assertForbidden();
        }
        $this->assertSame(0, BitacoraAccion::where('accion', 'nomina.anular')->count());
    }

    public function test_alvaro_anula_por_el_bypass(): void
    {
        $alvaro = $this->usuario('alvaro');
        $corrida = $this->corrida($alvaro);
        $this->servicioQueAnula();

        $this->actingAs($alvaro)->post('/nomina/corrida/'.$corrida->id.'/anular', ['motivo' => 'Motivo valido para anular'])->assertRedirect('/nomina');

        $this->assertSame(1, BitacoraAccion::where('accion', 'nomina.anular')->count());
    }
}
