<?php

namespace Tests\Feature\Caja;

use App\Models\Rol;
use App\Models\Usuario;
use Carbon\Carbon;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\BankReconciliationFixtures;
use Tests\TestCase;

/**
 * Fase 3, commit 17: un extracto bancario sobregirado (saldo negativo) se puede conciliar. Antes `saldo_extracto` tenía
 * `min:0` y la cuenta que el banco reporta en negativo no se podía cerrar aunque cuadrara al centavo. Sigue exigiéndose
 * diferencia C$ 0.00 (un extracto negativo que no cuadra se rechaza igual).
 */
class ConciliacionExtractoNegativoTest extends TestCase
{
    use BankReconciliationFixtures, DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->actingAs(Usuario::create([
            'name' => 'Conciliador F3', 'email' => uniqid('concf3').'@conc.test', 'password' => 'clave-segura-1',
            'role' => 'contador', 'role_id' => Rol::firstOrCreate(['name' => 'Conciliador contador'])->id, 'is_active' => true,
        ]));
        $this->bankDate('2032-08-25');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_un_extracto_sobregirado_que_cuadra_se_concilia(): void
    {
        $banco = $this->reconciliationBank();
        $abono = $this->documentedEntry($banco, 100, 'abono', '2032-08-09');
        $cargo = $this->documentedEntry($banco, 250, 'cargo', '2032-08-10');

        $this->post('/bancos/'.$banco->id.'/conciliacion', $this->reconciliationPayload('2032-08-10', -150, [$abono->id, $cargo->id]))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $conciliacion = DB::table('conciliaciones_bancarias')->where('cuenta_bancaria_id', $banco->id)->sole();
        $this->assertEquals(-150, $conciliacion->saldo_extracto);
        $this->assertEquals(0, $conciliacion->diferencia);
        $this->assertSame(2, DB::table('movimientos_bancarios')->where('conciliacion_id', $conciliacion->id)->where('conciliado', true)->count());
    }

    public function test_un_extracto_negativo_que_no_cuadra_se_rechaza(): void
    {
        $banco = $this->reconciliationBank();
        $abono = $this->documentedEntry($banco, 100, 'abono', '2032-08-09');
        $cargo = $this->documentedEntry($banco, 250, 'cargo', '2032-08-10');

        $this->post('/bancos/'.$banco->id.'/conciliacion', $this->reconciliationPayload('2032-08-10', -149.99, [$abono->id, $cargo->id]))
            ->assertSessionHasErrors();

        $this->assertSame(0, DB::table('conciliaciones_bancarias')->where('cuenta_bancaria_id', $banco->id)->count());
    }
}
