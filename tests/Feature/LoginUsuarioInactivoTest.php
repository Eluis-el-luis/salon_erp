<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * S1 (docs/AUDITORIA-HALLAZGOS.md SEG-02): un usuario dado de baja
 * (is_active = false) no puede iniciar sesión, sea cual sea su rol.
 */
class LoginUsuarioInactivoTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role, bool $activo): Usuario
    {
        return Usuario::create([
            'name' => 'U '.$role,
            'email' => $role.($activo ? '.activo' : '.inactivo').'@s1.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'S1 '.$role])->id,
            'is_active' => $activo,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function roles(): array
    {
        return ['propietario' => ['alvaro'], 'estilista' => ['estilista']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_un_usuario_inactivo_no_puede_iniciar_sesion(string $role): void
    {
        $u = $this->usuario($role, false);

        $this->post('/login', ['email' => $u->email, 'password' => 'clave-segura-1'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_el_rechazo_no_revela_que_la_cuenta_esta_inactiva(): void
    {
        $inactivo = $this->usuario('estilista', false);

        $generico = 'Las credenciales no coinciden con nuestros registros.';

        $this->post('/login', ['email' => $inactivo->email, 'password' => 'clave-segura-1'])
            ->assertSessionHasErrors(['email' => $generico]);

        $this->post('/login', ['email' => 'no-existe@s1.test', 'password' => 'x'])
            ->assertSessionHasErrors(['email' => $generico]);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('roles')]
    public function test_un_usuario_activo_sigue_entrando(string $role): void
    {
        $u = $this->usuario($role, true);

        $this->post('/login', ['email' => $u->email, 'password' => 'clave-segura-1'])
            ->assertRedirect($role === 'alvaro' ? '/' : '/agenda');

        $this->assertAuthenticatedAs($u);
    }
}
