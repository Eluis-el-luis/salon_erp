<?php

namespace Tests\Feature\Permisos;

use App\Models\AccionAutorizador;
use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * D8: /autorizaciones es solo de alvaro. Elige a quien delega el PIN de cada accion; no puede
 * quitarse a si mismo; cada cambio queda en la bitacora con la lista antes y despues.
 */
class AutorizacionesPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role, ?string $pin = '9137', bool $activo = true): Usuario
    {
        return Usuario::create([
            'name' => 'D8 '.$role.' '.uniqid(),
            'email' => uniqid('d8'.$role).'@d8.test',
            'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D8 '.$role])->id,
            'is_active' => $activo,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAcceso(): array
    {
        return ['admin' => ['admin'], 'contador' => ['contador'], 'recepcion' => ['recepcion'], 'estilista' => ['estilista']];
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->get('/autorizaciones')->assertRedirect('/login');
        $this->post('/autorizaciones', [])->assertRedirect('/login');
    }

    #[DataProvider('rolesSinAcceso')]
    public function test_solo_alvaro_entra_y_nada_cambia_para_los_demas(string $role): void
    {
        $delegable = $this->usuario('admin');
        $this->actingAs($this->usuario($role));
        $antes = AccionAutorizador::count();

        $this->get('/autorizaciones')->assertForbidden();
        $this->post('/autorizaciones', ['accion' => 'descuento.manual', 'usuarios' => [$delegable->id]])->assertForbidden();

        $this->assertSame($antes, AccionAutorizador::count());
    }

    public function test_alvaro_ve_las_acciones_con_pin(): void
    {
        $this->actingAs($this->usuario('alvaro'));

        $r = $this->get('/autorizaciones')->assertOk();
        foreach (array_keys(config('bitacora.pin')) as $clave) {
            $r->assertSee(config('bitacora.acciones')[$clave]['etiqueta']);
        }
    }

    public function test_alvaro_delega_cambia_y_quita_y_cada_cambio_queda_en_la_bitacora(): void
    {
        $alvaro = $this->usuario('alvaro');
        $a = $this->usuario('admin');
        $b = $this->usuario('recepcion');
        $this->actingAs($alvaro);
        $filas = BitacoraAccion::where('accion', 'autorizadores.editar')->count();

        $this->post('/autorizaciones', ['accion' => 'descuento.manual', 'usuarios' => [$a->id]])->assertSessionHasNoErrors();
        $this->assertSame([$a->id], AccionAutorizador::where('accion', 'descuento.manual')->pluck('user_id')->all());

        $this->post('/autorizaciones', ['accion' => 'descuento.manual', 'usuarios' => [$b->id]])->assertSessionHasNoErrors();
        $this->assertSame([$b->id], AccionAutorizador::where('accion', 'descuento.manual')->pluck('user_id')->all());

        $this->post('/autorizaciones', ['accion' => 'descuento.manual', 'usuarios' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, AccionAutorizador::where('accion', 'descuento.manual')->count());

        $registros = BitacoraAccion::where('accion', 'autorizadores.editar')->orderBy('id')->get()->slice($filas)->values();
        $this->assertCount(3, $registros);
        $this->assertSame($alvaro->id, $registros[0]->usuario_id);
        $this->assertSame('descuento.manual', $registros[0]->despues['accion']);
        $this->assertSame([], $registros[0]->antes['autorizadores']);
        $this->assertSame($a->id, $registros[0]->despues['autorizadores'][0]['id']);
        $this->assertSame($a->id, $registros[1]->antes['autorizadores'][0]['id']);
        $this->assertSame($b->id, $registros[1]->despues['autorizadores'][0]['id']);
        $this->assertSame([], $registros[2]->despues['autorizadores']);
    }

    public function test_un_guardado_sin_cambios_no_escribe_bitacora(): void
    {
        $this->actingAs($this->usuario('alvaro'));
        $antes = BitacoraAccion::where('accion', 'autorizadores.editar')->count();

        $this->post('/autorizaciones', ['accion' => 'venta.anular', 'usuarios' => []])->assertSessionHasNoErrors();

        $this->assertSame($antes, BitacoraAccion::where('accion', 'autorizadores.editar')->count());
    }

    public function test_no_se_delega_a_alvaro_inactivos_sin_pin_ni_a_usuarios_inexistentes(): void
    {
        $this->actingAs($this->usuario('alvaro'));
        $otroAlvaro = $this->usuario('alvaro');
        $inactivo = $this->usuario('admin', '9137', false);
        $sinPin = $this->usuario('admin', null);

        foreach ([[$otroAlvaro->id], [$inactivo->id], [$sinPin->id], [99999999]] as $usuarios) {
            $this->post('/autorizaciones', ['accion' => 'caja.abrir', 'usuarios' => $usuarios])->assertSessionHasErrors('usuarios');
        }
        $this->assertSame(0, AccionAutorizador::where('accion', 'caja.abrir')->count());
    }

    public function test_una_accion_desconocida_se_rechaza(): void
    {
        $this->actingAs($this->usuario('alvaro'));

        $this->post('/autorizaciones', ['accion' => 'asiento.manual', 'usuarios' => []])->assertSessionHasErrors('accion');
        $this->post('/autorizaciones', ['accion' => 'inventada.accion', 'usuarios' => []])->assertSessionHasErrors('accion');
    }
}
