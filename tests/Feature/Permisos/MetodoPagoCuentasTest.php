<?php

namespace Tests\Feature\Permisos;

use App\Models\Banco;
use App\Models\BitacoraAccion;
use App\Models\CuentaBancaria;
use App\Models\MetodoPagoCuenta;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * Fase 2a: POST /bancos/metodos-pago (solo Álvaro) asigna la cuenta bancaria que recibe cada método de pago no efectivo
 * por moneda. La cuenta debe ser de esa moneda y estar activa; vacío quita la asignación. Cada cambio deja una fila
 * `banco.metodo_pago` con antes y después. Admin y contador ven Bancos pero no la sección ni la ruta.
 */
class MetodoPagoCuentasTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    private function cuenta(string $moneda, string $codigo, bool $activa = true): CuentaBancaria
    {
        return CuentaBancaria::create([
            'banco_id' => Banco::firstOrCreate(['codigo' => 'BAC'], ['nombre' => 'BAC', 'activo' => true])->id,
            'numero_cuenta' => 'BAC-MP-'.$moneda.bin2hex(random_bytes(2)), 'tipo_cuenta' => 'Corriente',
            'moneda_id' => DB::table('monedas')->where('codigo', $moneda)->value('id'),
            'cuenta_contable_id' => DB::table('cuentas_contables')->where('codigo', $codigo)->value('id'), 'saldo_actual' => 0, 'activa' => $activa,
        ]);
    }

    private function asignacion(string $metodo, string $moneda, ?int $cuentaId): array
    {
        return ['asignaciones' => [['metodo' => $metodo, 'moneda' => $moneda, 'cuenta_bancaria_id' => $cuentaId]]];
    }

    public function test_alvaro_asigna_la_cuenta_y_queda_en_la_bitacora(): void
    {
        $nio = $this->cuenta('NIO', '1.1.2.2');

        $this->post('/bancos/metodos-pago', $this->asignacion('bac', 'NIO', $nio->id))->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame($nio->id, (int) MetodoPagoCuenta::where('metodo', 'bac')->where('moneda', 'NIO')->value('cuenta_bancaria_id'));
        $fila = BitacoraAccion::where('accion', 'banco.metodo_pago')->sole();
        $this->assertSame([], $fila->antes);
        $this->assertSame(['bac/NIO' => $nio->id], $fila->despues);
        $this->assertSame($this->alvaro->id, (int) $fila->usuario_id);
    }

    public function test_una_cuenta_de_otra_moneda_o_inactiva_se_rechaza_sin_cambios(): void
    {
        $usd = $this->cuenta('USD', '1.1.2.3');
        $inactiva = $this->cuenta('NIO', '1.1.2.2', false);

        $this->post('/bancos/metodos-pago', $this->asignacion('bac', 'NIO', $usd->id))->assertSessionHasErrors('error');
        $this->post('/bancos/metodos-pago', $this->asignacion('bac', 'NIO', $inactiva->id))->assertSessionHasErrors('error');

        $this->assertSame(0, MetodoPagoCuenta::count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'banco.metodo_pago')->count());
    }

    public function test_vacio_quita_la_asignacion_y_el_cobro_se_rechaza_despues(): void
    {
        $nio = $this->cuenta('NIO', '1.1.2.2');
        $this->post('/bancos/metodos-pago', $this->asignacion('bac', 'NIO', $nio->id));

        $this->post('/bancos/metodos-pago', $this->asignacion('bac', 'NIO', null))->assertSessionHas('success');

        $this->assertSame(0, MetodoPagoCuenta::count());
        $this->assertSame(['bac/NIO' => $nio->id], BitacoraAccion::where('accion', 'banco.metodo_pago')->orderByDesc('id')->first()->antes);
    }

    public function test_solo_alvaro_ve_la_seccion_y_usa_la_ruta(): void
    {
        $nio = $this->cuenta('NIO', '1.1.2.2');
        $this->get('/bancos')->assertOk()->assertSee('data-metodos-pago', false);

        foreach (['admin' => 'Administrador', 'contador' => 'Contador'] as $rol => $nombreRol) {
            $this->actingAs($this->crearUsuario($rol.'-mp@t.com', $rol, $nombreRol));
            $this->get('/bancos')->assertOk()->assertDontSee('data-metodos-pago', false);
            $this->post('/bancos/metodos-pago', $this->asignacion('bac', 'NIO', $nio->id))->assertForbidden();
        }
        $this->assertSame(0, MetodoPagoCuenta::count());
    }
}
