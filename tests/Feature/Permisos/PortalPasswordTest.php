<?php

namespace Tests\Feature\Permisos;

use App\Models\BitacoraAccion;
use App\Models\PortalColaboradorToken;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * POST /portal/perfil/password: antes la ruta apuntaba a un metodo inexistente (500). Ahora exige la contrasena
 * actual, valida la nueva, limita los intentos y NO registra ninguna contrasena: la bitacora solo guarda que cambio.
 */
class PortalPasswordTest extends TestCase
{
    use DatabaseTransactions;

    private const ACTUAL = 'clave-actual-1';

    private const NUEVA = 'clave-nueva-2026';

    private function usuario(string $role = 'estilista'): Usuario
    {
        $u = Usuario::create([
            'name' => 'Portal '.$role, 'email' => uniqid('pp'.$role).'@pp.test', 'password' => self::ACTUAL,
            'role' => $role, 'role_id' => Rol::firstOrCreate(['name' => 'Portal '.$role])->id, 'is_active' => true,
        ]);
        RateLimiter::clear('portal-password:'.$u->id);

        return $u;
    }

    /** Entra como el usuario con su token de portal en la sesion. */
    private function entrar(Usuario $u)
    {
        $token = PortalColaboradorToken::create([
            'usuario_id' => $u->id, 'token' => bin2hex(random_bytes(16)), 'expira_en' => now()->addDay(), 'activo' => true,
        ]);

        return $this->actingAs($u)->withSession(['portal_token' => $token->token]);
    }

    private function cambiar(Usuario $u, array $cuerpo)
    {
        return $this->entrar($u)->post('/portal/perfil/password', $cuerpo);
    }

    private function cuerpo(array $extra = []): array
    {
        return array_replace(['current_password' => self::ACTUAL, 'password' => self::NUEVA, 'password_confirmation' => self::NUEVA], $extra);
    }

    public function test_con_la_contrasena_actual_se_cambia_y_la_bitacora_no_guarda_ninguna_contrasena(): void
    {
        $u = $this->usuario();

        $this->cambiar($u, $this->cuerpo())->assertSessionHas('success')->assertSessionMissing('error');

        $this->assertTrue(Hash::check(self::NUEVA, $u->fresh()->password));
        $this->assertFalse(Hash::check(self::ACTUAL, $u->fresh()->password));
        $fila = BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $u->id)->sole();
        $this->assertSame($u->id, $fila->usuario_id);
        $this->assertTrue($fila->despues['password_cambiada']);
        $this->assertSame('portal_colaborador', $fila->despues['origen']);
        $volcado = json_encode($fila->toArray());
        foreach ([self::ACTUAL, self::NUEVA, $u->fresh()->password] as $secreto) {
            $this->assertStringNotContainsString($secreto, $volcado, 'La bitacora no guarda contrasenas ni su hash.');
        }
    }

    public function test_no_devuelve_las_contrasenas_a_la_sesion(): void
    {
        $u = $this->usuario();

        $r = $this->cambiar($u, $this->cuerpo(['current_password' => 'equivocada-123']));

        $r->assertSessionMissing('_old_input');
        $this->assertStringNotContainsString('equivocada-123', json_encode(session()->all()));
        $this->assertStringNotContainsString(self::NUEVA, json_encode(session()->all()));
    }

    public function test_con_la_contrasena_actual_equivocada_no_cambia_nada_ni_deja_fila(): void
    {
        $u = $this->usuario();

        $this->cambiar($u, $this->cuerpo(['current_password' => 'equivocada-123']))->assertSessionHas('error', 'La contraseña actual no es correcta.');

        $this->assertTrue(Hash::check(self::ACTUAL, $u->fresh()->password));
        $this->assertSame(0, BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $u->id)->count());
    }

    public function test_cinco_intentos_fallidos_bloquean_incluso_la_contrasena_correcta(): void
    {
        $u = $this->usuario();
        for ($i = 0; $i < 5; $i++) {
            $this->cambiar($u, $this->cuerpo(['current_password' => 'equivocada-123']));
        }

        $r = $this->cambiar($u, $this->cuerpo());

        $this->assertStringContainsString('Demasiados intentos', (string) session('error'));
        $this->assertTrue(Hash::check(self::ACTUAL, $u->fresh()->password), 'Bloqueado: no cambia ni con la correcta.');
        RateLimiter::clear('portal-password:'.$u->id);
    }

    public function test_la_validacion_de_la_nueva_contrasena(): void
    {
        $u = $this->usuario();
        $casos = [
            'sin actual' => [$this->cuerpo(['current_password' => '']), 'Escriba su contraseña actual.'],
            'corta' => [$this->cuerpo(['password' => 'corta1', 'password_confirmation' => 'corta1']), 'al menos 8'],
            'sin confirmar' => [$this->cuerpo(['password_confirmation' => 'otra-distinta-1']), 'confirmación'],
            'igual a la actual' => [$this->cuerpo(['password' => self::ACTUAL, 'password_confirmation' => self::ACTUAL]), 'distinta de la actual'],
        ];

        foreach ($casos as $nombre => [$cuerpo, $fragmento]) {
            $this->cambiar($u, $cuerpo);
            $this->assertStringContainsString($fragmento, (string) session('error'), $nombre);
            $this->assertTrue(Hash::check(self::ACTUAL, $u->fresh()->password), $nombre);
        }
        $this->assertSame(0, BitacoraAccion::where('accion', 'usuario.editar')->where('documento_id', $u->id)->count());
    }

    public function test_sin_token_de_portal_redirige_al_login_del_portal_y_no_cambia_nada(): void
    {
        $u = $this->usuario();

        $this->actingAs($u)->post('/portal/perfil/password', $this->cuerpo())->assertRedirect(route('portal.login'));

        $this->assertTrue(Hash::check(self::ACTUAL, $u->fresh()->password));
    }

    public function test_sin_sesion_no_cambia_nada(): void
    {
        $u = $this->usuario();

        $this->post('/portal/perfil/password', $this->cuerpo())->assertRedirect();

        $this->assertTrue(Hash::check(self::ACTUAL, $u->fresh()->password));
    }

    public function test_nadie_cambia_la_contrasena_de_otro(): void
    {
        $victima = $this->usuario();
        $atacante = $this->usuario('recepcion');
        // La sesion es de `atacante`, pero el token del portal es de `victima`.
        $token = PortalColaboradorToken::create([
            'usuario_id' => $victima->id, 'token' => bin2hex(random_bytes(16)), 'expira_en' => now()->addDay(), 'activo' => true,
        ]);

        $this->actingAs($atacante)->withSession(['portal_token' => $token->token])
            ->post('/portal/perfil/password', $this->cuerpo())->assertForbidden();

        $this->assertTrue(Hash::check(self::ACTUAL, $victima->fresh()->password));
        $this->assertTrue(Hash::check(self::ACTUAL, $atacante->fresh()->password));
    }

    public function test_si_la_bitacora_falla_la_contrasena_no_cambia(): void
    {
        $u = $this->usuario();
        BitacoraAccion::creating(function () {
            throw new \RuntimeException('fallo simulado de la bitácora');
        });

        $this->cambiar($u, $this->cuerpo())->assertStatus(500);

        $this->assertTrue(Hash::check(self::ACTUAL, $u->fresh()->password));
    }

    public function test_cualquier_rol_con_sesion_cambia_la_suya(): void
    {
        foreach (['alvaro', 'admin', 'contador', 'recepcion', 'estilista'] as $rol) {
            $u = $this->usuario($rol);
            $this->cambiar($u, $this->cuerpo())->assertSessionHas('success');
            $this->assertTrue(Hash::check(self::NUEVA, $u->fresh()->password), $rol);
        }
    }
}
