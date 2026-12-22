<?php

namespace Tests\Feature\Caja;

use App\Models\MovimientoCaja;
use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\Usuario;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Migración 2026_12_22_000004: columnas que ligan el efectivo a la sesión de caja y libro `movimientos_caja` inmutable.
 */
class LigaduraEsquemaTest extends TestCase
{
    use DatabaseTransactions;

    private function sesion(): SesionCaja
    {
        $u = Usuario::create([
            'name' => 'LE', 'email' => uniqid('le').'@le.test', 'password' => 'clave-segura-1',
            'role' => 'recepcion', 'role_id' => Rol::firstOrCreate(['name' => 'LE recepcion'])->id, 'is_active' => true,
        ]);

        return SesionCaja::create(['user_id' => $u->id, 'monto_apertura' => 0, 'estado' => 'abierta', 'fecha_apertura' => now()]);
    }

    private function movimiento(SesionCaja $s, array $extra = []): MovimientoCaja
    {
        return MovimientoCaja::create($extra + [
            'sesion_caja_id' => $s->id, 'moneda' => 'NIO', 'sentido' => 'salida', 'monto' => 50, 'tipo' => 'gasto',
            'user_id' => $s->user_id, 'fecha' => now(),
        ]);
    }

    public function test_las_columnas_de_ligadura_existen(): void
    {
        $this->assertTrue(Schema::hasColumn('pagos', 'sesion_caja_id'));
        $this->assertTrue(Schema::hasColumn('sales', 'sesion_caja_id'));
        foreach (['calculo_version', 'monto_apertura_usd', 'hereda_de_sesion_id', 'monto_fisico_usd', 'diferencia_usd',
            'monto_retenido', 'monto_retenido_usd', 'conteo_inicial', 'reconteo_autorizado_por', 'costo_promedio_usd_cierre'] as $c) {
            $this->assertTrue(Schema::hasColumn('cash_sessions', $c), $c);
        }
        $this->assertTrue(Schema::hasColumn('retiros_propietario', 'tasa_oficial'));
        $this->assertTrue(Schema::hasColumn('retiros_propietario', 'monto_nio'));
    }

    public function test_una_sesion_nueva_nace_con_el_calculo_actual(): void
    {
        $s = $this->sesion();

        $this->assertSame(SesionCaja::CALCULO_ACTUAL, (int) $s->fresh()->calculo_version);
        $this->assertFalse($s->fresh()->esCalculoAnterior());
    }

    public function test_un_movimiento_de_caja_no_se_edita_ni_se_borra(): void
    {
        $m = $this->movimiento($this->sesion());

        try {
            $m->update(['monto' => 10]);
            $this->fail('Se editó un movimiento de caja.');
        } catch (\LogicException) {
        }
        try {
            $m->delete();
            $this->fail('Se borró un movimiento de caja.');
        } catch (\LogicException) {
        }
        $this->assertEquals(50, (float) $m->fresh()->monto);
    }

    public function test_la_base_rechaza_montos_no_positivos_y_monedas_ajenas(): void
    {
        $s = $this->sesion();
        foreach ([['monto' => 0], ['monto' => -5], ['moneda' => 'EUR'], ['sentido' => 'otro']] as $malo) {
            try {
                DB::transaction(fn () => $this->movimiento($s, $malo));
                $this->fail('Se aceptó '.json_encode($malo));
            } catch (QueryException $e) {
                $this->assertStringContainsString('movimientos_caja_valores', $e->getMessage());
            }
        }
    }

    public function test_un_movimiento_se_revierte_una_sola_vez(): void
    {
        $s = $this->sesion();
        $original = $this->movimiento($s);
        $this->movimiento($s, ['sentido' => 'entrada', 'revierte_id' => $original->id, 'tipo' => 'reversion']);

        $this->expectException(QueryException::class);
        DB::transaction(fn () => $this->movimiento($s, ['sentido' => 'entrada', 'revierte_id' => $original->id, 'tipo' => 'reversion']));
    }

    public function test_un_cierre_se_hereda_una_sola_vez(): void
    {
        $cerrada = $this->sesion();
        $cerrada->update(['estado' => 'cerrada', 'fecha_cierre' => now()]);
        $a = $this->sesion();
        $a->update(['hereda_de_sesion_id' => $cerrada->id]);
        $b = $this->sesion();

        $this->expectException(QueryException::class);
        DB::transaction(fn () => $b->update(['hereda_de_sesion_id' => $cerrada->id]));
    }
}
