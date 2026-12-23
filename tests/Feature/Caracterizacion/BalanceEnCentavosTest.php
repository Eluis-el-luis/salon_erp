<?php

namespace Tests\Feature\Caracterizacion;

use App\Models\AsientoContable;
use App\Models\CuentaContable;
use App\Models\PeriodoContable;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * FASE B, paso 5: el Balance General suma en centavos enteros, no en flotante (umbral `> 0.005`). Con importes en el
 * límite de DECIMAL(15,2) la suma en flotante pierde un centavo: diez líneas de 4,503,599,627,370.49 más una de 0.01
 * suman exactamente 45,035,996,273,704.91; en flotante, 45,035,996,273,704.92.
 */
class BalanceEnCentavosTest extends TestCase
{
    use DatabaseTransactions;

    public function test_el_balance_no_pierde_centavos_en_importes_grandes(): void
    {
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $alvaro = Usuario::create(['name' => 'Propietario B5', 'email' => uniqid('fase-b5').'@b.test', 'password' => 'clave-segura-1',
            'role' => 'alvaro', 'role_id' => Rol::firstOrCreate(['name' => 'Propietario fase B'])->id, 'is_active' => true]);
        $this->actingAs($alvaro);

        $base = (int) DB::table('monedas')->where('es_base', true)->value('id');
        $junio = PeriodoContable::create(['nombre' => 'Junio 2026 (fase B5)', 'fecha_inicio' => '2026-06-01', 'fecha_fin' => '2026-06-30', 'estado' => 'abierto']);
        $equipo = CuentaContable::where('codigo', '1.2.2')->value('id');
        $capital = CuentaContable::where('codigo', '3.1')->value('id');
        foreach (array_merge(array_fill(0, 10, '4503599627370.49'), ['0.01']) as $i => $monto) {
            $a = AsientoContable::create(['numero_asiento' => 'B5-'.$i, 'fecha' => '2026-06-15', 'concepto' => 'Aporte en equipo',
                'modulo_origen' => 'manual', 'periodo_id' => $junio->id, 'usuario_id' => $alvaro->id]);
            foreach ([[$equipo, $monto, '0.00'], [$capital, '0.00', $monto]] as [$cuenta, $debe, $haber]) {
                DB::table('detalle_asientos')->insert(['asiento_id' => $a->id, 'cuenta_id' => $cuenta, 'moneda_id' => $base,
                    'debe' => $debe, 'haber' => $haber, 'descripcion' => 'B5', 'created_at' => now(), 'updated_at' => now()]);
            }
        }

        $r = $this->get('/contabilidad/balance?fecha_corte=2026-06-30')->assertOk();

        $saldo = fn ($grupo) => $r->viewData($grupo)->mapWithKeys(fn ($c) => [$c->codigo => number_format((float) $c->saldo_calculado, 2, '.', '')])->all();
        $this->assertSame(['1.2.2' => '45035996273704.91'], $saldo('cuentasActivoConSaldo'));
        $this->assertSame(['3.1' => '45035996273704.91'], $saldo('cuentasPatrimonioConSaldo'));
        $this->assertSame('45035996273704.91', number_format((float) $r->viewData('totalActivo'), 2, '.', ''));
        $this->assertSame('45035996273704.91', number_format((float) $r->viewData('totalPatrimonio'), 2, '.', ''));
    }
}
