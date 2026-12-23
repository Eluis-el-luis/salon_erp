<?php

namespace Tests\Feature;

use App\Models\CajaChica;
use App\Models\MovimientoCajaChica;
use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\TipoGasto;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * S5 (CAJ-06): el PIN de supervisor, el PIN de seguridad, las contraseñas, y las
 * cookies/headers de sesión no deben escribirse en storage/logs. Cada prueba
 * fuerza el camino de error de un controlador y revisa el contexto que llega a Log.
 */
class LogsSinSecretosTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN = '4826';
    private const CLAVE = 'clave-muy-secreta-99';

    private function usuario(string $role): Usuario
    {
        return Usuario::create([
            'name' => 'U '.$role,
            'email' => $role.'@s5.test',
            'password' => self::CLAVE,
            'pin_seguridad' => Hash::make(self::PIN),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'S5 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /**
     * Devuelve el JSON de todos los contextos con que se llamó a Log::{$nivel}
     * cuyo mensaje contiene $mensaje. Falla si no hubo ninguno (evita pasar en vacío).
     *
     * @return list<string>
     */
    private function contextos(string $nivel, string $mensaje): array
    {
        $capturados = [];
        Log::shouldHaveReceived($nivel)->withArgs(function ($m, $contexto = []) use (&$capturados, $mensaje) {
            if (str_contains((string) $m, $mensaje)) {
                $capturados[] = json_encode($contexto, JSON_UNESCAPED_UNICODE);
            }

            return true;
        });
        $this->assertNotEmpty($capturados, "No se registró Log::{$nivel} con «{$mensaje}»: la prueba no ejercitó el camino de error.");

        return $capturados;
    }

    private function assertSinSecretos(array $contextos): void
    {
        foreach ($contextos as $json) {
            $this->assertStringNotContainsString(self::PIN, $json, 'El PIN aparece en el log.');
            $this->assertStringNotContainsString(self::CLAVE, $json, 'La contraseña aparece en el log.');
        }
    }

    public function test_abrir_caja_con_error_no_registra_el_pin(): void
    {
        $recepcion = $this->usuario('recepcion');
        $this->usuario('alvaro'); // D7: abrir caja exige el PIN de un autorizador (alvaro), no el propio
        SesionCaja::creating(function () {
            throw new \Exception('fallo simulado al abrir');
        });
        Log::spy();

        $this->actingAs($recepcion)->post('/caja/abrir', ['pin_supervisor' => self::PIN, 'monto_apertura' => 0, 'monto_apertura_usd' => 0])
            ->assertSessionHasErrors('error');

        $this->assertSinSecretos($this->contextos('error', 'Error al abrir turno de caja'));
    }

    public function test_cerrar_caja_con_error_no_registra_el_pin(): void
    {
        $recepcion = $this->usuario('recepcion'); // sin turno abierto: el cierre falla en el controlador
        Log::spy();

        $this->actingAs($recepcion)->post('/caja/cerrar', ['pin_supervisor' => self::PIN, 'monto_fisico' => 0, 'monto_fisico_usd' => 0])
            ->assertSessionHasErrors('error');

        $this->assertSinSecretos($this->contextos('error', 'Error al cerrar arqueo de caja'));
    }

    public function test_gasto_de_caja_chica_con_error_no_registra_el_pin(): void
    {
        $this->seed(ContabilidadBaseSeeder::class);
        $admin = $this->usuario('admin');
        $this->usuario('alvaro'); // D10: el gasto exige el PIN de un autorizador (alvaro); el propio de admin no vale
        $caja = CajaChica::create(['codigo' => 'CCH-S5', 'responsable_id' => $admin->id, 'monto_fondo' => 2000, 'estado' => 'activa']);
        $tipo = TipoGasto::create(['codigo' => 'TG-S5', 'nombre' => 'Prueba S5', 'cuenta_contable_id' => \App\Models\CuentaContable::where('codigo', 'like', '6.%')->where('permite_movimiento', true)->value('id')]);
        // Fase 3 (dato de entrada): el gasto sale de la caja abierta de quien registra.
        \App\Models\SesionCaja::create(['user_id' => $admin->id, 'monto_apertura' => 500, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        MovimientoCajaChica::creating(function () {
            throw new \Exception('fallo simulado en caja chica');
        });
        Log::spy();

        $this->actingAs($admin)->post('/caja-chica/gasto', [
            'caja_chica_id' => $caja->id, 'tipo_gasto_id' => $tipo->id,
            'descripcion' => 'Gasto de prueba', 'monto' => 10, 'pin_supervisor' => self::PIN,
        ])->assertSessionHasErrors('error');

        $this->assertSinSecretos($this->contextos('error', 'Error al registrar gasto de caja chica'));
    }

    public function test_error_al_crear_colaborador_no_registra_pin_ni_clave(): void
    {
        $admin = $this->usuario('admin');
        Usuario::creating(function ($u) {
            if ($u->email === 'nuevo@s5.test') {
                throw new \Exception('fallo simulado al crear');
            }
        });
        Log::spy();

        $this->actingAs($admin)->postJson('/empleados', [
            'name' => 'Nuevo', 'email' => 'nuevo@s5.test', 'password' => self::CLAVE,
            'role' => 'recepcion', 'pin_seguridad' => self::PIN,
        ])->assertStatus(500);

        $this->assertSinSecretos($this->contextos('error', 'No se pudo registrar el colaborador'));
    }

    public function test_la_venta_no_registra_cookies_ni_headers_de_sesion(): void
    {
        $recepcion = $this->usuario('recepcion'); // sin caja abierta: responde 403 tras el registro
        Log::spy();

        $this->actingAs($recepcion)
            ->withHeaders(['Cookie' => 'laravel_session=VALOR-DE-SESION-SECRETO', 'Authorization' => 'Bearer TOKEN-SECRETO'])
            ->postJson('/sales', [])
            ->assertForbidden();

        $capturados = $this->contextos('info', 'Venta store llamada');
        foreach ($capturados as $json) {
            $this->assertStringNotContainsString('VALOR-DE-SESION-SECRETO', $json);
            $this->assertStringNotContainsString('TOKEN-SECRETO', $json);
        }
    }
}
