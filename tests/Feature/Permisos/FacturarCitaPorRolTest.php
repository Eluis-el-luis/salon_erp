<?php

namespace Tests\Feature\Permisos;

use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\Usuario;
use App\Models\Venta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * D13 (A10): POST /sales/bill-appointment/{cita} solo para recepcion y admin (alvaro por bypass).
 * El contador no tiene agenda ni factura citas; el estilista tampoco. Esta prueba comprueba la
 * AUTORIZACION: el contador y el estilista reciben 403 y no se crea ninguna venta; los roles
 * permitidos pasan el middleware (el resultado de la facturacion lo cubren las pruebas de citas).
 */
class FacturarCitaPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'A10 '.$role,
            'email' => uniqid('a10f'.$role).'@a10.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A10 '.$role])->id,
            'is_active' => true,
        ]);
    }

    private function cita(): Cita
    {
        $cliente = Cliente::create(['name' => 'Cliente A10 '.uniqid()]);
        $servicio = Servicio::create(['name' => 'Servicio A10 '.uniqid(), 'price' => 100, 'duration' => 45, 'is_active' => true]);

        return Cita::create([
            'client_id' => $cliente->id, 'service_id' => $servicio->id,
            'appointment_date' => '2026-12-01 10:00:00', 'duration_minutes' => 45, 'status' => 'pendiente',
        ]);
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAcceso(): array
    {
        return ['contador' => ['contador'], 'estilista' => ['estilista']];
    }

    /** @return array<string, array{string}> */
    public static function rolesConAcceso(): array
    {
        return ['recepcion' => ['recepcion'], 'admin' => ['admin'], 'alvaro' => ['alvaro']];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinAcceso')]
    public function test_contador_y_estilista_reciben_403_y_no_se_crea_venta(string $role): void
    {
        $cita = $this->cita();
        $ventas = Venta::count();
        $this->actingAs($this->usuario($role));

        $respuesta = $this->postJson('/sales/bill-appointment/'.$cita->id, ['currency' => 'nio'])->assertForbidden();

        // El 403 debe venir del middleware de rol, no del control de turno de caja del controlador.
        $this->assertStringNotContainsString('turno de caja', (string) $respuesta->getContent(), "{$role} llego al controlador.");
        $this->assertSame($ventas, Venta::count());
        $this->assertSame('pendiente', $cita->fresh()->status);
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAcceso')]
    public function test_recepcion_admin_y_alvaro_pasan_la_autorizacion(string $role): void
    {
        $cita = $this->cita();
        $this->actingAs($this->usuario($role));

        $respuesta = $this->postJson('/sales/bill-appointment/'.$cita->id, ['currency' => 'nio']);

        // Sin turno de caja abierto el controlador responde 403 con su propio mensaje ("turno de caja"):
        // eso prueba que el middleware de rol dejo pasar la peticion. El 403 del middleware no trae 'error'.
        if ($respuesta->getStatusCode() === 403) {
            $this->assertStringContainsString('turno de caja', (string) $respuesta->json('error'), "{$role} fue rechazado por el rol.");
        } else {
            $this->assertNotContains($respuesta->getStatusCode(), [401], "{$role} no tiene sesion valida.");
        }
    }

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->post('/sales/bill-appointment/1')->assertRedirect('/login');
    }
}
