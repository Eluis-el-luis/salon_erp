<?php

namespace Tests\Feature;

use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * S3 (SEG-03): la API de lectura del panel (KPIs del mayor, cobros por método,
 * tickets y asientos) es solo para alvaro y contador. Los demás roles reciben 403
 * y sin sesión 401. La meta mensual conserva su regla (role:admin; alvaro por bypass).
 */
class PanelApiRolesTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'U '.$role,
            'email' => $role.'@s3.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'S3 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** @return array<string, array{string}> */
    public static function rolesDenegados(): array
    {
        return ['estilista' => ['estilista'], 'recepcion' => ['recepcion'], 'admin' => ['admin']];
    }

    /** @return array<string, array{string}> */
    public static function rolesPermitidos(): array
    {
        return ['contador' => ['contador'], 'alvaro' => ['alvaro']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesDenegados')]
    public function test_los_roles_no_financieros_no_leen_el_panel(string $role): void
    {
        $this->actingAs($this->usuario($role));

        $this->getJson('/panel/api/datos?rango=mes')->assertForbidden();
        $this->getJson('/panel/api/movimientos/1')->assertForbidden();
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesPermitidos')]
    public function test_alvaro_y_contador_siguen_leyendo_el_panel(string $role): void
    {
        $this->actingAs($this->usuario($role));

        $this->getJson('/panel/api/datos?rango=mes')->assertOk()->assertJsonStructure(['kpis']);
        // Un ticket inexistente llega al controlador (404 de dominio), no al middleware (403).
        $this->getJson('/panel/api/movimientos/999999')->assertNotFound();
    }

    public function test_sin_sesion_el_panel_responde_401(): void
    {
        $this->getJson('/panel/api/datos')->assertUnauthorized();
        $this->getJson('/panel/api/movimientos/1')->assertUnauthorized();
    }

    public function test_la_meta_mensual_conserva_su_regla(): void
    {
        $this->actingAs($this->usuario('recepcion'))->postJson('/panel/api/meta', ['monto' => 1000])->assertForbidden();
        $this->actingAs($this->usuario('contador'))->postJson('/panel/api/meta', ['monto' => 1000])->assertForbidden();
    }
}
