<?php

namespace Tests\Feature\Caja;

use App\Models\Moneda;
use App\Models\SaldoMoneda;
use App\Services\DivisaService;
use Database\Seeders\ContabilidadBaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * CAJ-08: una ubicación (caja o banco) tiene una sola fila de saldo por moneda. Sin índice único, dos primeros cobros en
 * USD simultáneos creaban dos filas y partían el saldo (lockForUpdate() no bloquea una fila inexistente).
 */
class SaldoMonedaUnicoTest extends TestCase
{
    use DatabaseTransactions;

    private const UBICACION = 'App\Models\SesionCaja';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
    }

    public function test_la_base_rechaza_una_segunda_fila_para_la_misma_ubicacion_y_moneda(): void
    {
        $usd = Moneda::idPorCodigo('USD');
        $fila = ['moneda_id' => $usd, 'ubicacion_tipo' => self::UBICACION, 'ubicacion_id' => 987654, 'saldo_actual' => 10, 'costo_promedio_ponderado' => 36.5];
        SaldoMoneda::create($fila);

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('saldos_moneda_ubicacion_unica');

        DB::transaction(fn () => SaldoMoneda::create($fila));
    }

    public function test_dos_ingresos_a_una_ubicacion_nueva_quedan_en_una_sola_fila_con_costo_ponderado(): void
    {
        $servicio = new DivisaService;

        DB::transaction(function () use ($servicio) {
            $servicio->ingresarDivisas('USD', self::UBICACION, 987655, 100, 36.50);
            $servicio->ingresarDivisas('USD', self::UBICACION, 987655, 50, 37.00);
        });

        $fila = SaldoMoneda::where('ubicacion_tipo', self::UBICACION)->where('ubicacion_id', 987655)->sole();
        $this->assertEquals(150, (float) $fila->saldo_actual);
        $this->assertEquals(36.666667, (float) $fila->costo_promedio_ponderado);
    }
}
