<?php

namespace Tests\Feature\Permisos;

use App\Models\AccionAutorizador;
use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Dar de baja un servicio (DELETE /servicios/{id}) exige motivo y el PIN de un autorizador, igual que eliminar un
 * producto (EliminarProductoTest): tambien Alvaro teclea el suyo, el PIN propio de admin no vale, un PIN equivocado
 * deja `pin_fallido` y un delegado de la accion autoriza. Sin PIN valido el servicio sigue activo.
 */
class EliminarServicioPinTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private const PIN_PROPIO = '9137';

    private function usuario(string $role, ?string $pin = self::PIN_PROPIO): Usuario
    {
        return Usuario::create([
            'name' => 'SP '.$role, 'email' => uniqid('sp'.$role).'@sp.test', 'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'SP '.$role])->id, 'is_active' => true,
        ]);
    }

    private function alvaro(): Usuario
    {
        return $this->usuario('alvaro', self::PIN_ALVARO);
    }

    private function servicio(): Servicio
    {
        return Servicio::create(['name' => 'Servicio SP '.uniqid(), 'price' => 500, 'duration' => 30, 'is_active' => true]);
    }

    private function baja(Servicio $s, array $cuerpo)
    {
        return $this->deleteJson('/servicios/'.$s->id, $cuerpo);
    }

    public function test_la_politica_de_pin_exige_el_de_un_autorizador_tambien_a_alvaro(): void
    {
        $this->assertSame(['propio' => false, 'exento_alvaro' => false], config('bitacora.pin')['servicio.eliminar']);
    }

    #[DataProvider('rolesConAcceso')]
    public function test_con_motivo_y_pin_de_autorizador_se_da_de_baja_y_queda_quien_autorizo(string $role): void
    {
        $alvaro = $this->alvaro();
        $s = $this->servicio();
        $actor = $role === 'alvaro' ? $alvaro : $this->usuario($role);
        $this->actingAs($actor);

        $this->baja($s, ['motivo' => 'Ya no se ofrece', 'pin_supervisor' => self::PIN_ALVARO])->assertOk();

        $this->assertFalse($s->fresh()->is_active);
        $fila = BitacoraAccion::where('accion', 'servicio.eliminar')->where('documento_id', $s->id)->sole();
        $this->assertSame($actor->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('ejecutada', $fila->resultado);
        $this->assertSame('Ya no se ofrece', $fila->motivo);
    }

    /** @return array<string, array{string}> */
    public static function rolesConAcceso(): array
    {
        return ['admin' => ['admin'], 'alvaro' => ['alvaro']];
    }

    public function test_sin_pin_no_se_da_de_baja_ni_siquiera_alvaro(): void
    {
        $alvaro = $this->alvaro();
        $s = $this->servicio();

        foreach ([$this->usuario('admin'), $alvaro] as $actor) {
            $this->actingAs($actor);
            $this->baja($s, ['motivo' => 'Ya no se ofrece'])->assertStatus(422)->assertJsonValidationErrors('pin_supervisor');
        }

        $this->assertTrue($s->fresh()->is_active);
        $this->assertSame(0, BitacoraAccion::where('accion', 'servicio.eliminar')->where('resultado', 'ejecutada')->count());
    }

    public function test_el_pin_propio_de_admin_no_vale_y_deja_pin_fallido(): void
    {
        $this->alvaro();
        $s = $this->servicio();
        $admin = $this->usuario('admin');
        $this->actingAs($admin);

        $this->baja($s, ['motivo' => 'Ya no se ofrece', 'pin_supervisor' => self::PIN_PROPIO])
            ->assertStatus(422)->assertJsonValidationErrors('pin_supervisor');

        $this->assertTrue($s->fresh()->is_active);
        $this->assertSame(1, BitacoraAccion::where('accion', 'servicio.eliminar')->where('resultado', 'pin_fallido')->where('usuario_id', $admin->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'servicio.eliminar')->where('resultado', 'ejecutada')->where('documento_id', $s->id)->count());
    }

    public function test_un_delegado_de_la_accion_autoriza(): void
    {
        $this->alvaro();
        $delegado = $this->usuario('contador', '5582');
        AccionAutorizador::create(['accion' => 'servicio.eliminar', 'user_id' => $delegado->id]);
        $s = $this->servicio();
        $this->actingAs($this->usuario('admin'));

        $this->baja($s, ['motivo' => 'Autoriza el delegado', 'pin_supervisor' => '5582'])->assertOk();

        $this->assertSame($delegado->id, BitacoraAccion::where('accion', 'servicio.eliminar')->where('documento_id', $s->id)->sole()->autorizado_por);
    }

    public function test_sin_motivo_no_se_da_de_baja_aunque_el_pin_sea_valido(): void
    {
        $this->alvaro();
        $s = $this->servicio();
        $this->actingAs($this->usuario('admin'));

        foreach ([[], ['motivo' => ''], ['motivo' => 'abc']] as $extra) {
            $this->baja($s, $extra + ['pin_supervisor' => self::PIN_ALVARO])->assertStatus(422)->assertJsonValidationErrors('motivo');
        }

        $this->assertTrue($s->fresh()->is_active);
    }

    public function test_recepcion_estilista_y_contador_no_dan_de_baja(): void
    {
        $this->alvaro();
        $s = $this->servicio();

        foreach (['recepcion', 'estilista', 'contador'] as $rol) {
            $this->actingAs($this->usuario($rol));
            $this->baja($s, ['motivo' => 'Ya no se ofrece', 'pin_supervisor' => self::PIN_ALVARO])->assertForbidden();
        }

        $this->assertTrue($s->fresh()->is_active);
        $this->assertSame(0, BitacoraAccion::where('accion', 'servicio.eliminar')->count());
    }
}
