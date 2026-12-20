<?php

namespace Tests\Feature\Permisos;

use App\Models\RetiroPropietario;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * D1 (docs/REQUISITOS-Y-DECISIONES.md): los retiros del propietario son solo para
 * alvaro (bypass de RoleMiddleware) y contador. admin, recepcion y estilista reciben 403.
 * Los usuarios se crean dentro de la prueba (sin fixtures sembrados).
 */
class RetirosPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private const PAGINA_MENU = '/historial-ventas';

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'U '.$role,
            'email' => $role.'@retiros-d1.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D1 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function rolesPermitidos(): array
    {
        return ['alvaro' => ['alvaro'], 'contador' => ['contador']];
    }

    /** @return array<string, array{string}> */
    public static function rolesDenegados(): array
    {
        return ['admin' => ['admin'], 'recepcion' => ['recepcion'], 'estilista' => ['estilista']];
    }

    #[DataProvider('rolesPermitidos')]
    public function test_get_retiros_permitido(string $role): void
    {
        $this->actingAs($this->usuario($role))->get('/retiros')->assertOk();
    }

    #[DataProvider('rolesDenegados')]
    public function test_get_retiros_denegado(string $role): void
    {
        $this->actingAs($this->usuario($role))->get('/retiros')->assertForbidden();
    }

    public function test_get_retiros_sin_sesion_redirige_al_login(): void
    {
        $this->get('/retiros')->assertRedirect('/login');
    }

    #[DataProvider('rolesPermitidos')]
    public function test_post_retiros_llega_al_controlador(string $role): void
    {
        $antes = RetiroPropietario::count();

        // Datos vacios: la validacion del controlador falla, no el middleware (403).
        // /retiros no esta entre las rutas que renderizan JSON (bootstrap/app.php),
        // asi que el error de validacion llega como redireccion con errores en sesion.
        $this->actingAs($this->usuario($role))
            ->postJson('/retiros', [])
            ->assertRedirect()
            ->assertSessionHasErrors(['fecha', 'monto', 'moneda', 'metodo_pago', 'concepto']);

        $this->assertSame($antes, RetiroPropietario::count());
    }

    #[DataProvider('rolesDenegados')]
    public function test_post_retiros_denegado_no_crea_registros(string $role): void
    {
        $antes = RetiroPropietario::count();

        $this->actingAs($this->usuario($role))->postJson('/retiros', [
            'fecha' => now()->toDateString(),
            'monto' => 100,
            'moneda' => 'nio',
            'metodo_pago' => 'efectivo',
            'concepto' => 'Intento no autorizado',
        ])->assertForbidden();

        $this->assertSame($antes, RetiroPropietario::count());
    }

    public function test_post_retiros_sin_sesion_no_crea_registros(): void
    {
        $antes = RetiroPropietario::count();

        // El middleware de rol redirige al login (tambien en peticiones JSON).
        $this->postJson('/retiros', [])->assertRedirect('/login');

        $this->assertSame($antes, RetiroPropietario::count());
    }

    public function test_el_menu_no_muestra_retiros_a_admin_y_si_a_contador(): void
    {
        $enlace = 'href="'.url('/retiros').'"';

        // /historial-ventas la pueden ver admin y contador y no exige datos sembrados.
        $htmlAdmin = $this->actingAs($this->usuario('admin'))->get(self::PAGINA_MENU)->assertOk()->getContent();
        $this->assertStringNotContainsString($enlace, $htmlAdmin);
        // Control: el mismo menu si lista lo que admin conserva (bancos y reportes).
        $this->assertStringContainsString('href="'.url('/reportes').'"', $htmlAdmin);
        $this->assertStringContainsString('href="'.url('/bancos').'"', $htmlAdmin);

        $htmlContador = $this->actingAs($this->usuario('contador'))->get(self::PAGINA_MENU)->assertOk()->getContent();
        $this->assertStringContainsString($enlace, $htmlContador);
    }

    public function test_el_menu_muestra_retiros_a_alvaro(): void
    {
        $html = $this->actingAs($this->usuario('alvaro'))->get(self::PAGINA_MENU)->assertOk()->getContent();

        $this->assertStringContainsString('href="'.url('/retiros').'"', $html);
    }
}
