<?php

namespace Tests\Feature\Permisos;

use App\Models\CajaChica;
use App\Models\CuentaContable;
use App\Models\MovimientoCajaChica;
use App\Models\Rol;
use App\Models\TipoGasto;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

/**
 * D10 (A10): recepcion, admin, contador y alvaro usan Caja Chica (/caja-chica y /caja-chica/gasto);
 * estilista no. Cada gasto exige el PIN de un AUTORIZADOR (hoy solo alvaro), nunca el propio: ni el
 * de recepcion, ni el de admin o contador. Recepcion no pasa a ser responsable de la caja.
 *
 * Fixtures propios dentro de una transaccion (se siembra el catalogo base como lo hace
 * LogsSinSecretosTest).
 */
class CajaChicaPorRolTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';
    private const PIN_PROPIO = '9137';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        RateLimiter::clear('pin-supervisor:'.auth()->id());
    }

    private function usuario(string $role, ?string $pin = self::PIN_PROPIO): Usuario
    {
        return Usuario::create([
            'name' => 'A10 '.$role,
            'email' => uniqid('a10'.$role).'@a10.test',
            'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'A10 '.$role])->id,
            'is_active' => true,
        ]);
    }

    /** Alvaro: el autorizador cuyo PIN vale para el gasto. */
    private function alvaro(): Usuario
    {
        return $this->usuario('alvaro', self::PIN_ALVARO);
    }

    /** @return array{0: CajaChica, 1: TipoGasto} */
    private function caja(Usuario $responsable): array
    {
        $caja = CajaChica::create(['codigo' => 'CCH-A10-'.uniqid(), 'responsable_id' => $responsable->id, 'monto_fondo' => 2000, 'estado' => 'activa']);
        $cuentaGasto = CuentaContable::where('codigo', 'like', '6.%')->where('permite_movimiento', true)->value('id');
        $tipo = TipoGasto::create(['codigo' => 'TG-A10-'.uniqid(), 'nombre' => 'Prueba A10', 'cuenta_contable_id' => $cuentaGasto]);

        return [$caja, $tipo];
    }

    /** Fase 3 (dato de entrada): el gasto sale del efectivo de la caja abierta de quien lo registra. */
    private function abrirCaja(Usuario $usuario, float $apertura = 1000): void
    {
        \App\Models\SesionCaja::create(['user_id' => $usuario->id, 'monto_apertura' => $apertura, 'estado' => 'abierta', 'fecha_apertura' => now()]);
    }

    private function cuerpo(CajaChica $caja, TipoGasto $tipo, ?string $pin, float $monto = 25): array
    {
        return array_filter([
            'caja_chica_id' => $caja->id, 'tipo_gasto_id' => $tipo->id,
            'descripcion' => 'Gasto A10', 'monto' => $monto, 'pin_supervisor' => $pin,
        ], fn ($v) => $v !== null);
    }

    /** @return array<string, array{string}> */
    public static function rolesConAcceso(): array
    {
        return ['recepcion' => ['recepcion'], 'admin' => ['admin'], 'contador' => ['contador'], 'alvaro' => ['alvaro']];
    }

    /** @return array<string, array{string}> */
    public static function rolesSinAutorizacion(): array
    {
        return ['recepcion' => ['recepcion'], 'admin' => ['admin'], 'contador' => ['contador']];
    }

    // ----------------------------------------------------------------- acceso

    public function test_sin_sesion_redirige_al_login(): void
    {
        $this->get('/caja-chica')->assertRedirect('/login');
        $this->post('/caja-chica/gasto', [])->assertRedirect('/login');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesConAcceso')]
    public function test_recepcion_admin_contador_y_alvaro_abren_caja_chica(string $role): void
    {
        $this->alvaro();
        $this->actingAs($this->usuario($role));

        $this->get('/caja-chica')->assertOk();
    }

    public function test_el_estilista_no_accede_a_caja_chica_ni_registra_gastos(): void
    {
        $responsable = $this->alvaro();
        [$caja, $tipo] = $this->caja($responsable);
        $antes = MovimientoCajaChica::count();
        $this->actingAs($this->usuario('estilista'));

        $this->get('/caja-chica')->assertForbidden();
        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_ALVARO))->assertForbidden();

        $this->assertSame($antes, MovimientoCajaChica::count());
    }

    // ------------------------------------------------------ responsable de la caja

    public function test_recepcion_no_reasigna_el_responsable_de_la_caja(): void
    {
        $alvaro = $this->alvaro();
        $caja = CajaChica::create(['codigo' => 'CCH-GENERAL', 'responsable_id' => $alvaro->id, 'monto_fondo' => 2000, 'estado' => 'activa']);
        $this->actingAs($this->usuario('recepcion'));

        $this->get('/caja-chica')->assertOk();

        $this->assertSame($alvaro->id, $caja->fresh()->responsable_id);
    }

    public function test_si_recepcion_crea_la_caja_el_responsable_es_alvaro_no_recepcion(): void
    {
        CajaChica::where('codigo', 'CCH-GENERAL')->delete();
        $alvaro = $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        $this->actingAs($recepcion);

        $this->get('/caja-chica')->assertOk();

        $caja = CajaChica::where('codigo', 'CCH-GENERAL')->where('estado', 'activa')->firstOrFail();
        $this->assertNotSame($recepcion->id, $caja->responsable_id);
        $this->assertSame('alvaro', $caja->responsable->role);
        $this->assertNotNull($alvaro->id);
    }

    public function test_admin_si_queda_como_responsable_al_entrar(): void
    {
        $alvaro = $this->alvaro();
        $caja = CajaChica::create(['codigo' => 'CCH-GENERAL', 'responsable_id' => $alvaro->id, 'monto_fondo' => 2000, 'estado' => 'activa']);
        $admin = $this->usuario('admin');
        $this->actingAs($admin);

        $this->get('/caja-chica')->assertOk();

        $this->assertSame($admin->id, $caja->fresh()->responsable_id, 'El comportamiento previo de admin/contador/alvaro no cambia.');
    }

    // ------------------------------------------------------------------- el PIN

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinAutorizacion')]
    public function test_el_pin_propio_no_autoriza_el_gasto(string $role): void
    {
        $this->alvaro();
        $actor = $this->usuario($role);
        [$caja, $tipo] = $this->caja($actor);
        $antes = MovimientoCajaChica::count();
        $this->actingAs($actor);

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_PROPIO))
            ->assertSessionHasErrors('pin_supervisor');

        $this->assertSame($antes, MovimientoCajaChica::count(), 'Sin PIN de autorizador no se guarda el gasto.');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinAutorizacion')]
    public function test_sin_pin_el_gasto_se_rechaza(string $role): void
    {
        $this->alvaro();
        $actor = $this->usuario($role);
        [$caja, $tipo] = $this->caja($actor);
        $antes = MovimientoCajaChica::count();
        $this->actingAs($actor);

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, null))
            ->assertSessionHasErrors('pin_supervisor');

        $this->assertSame($antes, MovimientoCajaChica::count());
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesSinAutorizacion')]
    public function test_con_el_pin_de_alvaro_el_gasto_se_registra_y_contabiliza(string $role): void
    {
        $this->alvaro();
        $actor = $this->usuario($role);
        [$caja, $tipo] = $this->caja($actor);
        $this->abrirCaja($actor);
        $this->actingAs($actor);

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_ALVARO, 25))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $mov = MovimientoCajaChica::where('caja_chica_id', $caja->id)->sole();
        $this->assertEquals(25, (float) $mov->monto);
        $this->assertDatabaseHas('asientos_contables', ['modulo_origen' => 'caja_chica', 'referencia_id' => $mov->id]);
    }

    // ------------------------------------------------------------- bitacora (fase D)

    public function test_el_gasto_queda_en_la_bitacora_con_solicitante_autorizador_y_saldos(): void
    {
        $alvaro = $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        [$caja, $tipo] = $this->caja($alvaro);
        $this->abrirCaja($recepcion);
        $this->actingAs($recepcion);

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_ALVARO, 25))->assertSessionHasNoErrors();

        $mov = MovimientoCajaChica::where('caja_chica_id', $caja->id)->sole();
        $fila = \App\Models\BitacoraAccion::where('accion', 'caja_chica.gasto')->where('documento_id', $mov->id)->sole();
        $this->assertSame('ejecutada', $fila->resultado);
        $this->assertSame('contable', $fila->ambito);
        $this->assertSame($recepcion->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('Gasto A10', $fila->motivo);
        $this->assertEquals(2000, $fila->antes['saldo']);
        $this->assertEquals(1975, $fila->despues['saldo']);
        $this->assertEquals(25, $fila->despues['monto']);
        $this->assertStringContainsString('caja-chica/gasto', $fila->ruta);
    }

    public function test_un_pin_propio_deja_pin_fallido_y_ningun_gasto_ejecutado(): void
    {
        $alvaro = $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        [$caja, $tipo] = $this->caja($alvaro);
        $this->actingAs($recepcion);

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_PROPIO, 25))->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(1, \App\Models\BitacoraAccion::where('accion', 'caja_chica.gasto')->where('resultado', 'pin_fallido')->where('usuario_id', $recepcion->id)->count());
        $this->assertSame(0, \App\Models\BitacoraAccion::where('accion', 'caja_chica.gasto')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }

    public function test_un_gasto_sin_fondos_no_deja_bitacora_ni_movimiento(): void
    {
        $alvaro = $this->alvaro();
        [$caja, $tipo] = $this->caja($alvaro);
        $this->actingAs($alvaro);
        $antes = \App\Models\BitacoraAccion::where('resultado', 'ejecutada')->count();

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_ALVARO, 5000))->assertSessionHasErrors('error');

        $this->assertSame(0, MovimientoCajaChica::where('caja_chica_id', $caja->id)->count());
        $this->assertSame($antes, \App\Models\BitacoraAccion::where('resultado', 'ejecutada')->count());
        $this->assertSame(0, \Illuminate\Support\Facades\DB::transactionLevel() - 1, 'La transacción del controlador quedó abierta.');
    }

    public function test_alvaro_tambien_teclea_su_pin_como_autorizador(): void
    {
        $alvaro = $this->alvaro();
        [$caja, $tipo] = $this->caja($alvaro);
        $this->abrirCaja($alvaro);
        $this->actingAs($alvaro);

        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, null))->assertSessionHasErrors('pin_supervisor');
        $this->post('/caja-chica/gasto', $this->cuerpo($caja, $tipo, self::PIN_ALVARO))->assertSessionHasNoErrors();

        $this->assertSame(1, MovimientoCajaChica::where('caja_chica_id', $caja->id)->count());
    }
}
