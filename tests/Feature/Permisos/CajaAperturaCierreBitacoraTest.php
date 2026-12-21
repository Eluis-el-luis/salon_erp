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

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHasNoErrors()->assertSessionHas('success');

        $sesion = SesionCaja::where('user_id', $recepcion->id)->where('estado', 'abierta')->sole();
        $fila = BitacoraAccion::where('accion', 'caja.abrir')->where('documento_id', $sesion->id)->sole();
        $this->assertSame($recepcion->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('sesion_caja', $fila->documento_tipo);
        $this->assertSame('heredado', $fila->despues['origen_monto']);
    }

    public function test_el_pin_propio_no_abre_la_caja_y_queda_pin_fallido(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_PROPIO])->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(0, SesionCaja::where('user_id', $recepcion->id)->count());
        $this->assertSame(1, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'pin_fallido')->where('usuario_id', $recepcion->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }

    public function test_sin_pin_no_se_abre_la_caja(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', [])->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(0, SesionCaja::where('user_id', $recepcion->id)->count());
    }

    public function test_alvaro_tambien_teclea_su_pin_para_abrir(): void
    {
        $alvaro = $this->alvaro();
        $this->actingAs($alvaro);

        $this->post('/caja/abrir', [])->assertSessionHasErrors('pin_supervisor');
        $this->assertSame(0, SesionCaja::where('user_id', $alvaro->id)->count());

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHasNoErrors();
        $this->assertSame(1, SesionCaja::where('user_id', $alvaro->id)->where('estado', 'abierta')->count());
        $this->assertSame($alvaro->id, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->latest('id')->first()->autorizado_por);
    }

    public function test_si_la_apertura_falla_no_queda_bitacora_ejecutada(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        SesionCaja::creating(function () {
            throw new \Exception('fallo simulado al abrir');
        });
        $this->actingAs($recepcion);

        $this->post('/caja/abrir', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHasErrors('error');

        $this->assertSame(0, BitacoraAccion::where('accion', 'caja.abrir')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }
}
