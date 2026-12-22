<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Fase D: apertura de caja (D7: siempre PIN de un autorizador, tambien Alvaro) y cierre de caja
 * (PIN propio o de autorizador; con diferencia exige motivo). Todo queda en la bitacora.
 */
class CajaAperturaCierreBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private const PIN_PROPIO = '9137';

    /** Conteo de apertura obligatorio para todos (decisión 6): sin cierre previo, la caja está vacía. */
    private const CONTEO_VACIO = ['monto_apertura' => 0, 'monto_apertura_usd' => 0];

    private function usuario(string $role, ?string $pin = self::PIN_PROPIO): Usuario
    {
        return Usuario::create([
            'name' => 'D3 '.$role,
            'email' => uniqid('d3'.$role).'@d3.test',
            'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D3 '.$role])->id,
            'is_active' => true,
        ]);
    }

    private function alvaro(): Usuario
    {
        return $this->usuario('alvaro', self::PIN_ALVARO);
    }

    // ------------------------------------------------------------------ apertura

    public function test_recepcion_abre_con_el_pin_de_alvaro_y_queda_en_la_bitacora(): void
    {
        $alvaro = $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO] + self::CONTEO_VACIO)->assertSessionHasNoErrors()->assertSessionHas('success');

        $sesion = SesionCaja::where('user_id', $recepcion->id)->where('estado', 'abierta')->sole();
        $fila = BitacoraAccion::where('accion', 'caja.abrir')->where('documento_id', $sesion->id)->sole();
        $this->assertSame($recepcion->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('sesion_caja', $fila->documento_tipo);
        // CAJ-01 / decisión 6: todos cuentan al abrir (antes recepción heredaba el monto sin contarlo).
        $this->assertSame('contado', $fila->despues['origen_monto']);
    }

    public function test_el_pin_propio_no_abre_la_caja_y_queda_pin_fallido(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_PROPIO] + self::CONTEO_VACIO)->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(0, SesionCaja::where('user_id', $recepcion->id)->count());
        $this->assertSame(1, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'pin_fallido')->where('usuario_id', $recepcion->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }

    public function test_sin_pin_no_se_abre_la_caja(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', self::CONTEO_VACIO)->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(0, SesionCaja::where('user_id', $recepcion->id)->count());
    }

    public function test_alvaro_tambien_teclea_su_pin_para_abrir(): void
    {
        $alvaro = $this->alvaro();
        $this->actingAs($alvaro);

        $this->post('/caja/abrir', self::CONTEO_VACIO)->assertSessionHasErrors('pin_supervisor');
        $this->assertSame(0, SesionCaja::where('user_id', $alvaro->id)->count());

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO] + self::CONTEO_VACIO)->assertSessionHasNoErrors();
        $this->assertSame(1, SesionCaja::where('user_id', $alvaro->id)->where('estado', 'abierta')->count());
        $this->assertSame($alvaro->id, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->latest('id')->first()->autorizado_por);
    }

    // -------------------------------------------------------------------- cierre

    /** Admin (privilegiado: digita el monto fisico) con un turno abierto de C$ 500 y sin ventas: teorico = 500. */
    private function adminConTurno(): Usuario
    {
        $this->seed(\Database\Seeders\ContabilidadBaseSeeder::class);
        $this->seed(\Database\Seeders\CuentasComplementariasSeeder::class);
        $admin = $this->usuario('admin');
        SesionCaja::create(['user_id' => $admin->id, 'monto_apertura' => 500, 'estado' => 'abierta', 'fecha_apertura' => now()->subHour()]);

        return $admin;
    }

    public function test_cierre_con_diferencia_sin_motivo_se_rechaza_y_no_cambia_nada(): void
    {
        $this->alvaro();
        $admin = $this->adminConTurno();
        $this->actingAs($admin);
        $filas = BitacoraAccion::where('accion', 'caja.cerrar')->count();

        foreach ([null, '', '  ', 'abc'] as $motivo) {
            $this->post('/caja/cerrar', ['monto_fisico' => 480, 'monto_fisico_usd' => 0, 'motivo' => $motivo, 'pin_supervisor' => self::PIN_PROPIO])
                ->assertSessionHasErrors('motivo');
        }

        $sesion = SesionCaja::where('user_id', $admin->id)->sole();
        $this->assertSame('abierta', $sesion->estado);
        $this->assertSame($filas, BitacoraAccion::where('accion', 'caja.cerrar')->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel() - 1, 'La transacción del cierre quedó abierta.');
    }

    public function test_cierre_con_faltante_y_motivo_queda_en_la_bitacora_con_teorico_fisico_y_diferencia(): void
    {
        $this->alvaro();
        $admin = $this->adminConTurno();
        $this->actingAs($admin);

        $this->post('/caja/cerrar', ['monto_fisico' => 480, 'monto_fisico_usd' => 0, 'motivo' => 'Faltante por vuelto mal dado', 'pin_supervisor' => self::PIN_PROPIO])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $sesion = SesionCaja::where('user_id', $admin->id)->sole();
        $this->assertSame('cerrada', $sesion->estado);
        $fila = BitacoraAccion::where('accion', 'caja.cerrar')->where('documento_id', $sesion->id)->sole();
        $this->assertSame('Faltante por vuelto mal dado', $fila->motivo);
        $this->assertSame($admin->id, $fila->usuario_id);
        $this->assertSame('pin_propio', $fila->modo_autorizacion);
        $this->assertEquals(500, $fila->despues['monto_teorico']);
        $this->assertEquals(480, $fila->despues['monto_fisico']);
        $this->assertEquals(-20, $fila->despues['diferencia']);
        $this->assertSame('ARQ-'.str_pad($sesion->id, 5, '0', STR_PAD_LEFT), $fila->despues['asiento']);
        $this->assertDatabaseHas('asientos_contables', ['numero_asiento' => $fila->despues['asiento']]);
    }

    public function test_cierre_exacto_no_exige_motivo(): void
    {
        $this->alvaro();
        $admin = $this->adminConTurno();
        $this->actingAs($admin);

        $this->post('/caja/cerrar', ['monto_fisico' => 500, 'monto_fisico_usd' => 0, 'pin_supervisor' => self::PIN_PROPIO])->assertSessionHasNoErrors();

        $sesion = SesionCaja::where('user_id', $admin->id)->sole();
        $this->assertSame('cerrada', $sesion->estado);
        $fila = BitacoraAccion::where('accion', 'caja.cerrar')->where('documento_id', $sesion->id)->sole();
        $this->assertNull($fila->motivo);
        $this->assertEquals(0, $fila->despues['diferencia']);
    }

    public function test_cierre_con_pin_de_autorizador_registra_al_autorizador(): void
    {
        $alvaro = $this->alvaro();
        $admin = $this->adminConTurno();
        $this->actingAs($admin);

        $this->post('/caja/cerrar', ['monto_fisico' => 500, 'monto_fisico_usd' => 0, 'pin_supervisor' => self::PIN_ALVARO])->assertSessionHasNoErrors();

        $fila = BitacoraAccion::where('accion', 'caja.cerrar')->where('usuario_id', $admin->id)->sole();
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
    }

    public function test_un_pin_incorrecto_en_el_cierre_deja_pin_fallido_y_el_turno_sigue_abierto(): void
    {
        $this->alvaro();
        $admin = $this->adminConTurno();
        $this->actingAs($admin);

        $this->post('/caja/cerrar', ['monto_fisico' => 500, 'monto_fisico_usd' => 0, 'pin_supervisor' => '0000'])->assertSessionHasErrors('pin_supervisor');

        $this->assertSame('abierta', SesionCaja::where('user_id', $admin->id)->sole()->estado);
        $this->assertSame(1, BitacoraAccion::where('accion', 'caja.cerrar')->where('resultado', 'pin_fallido')->where('usuario_id', $admin->id)->count());
    }

    // ------------------------------------------------- cierre con fondo prospectivo

    /**
     * Admin con un turno marcado como fondo prospectivo (cash_refund_version = 1). El escritor real del
     * fondo exige el contexto de demostración (solo disponible en el laboratorio); se sustituye por uno
     * que devuelve el teórico (C$ 500) para ejercitar la rama del controlador.
     */
    private function adminConFondoProspectivo(): array
    {
        $this->seed(\Database\Seeders\ContabilidadBaseSeeder::class);
        $this->seed(\Database\Seeders\CuentasComplementariasSeeder::class);
        $admin = $this->usuario('admin');
        $sesion = SesionCaja::create([
            'user_id' => $admin->id, 'monto_apertura' => 500, 'estado' => 'abierta', 'fecha_apertura' => now()->subHour(),
            'cash_refund_version' => 1,
            'fund_evidence' => ['version' => 1, 'mode' => 'synthetic', 'reference' => 'Fondo de prueba D6', 'actor' => $admin->id, 'confirmed' => true],
        ]);
        $this->app->instance(\App\Services\CashRefundFunds::class, new class extends \App\Services\CashRefundFunds
        {
            public function lock(int $id, array $users): SesionCaja
            {
                return SesionCaja::findOrFail($id);
            }

            public function position(SesionCaja $session): array
            {
                return ['cents' => 50000, 'payment_deltas' => [], 'refund_deltas' => []];
            }
        });

        return [$admin, $sesion];
    }

    public function test_el_cierre_con_fondo_prospectivo_queda_en_la_bitacora(): void
    {
        $this->alvaro();
        [$admin, $sesion] = $this->adminConFondoProspectivo();
        $this->actingAs($admin);

        $this->post('/caja/cerrar', ['monto_fisico' => '500.00', 'pin_supervisor' => self::PIN_PROPIO])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('cerrada', $sesion->fresh()->estado);
        $fila = BitacoraAccion::where('accion', 'caja.cerrar')->where('documento_id', $sesion->id)->sole();
        $this->assertSame($admin->id, $fila->usuario_id);
        $this->assertSame('pin_propio', $fila->modo_autorizacion);
        $this->assertTrue($fila->antes['fondo_prospectivo']);
        $this->assertTrue($fila->despues['fondo_prospectivo']);
        $this->assertEquals(500, $fila->despues['monto_teorico']);
        $this->assertEquals(500, $fila->despues['monto_fisico']);
        $this->assertEquals(0, $fila->despues['diferencia']);
    }

    public function test_el_cierre_prospectivo_con_diferencia_se_rechaza_sin_bitacora_ni_cierre(): void
    {
        $this->alvaro();
        [$admin, $sesion] = $this->adminConFondoProspectivo();
        $this->actingAs($admin);

        $this->post('/caja/cerrar', ['monto_fisico' => '480.00', 'motivo' => 'Faltante en el fondo', 'pin_supervisor' => self::PIN_PROPIO])
            ->assertSessionHasErrors('error');

        $this->assertSame('abierta', $sesion->fresh()->estado);
        $this->assertSame(0, BitacoraAccion::where('accion', 'caja.cerrar')->where('resultado', 'ejecutada')->where('documento_id', $sesion->id)->count());
    }

    public function test_si_la_bitacora_falla_el_cierre_prospectivo_se_revierte(): void
    {
        $this->alvaro();
        [$admin, $sesion] = $this->adminConFondoProspectivo();
        $this->actingAs($admin);
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->post('/caja/cerrar', ['monto_fisico' => '500.00', 'pin_supervisor' => self::PIN_PROPIO])->assertSessionHasErrors('error');

        $this->assertSame('abierta', $sesion->fresh()->estado);
    }

    public function test_si_la_apertura_falla_no_queda_bitacora_ejecutada(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        SesionCaja::creating(function () {
            throw new \Exception('fallo simulado al abrir');
        });
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO] + self::CONTEO_VACIO)->assertSessionHasErrors('error');

        $this->assertSame(0, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }
}
