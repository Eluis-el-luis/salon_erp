<?php

namespace Tests\Feature;

use App\Models\CuentaContable;
use App\Support\Cuentas;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * Plan A, paso 3 (a): cada clave de config/cuentas.php debe apuntar a una
 * cuenta que existe en el catálogo (base + complementarias) y que acepta
 * movimientos. Si se renombra o retira un código sin actualizar el config,
 * esta prueba falla antes que un asiento en producción.
 */
class CuentasConfigCoherenciaTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
    }

    public function test_el_config_no_esta_vacio_y_todo_valor_es_un_codigo(): void
    {
        $mapa = config('cuentas');

        $this->assertIsArray($mapa);
        $this->assertNotEmpty($mapa);
        foreach ($mapa as $clave => $codigo) {
            $this->assertIsString($codigo, "La clave [{$clave}] no es texto.");
            $this->assertMatchesRegularExpression('/^\d+(\.\d+)*$/', $codigo, "La clave [{$clave}] no es un código contable.");
        }
    }

    public function test_cada_clave_del_config_existe_en_el_catalogo(): void
    {
        $faltantes = [];
        foreach (config('cuentas') as $clave => $codigo) {
            if (! CuentaContable::where('codigo', $codigo)->exists()) {
                $faltantes[] = "{$clave} => {$codigo}";
            }
        }

        $this->assertSame([], $faltantes, 'Claves de config/cuentas.php sin cuenta en el catálogo: '.implode(', ', $faltantes));
    }

    public function test_cada_clave_resuelve_con_cuentas_id(): void
    {
        foreach (array_keys(config('cuentas')) as $clave) {
            $this->assertIsInt(Cuentas::id($clave), "Cuentas::id('{$clave}') no resolvió.");
        }
    }

    public function test_los_codigos_del_config_no_se_repiten(): void
    {
        $codigos = array_values(config('cuentas'));
        $repetidos = array_keys(array_filter(array_count_values($codigos), fn ($n) => $n > 1));

        $this->assertSame([], $repetidos, 'Códigos asignados a más de una clave: '.implode(', ', $repetidos));
    }
}
