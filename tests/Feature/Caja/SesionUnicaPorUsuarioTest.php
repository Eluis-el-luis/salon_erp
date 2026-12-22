<?php

namespace Tests\Feature\Caja;

use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Doble apertura (hallazgo del 2026-12-22): CajaController::open nunca rechazaba una sesión abierta ordinaria; un doble
 * clic o dos pestañas abrían dos turnos del mismo usuario. Ahora se rechaza en el controlador y lo garantiza la base con
 * el índice único `cash_sessions_una_abierta_por_usuario` (migración 2026_12_22_000002).
 */
class SesionUnicaPorUsuarioTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private function usuario(string $role, ?string $pin = null): Usuario
    {
        return Usuario::create([
            'name' => 'SU '.$role, 'email' => uniqid('su'.$role).'@su.test', 'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'SU '.$role])->id, 'is_active' => true,
        ]);
    }

    public function test_una_segunda_apertura_del_mismo_usuario_se_rechaza_sin_crear_sesion_ni_bitacora(): void
    {
        $this->usuario('alvaro', self::PIN_ALVARO);
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 0, 'monto_apertura_usd' => 0])->assertSessionHasNoErrors();
        $primera = SesionCaja::where('user_id', $recepcion->id)->sole();

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO, 'monto_apertura' => 0, 'monto_apertura_usd' => 0])
            ->assertSessionHasErrors(['error' => 'Ya tienes una caja abierta (turno #'.$primera->id.'). Ciérrala antes de abrir otra.']);

        $this->assertSame(1, SesionCaja::where('user_id', $recepcion->id)->count());
        $this->assertSame(1, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }

    public function test_la_base_rechaza_dos_sesiones_abiertas_del_mismo_usuario(): void
    {
        $cajero = $this->usuario('recepcion');
        SesionCaja::create(['user_id' => $cajero->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('cash_sessions_una_abierta_por_usuario');

        DB::transaction(fn () => SesionCaja::create(['user_id' => $cajero->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]));
    }

    public function test_tras_cerrar_se_puede_abrir_otra_y_dos_usuarios_tienen_cada_uno_la_suya(): void
    {
        $a = $this->usuario('recepcion');
        $b = $this->usuario('recepcion');

        $s1 = SesionCaja::create(['user_id' => $a->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        SesionCaja::create(['user_id' => $b->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $s1->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);
        SesionCaja::create(['user_id' => $a->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->assertSame(2, SesionCaja::where('user_id', $a->id)->count());
        $this->assertSame(1, SesionCaja::where('user_id', $a->id)->where('estado', 'abierta')->count());
        $this->assertNull($s1->fresh()->abierta_user_id, 'Una sesión cerrada libera el índice.');
    }
}
