<?php

namespace Tests\Feature\Caja;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Fase 3: las migraciones 2026_12_22_000002 (una caja abierta por usuario) y 2026_12_22_000003 (saldos_moneda único por
 * ubicación) se DETIENEN y listan los duplicados en lugar de cerrar, fusionar o borrar nada.
 *
 * Cómo se prueba sin tocar el esquema real: ambas ya están aplicadas en salon_erp_test (sus índices impiden insertar
 * duplicados) y el usuario de pruebas no puede crear tablas TEMPORARY. Se usa una segunda conexión MySQL a la misma base
 * de pruebas con prefijo `zz_f3mig_`: la migración corre ahí, con su misma consulta, sobre tablas propias de la prueba
 * (`zz_f3mig_cash_sessions`, `zz_f3mig_saldos_moneda`) que se crean y se borran en la prueba. Si la migración no abortara,
 * su DDL caería sobre esas tablas, nunca sobre las reales; aun así la prueba falla. Las tablas reales conservan su índice.
 */
class MigracionesUnicidadAbortanTest extends TestCase
{
    private const CONEXION = 'mysql_migracion_f3';

    private const PREFIJO = 'zz_f3mig_';

    protected function setUp(): void
    {
        parent::setUp();
        $base = config('database.connections.'.config('database.default'));
        $this->assertSame('salon_erp_test', $base['database'], 'Solo contra la base de pruebas.');
        config(['database.connections.'.self::CONEXION => array_merge($base, ['prefix' => self::PREFIJO])]);
    }

    /** Ejecuta up() con la conexión prefijada como la predeterminada; devuelve el mensaje del aborto. */
    private function abortoCon(string $tabla, \Closure $columnas, array $filas, string $archivo, string $indiceReal): string
    {
        $original = config('database.default');
        $esquema = Schema::connection(self::CONEXION);
        $esquema->dropIfExists($tabla);
        $esquema->create($tabla, $columnas);
        try {
            DB::connection(self::CONEXION)->table($tabla)->insert($filas);
            config(['database.default' => self::CONEXION]);
            try {
                (require base_path('database/migrations/'.$archivo))->up();
            } catch (\RuntimeException $e) {
                return $e->getMessage();
            } finally {
                config(['database.default' => $original]);
            }
            $this->fail('La migración '.$archivo.' no se detuvo con duplicados.');
        } finally {
            config(['database.default' => $original]);
            $esquema->dropIfExists($tabla);
            DB::purge(self::CONEXION);
            $this->assertContains($indiceReal, collect(Schema::getIndexes($tabla))->pluck('name')->all(), 'La tabla real conserva su índice.');
            $this->assertFalse(Schema::hasTable(self::PREFIJO.$tabla), 'La tabla de la prueba se borró.');
        }
    }

    public function test_000002_se_detiene_si_un_usuario_tiene_dos_cajas_abiertas(): void
    {
        $mensaje = $this->abortoCon('cash_sessions', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('user_id');
            $t->string('estado', 20);
        }, [
            ['id' => 11, 'user_id' => 7, 'estado' => 'abierta'],
            ['id' => 12, 'user_id' => 7, 'estado' => 'abierta'],
            ['id' => 13, 'user_id' => 7, 'estado' => 'cerrada'],     // una cerrada no cuenta
            ['id' => 14, 'user_id' => 8, 'estado' => 'abierta'],     // otro usuario con una sola: no se lista
            ['id' => 15, 'user_id' => 9, 'estado' => 'abierta'],
            ['id' => 16, 'user_id' => 9, 'estado' => 'abierta'],
        ], '2026_12_22_000002_una_sesion_abierta_por_usuario.php', 'cash_sessions_una_abierta_por_usuario');

        $this->assertSame('Hay usuarios con más de una caja abierta (usuario 7: sesiones 11,12; usuario 9: sesiones 15,16). Ciérrelas antes de migrar.', $mensaje);
    }

    public function test_000003_se_detiene_con_saldos_duplicados_tambien_entre_el_alias_heredado(): void
    {
        $mensaje = $this->abortoCon('saldos_moneda', function (Blueprint $t) {
            $t->unsignedBigInteger('id')->primary();
            $t->unsignedBigInteger('moneda_id');
            $t->string('ubicacion_tipo');
            $t->unsignedBigInteger('ubicacion_id');
        }, [
            ['id' => 21, 'moneda_id' => 2, 'ubicacion_tipo' => 'App\\Models\\SesionCaja', 'ubicacion_id' => 5],
            ['id' => 22, 'moneda_id' => 2, 'ubicacion_tipo' => 'App\\Models\\CashSession', 'ubicacion_id' => 5],   // alias heredado: misma caja
            ['id' => 23, 'moneda_id' => 2, 'ubicacion_tipo' => 'App\\Models\\SesionCaja', 'ubicacion_id' => 6],   // única
            ['id' => 24, 'moneda_id' => 2, 'ubicacion_tipo' => 'App\\Models\\CajaFuerte', 'ubicacion_id' => 1],
            ['id' => 25, 'moneda_id' => 2, 'ubicacion_tipo' => 'App\\Models\\CajaFuerte', 'ubicacion_id' => 1],
        ], '2026_12_22_000003_saldos_moneda_unico_por_ubicacion.php', 'saldos_moneda_ubicacion_unica');

        $this->assertStringStartsWith('saldos_moneda tiene ubicaciones duplicadas (', $mensaje);
        $this->assertStringContainsString('moneda 2, App\\Models\\SesionCaja #5: filas 21,22', $mensaje);
        $this->assertStringContainsString('moneda 2, App\\Models\\CajaFuerte #1: filas 24,25', $mensaje);
        $this->assertStringNotContainsString('#6', $mensaje);
        $this->assertStringEndsWith('). Concílielas antes de migrar.', $mensaje);
    }
}
