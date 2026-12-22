<?php

namespace Tests\Feature;

use App\Models\AccionAutorizador;
use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\BitacoraService;
use App\Support\Autorizacion;
use App\Traits\AutorizaPinSupervisor;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Fase D (D2, D7, D8, D10): política de PIN por acción y autorizadores delegados.
 * Requiere las migraciones 2026_12_21_000001 y 000002 aplicadas en salon_erp_test.
 */
class AutorizacionPorAccionTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private const PIN_PROPIO = '9137';

    private const PIN_DELEGADO = '5582';

    private function usuario(string $role, ?string $pin = self::PIN_PROPIO, bool $activo = true): Usuario
    {
        return Usuario::create([
            'name' => 'D2 '.$role,
            'email' => uniqid('d2'.$role).'@d2.test',
            'password' => 'clave-segura-1',
            'pin_seguridad' => $pin === null ? null : Hash::make($pin),
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D2 '.$role])->id,
            'is_active' => $activo,
        ]);
    }

    private function alvaro(): Usuario
    {
        return $this->usuario('alvaro', self::PIN_ALVARO);
    }

    /** Llama al método protegido del trait con el PIN dado. */
    private function autorizar(Usuario $actor, string $accion, ?string $pin): Autorizacion
    {
        $this->actingAs($actor);
        $request = Request::create('/prueba', 'POST', $pin === null ? [] : ['pin_supervisor' => $pin]);
        $llamador = new class
        {
            use AutorizaPinSupervisor;

            public function llamar(Request $r, string $accion): Autorizacion
            {
                return $this->autorizarAccion($r, $accion, ['documento_tipo' => 'prueba', 'documento_id' => 9]);
            }
        };

        return $llamador->llamar($request, $accion);
    }

    private function falla(Usuario $actor, string $accion, ?string $pin): ValidationException
    {
        try {
            $this->autorizar($actor, $accion, $pin);
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('pin_supervisor', $e->errors());

            return $e;
        }
        $this->fail('La autorización debía fallar.');
    }

    protected function setUp(): void
    {
        parent::setUp();
        RateLimiter::clear('pin-supervisor:'.'0');
    }

    // ---------------------------------------------------------- D10: sin PIN propio

    public function test_el_pin_propio_no_vale_en_el_gasto_de_caja_chica_y_queda_el_pin_fallido(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion', self::PIN_PROPIO);
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);
        $antes = BitacoraAccion::where('resultado', 'pin_fallido')->count();

        $this->falla($recepcion, 'caja_chica.gasto', self::PIN_PROPIO);

        $fila = BitacoraAccion::where('resultado', 'pin_fallido')->latest('id')->first();
        $this->assertSame($antes + 1, BitacoraAccion::where('resultado', 'pin_fallido')->count());
        $this->assertSame('caja_chica.gasto', $fila->accion);
        $this->assertSame($recepcion->id, $fila->usuario_id);
        $this->assertNull($fila->autorizado_por);
        $this->assertSame('prueba', $fila->documento_tipo);
        $this->assertNull($fila->motivo);
    }

    public function test_el_pin_de_alvaro_autoriza_y_el_resultado_trae_solicitante_y_autorizador(): void
    {
        $alvaro = $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);

        $a = $this->autorizar($recepcion, 'caja_chica.gasto', self::PIN_ALVARO);

        $this->assertSame('pin_autorizador', $a->modo);
        $this->assertSame($recepcion->id, $a->solicitante->id);
        $this->assertSame($alvaro->id, $a->autorizador->id);
        $this->assertSame(
            ['usuario_id' => $recepcion->id, 'autorizado_por' => $alvaro->id, 'modo' => 'pin_autorizador'],
            $a->paraBitacora()
        );
    }

    // ---------------------------------------------------------- D7: apertura, descuento, cierre

    public function test_alvaro_tambien_teclea_su_pin_en_la_apertura_de_caja(): void
    {
        $alvaro = $this->alvaro();
        RateLimiter::clear('pin-supervisor:'.$alvaro->id);

        $this->falla($alvaro, 'caja.abrir', null);
        $a = $this->autorizar($alvaro, 'caja.abrir', self::PIN_ALVARO);

        $this->assertSame('pin_autorizador', $a->modo);
        $this->assertSame($alvaro->id, $a->autorizador->id);
    }

    public function test_alvaro_queda_exento_del_pin_en_descuentos_pero_los_demas_no(): void
    {
        $alvaro = $this->alvaro();
        $admin = $this->usuario('admin');
        RateLimiter::clear('pin-supervisor:'.$admin->id);

        $a = $this->autorizar($alvaro, 'descuento.manual', null);
        $this->assertSame('sin_pin_propietario', $a->modo);
        $this->assertNull($a->autorizador);

        $this->falla($admin, 'descuento.manual', null);
        $this->falla($admin, 'descuento.manual', self::PIN_PROPIO);
        $this->assertSame('pin_autorizador', $this->autorizar($admin, 'descuento.manual', self::PIN_ALVARO)->modo);
    }

    public function test_el_cierre_de_caja_acepta_el_pin_propio_o_el_de_un_autorizador(): void
    {
        $alvaro = $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);

        $propio = $this->autorizar($recepcion, 'caja.cerrar', self::PIN_PROPIO);
        $this->assertSame('pin_propio', $propio->modo);
        $this->assertSame($recepcion->id, $propio->autorizador->id);

        $ajeno = $this->autorizar($recepcion, 'caja.cerrar', self::PIN_ALVARO);
        $this->assertSame('pin_autorizador', $ajeno->modo);
        $this->assertSame($alvaro->id, $ajeno->autorizador->id);
    }

    // ---------------------------------------------------------- D8: delegados por acción

    public function test_un_delegado_solo_autoriza_las_acciones_de_su_lista(): void
    {
        $this->alvaro();
        $delegado = $this->usuario('admin', self::PIN_DELEGADO);
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);
        AccionAutorizador::create(['accion' => 'descuento.manual', 'user_id' => $delegado->id]);

        $a = $this->autorizar($recepcion, 'descuento.manual', self::PIN_DELEGADO);
        $this->assertSame('pin_autorizador', $a->modo);
        $this->assertSame($delegado->id, $a->autorizador->id);

        // Otra acción: el delegado no vale (un PIN nunca eleva permisos fuera de su lista).
        $this->falla($recepcion, 'caja_chica.gasto', self::PIN_DELEGADO);
        $this->falla($recepcion, 'venta.anular', self::PIN_DELEGADO);
    }

    public function test_un_delegado_inactivo_o_sin_pin_no_autoriza(): void
    {
        $this->alvaro();
        $inactivo = $this->usuario('admin', self::PIN_DELEGADO, activo: false);
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);
        AccionAutorizador::create(['accion' => 'producto.eliminar', 'user_id' => $inactivo->id]);

        $this->falla($recepcion, 'producto.eliminar', self::PIN_DELEGADO);
    }

    public function test_sin_delegados_solo_alvaro_autoriza(): void
    {
        $this->alvaro();
        $this->usuario('admin', self::PIN_DELEGADO);
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);

        $this->assertSame(0, AccionAutorizador::where('accion', 'venta.anular')->count());
        $this->falla($recepcion, 'venta.anular', self::PIN_DELEGADO);
        $this->assertSame('pin_autorizador', $this->autorizar($recepcion, 'venta.anular', self::PIN_ALVARO)->modo);
    }

    // ---------------------------------------------------------- reglas generales

    public function test_pin_vacio_o_mal_formado_se_rechaza_sin_contar_como_intento_fallido(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);
        $antes = BitacoraAccion::count();

        $this->falla($recepcion, 'caja_chica.gasto', null);
        $this->falla($recepcion, 'caja_chica.gasto', 'abc');

        $this->assertSame($antes, BitacoraAccion::count());
    }

    public function test_el_limite_de_intentos_sigue_siendo_5_por_minuto(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);

        for ($i = 0; $i < 5; $i++) {
            $this->falla($recepcion, 'caja_chica.gasto', '0000');
        }
        $e = $this->falla($recepcion, 'caja_chica.gasto', self::PIN_ALVARO);

        $this->assertStringContainsString('Demasiados intentos', $e->errors()['pin_supervisor'][0]);
    }

    public function test_el_pin_fallido_sobrevive_al_rollback_de_la_accion_posterior(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);
        $this->falla($recepcion, 'venta.anular', '0000');

        DB::beginTransaction();
        app(BitacoraService::class)->registrar('venta.anular', ['motivo' => 'Prueba de rollback']);
        DB::rollBack();

        $this->assertSame(1, BitacoraAccion::where('accion', 'venta.anular')->where('resultado', 'pin_fallido')->where('usuario_id', $recepcion->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'venta.anular')->where('resultado', 'ejecutada')->where('usuario_id', $recepcion->id)->count());
    }

    public function test_el_pin_nunca_se_escribe_en_el_log_ni_en_la_bitacora(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');
        RateLimiter::clear('pin-supervisor:'.$recepcion->id);
        Log::spy();

        $this->autorizar($recepcion, 'caja_chica.gasto', self::PIN_ALVARO);
        $this->falla($recepcion, 'caja_chica.gasto', '7777');

        Log::shouldHaveReceived('info')->withArgs(function ($mensaje, $contexto = []) {
            $json = json_encode($contexto);
            $this->assertStringNotContainsString(self::PIN_ALVARO, $json);

            return true;
        });
        $filas = json_encode(DB::table('bitacora_acciones')->get()->all());
        $this->assertStringNotContainsString('7777', $filas);
        $this->assertStringNotContainsString(self::PIN_ALVARO, $filas);
    }

    public function test_una_accion_sin_politica_de_pin_se_rechaza(): void
    {
        $this->alvaro();
        $recepcion = $this->usuario('recepcion');

        $this->expectException(\InvalidArgumentException::class);
        $this->autorizar($recepcion, 'asiento.manual', self::PIN_ALVARO);
    }

    public function test_la_politica_de_pin_es_coherente_con_el_catalogo(): void
    {
        $acciones = config('bitacora.acciones');
        foreach (config('bitacora.pin') as $clave => $politica) {
            $this->assertArrayHasKey($clave, $acciones, "{$clave} tiene política de PIN pero no está en el catálogo.");
            $this->assertIsBool($politica['propio']);
            $this->assertIsBool($politica['exento_alvaro']);
        }
        // D10: el gasto de caja chica nunca admite el PIN propio.
        $this->assertFalse(config('bitacora.pin')['caja_chica.gasto']['propio']);
        // D7: Álvaro teclea PIN en apertura, anulación y eliminar producto; solo en descuentos queda exento.
        foreach (['caja.abrir', 'venta.anular', 'producto.eliminar', 'servicio.eliminar'] as $clave) {
            $this->assertFalse(config('bitacora.pin')[$clave]['exento_alvaro'], $clave);
        }
        $this->assertTrue(config('bitacora.pin')['descuento.manual']['exento_alvaro']);
    }
}
