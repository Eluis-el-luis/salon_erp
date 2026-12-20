<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * SEG-15: un usuario dado de baja con la sesión ya abierta debe ser expulsado en
 * su siguiente petición (redirect al login, o 401 en JSON). Complementa S1, que
 * solo impide el login nuevo.
 */
class SesionUsuarioInactivoTest extends TestCase
{
    use DatabaseTransactions;

    private const GENERICO = 'Las credenciales no coinciden con nuestros registros.';

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'U '.$role,
            'email' => $role.'@seg15.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'SEG15 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** Inicia sesión por el formulario real y luego da de baja al usuario en BD. */
    private function conSesionYLuegoBaja(string $role): Usuario
    {
        $u = $this->usuario($role);
        $this->post('/login', ['email' => $u->email, 'password' => 'clave-segura-1'])->assertRedirect();
        $this->assertAuthenticatedAs($u);
        Usuario::whereKey($u->id)->update(['is_active' => false]);
        // En producción cada petición recarga al usuario desde la BD; en pruebas el
        // guard conserva el del login, así que se reinicia para simular la petición nueva.
        $this->app['auth']->forgetGuards();

        return $u;
    }

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return ['alvaro' => ['alvaro'], 'estilista' => ['estilista']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_la_sesion_abierta_de_un_usuario_dado_de_baja_es_expulsada(string $role): void
    {
        $this->conSesionYLuegoBaja($role);

        $this->get('/agenda')
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => self::GENERICO]);
        $this->assertGuest();
    }

    public function test_tras_la_expulsion_ya_no_hay_acceso(): void
    {
        $this->conSesionYLuegoBaja('alvaro');

        $this->get('/agenda')->assertRedirect('/login');
        $this->get('/agenda')->assertRedirect('/login'); // sigue sin sesión
    }

    public function test_peticion_json_de_usuario_dado_de_baja_recibe_401(): void
    {
        $this->conSesionYLuegoBaja('alvaro');

        $this->getJson('/panel/api/datos')->assertStatus(401);
        $this->assertGuest();
    }

    public function test_un_usuario_activo_sigue_con_su_sesion(): void
    {
        $u = $this->usuario('estilista');
        $this->post('/login', ['email' => $u->email, 'password' => 'clave-segura-1'])->assertRedirect('/agenda');

        $this->get('/agenda')->assertOk();
        $this->assertAuthenticatedAs($u);
    }

    public function test_un_visitante_sin_sesion_no_se_ve_afectado(): void
    {
        $this->get('/login')->assertOk();
        $this->get('/agenda')->assertRedirect('/login');
    }
}
