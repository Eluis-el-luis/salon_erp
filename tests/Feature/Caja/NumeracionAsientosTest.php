<?php

namespace Tests\Feature\Caja;

use App\Models\Adelanto;
use App\Models\AsientoContable;
use App\Models\CajaChica;
use App\Models\Cliente;
use App\Models\CuentaContable;
use App\Models\Empleado;
use App\Models\MovimientoCajaChica;
use App\Models\Propina;
use App\Models\TipoGasto;
use App\Models\Usuario;
use App\Services\ContabilidadService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * CAJ-05 y CXC-time(): los asientos de adelantos (CXC), caja chica (CCH), gastos (GST) y propinas (PRO) se numeraban con
 * time(); dos movimientos en el mismo segundo chocaban con UNIQUE(numero_asiento) y daban 500 con rollback. Ahora el
 * número sale del id del documento (CXC, CCH) o del propio asiento (GST, PRO). Además, el gasto de caja chica bloquea el
 * fondo antes de leer su saldo, para que dos gastos simultáneos no pasen con el mismo saldo.
 */
class NumeracionAsientosTest extends TestCase
{
    use DatabaseTransactions, EscenarioOperaciones;

    private const PIN_ALVARO = '4826';

    protected function setUp(): void
    {
        parent::setUp();
        $this->prepararEscenario();
        $this->alvaro->update(['pin_seguridad' => Hash::make(self::PIN_ALVARO)]);
    }

    protected function tearDown(): void
    {
        $this->terminarEscenario();
        parent::tearDown();
    }

    public function test_tres_adelantos_seguidos_no_chocan_y_se_numeran_por_su_documento(): void
    {
        $cliente = Cliente::create(['name' => 'Cliente numeración']);
        foreach ([100, 200, 300] as $monto) {
            $this->postJson('/adelantos', [
                'client_id' => $cliente->id, 'type' => 'debe', 'date' => '2026-11-20', 'amount' => $monto, 'description' => 'Crédito '.$monto,
            ])->assertOk();
        }

        foreach (Adelanto::orderBy('id')->get() as $adelanto) {
            $this->assertSame(
                ContabilidadService::numeroPorId('CXC', (int) $adelanto->id),
                AsientoContable::where('modulo_origen', 'adelantos')->where('referencia_id', $adelanto->id)->value('numero_asiento'),
            );
        }
    }

    public function test_un_adelanto_y_su_reversion_inmediata_no_chocan(): void
    {
        $cliente = Cliente::create(['name' => 'Cliente reversión']);
        $this->postJson('/adelantos', [
            'client_id' => $cliente->id, 'type' => 'debe', 'date' => '2026-11-20', 'amount' => 150, 'description' => 'Crédito a revertir',
        ])->assertOk();
        $original = Adelanto::sole();

        $this->deleteJson('/adelantos/'.$original->id, ['motivo' => 'Registrado por error'])->assertOk();

        $reversion = Adelanto::where('reversa_de_id', $original->id)->sole();
        $this->assertSame(2, AsientoContable::where('modulo_origen', 'adelantos')->count());
        $this->assertDatabaseHas('asientos_contables', ['numero_asiento' => ContabilidadService::numeroPorId('CXC', (int) $reversion->id)]);
    }

    public function test_dos_gastos_contables_seguidos_no_chocan(): void
    {
        $cuenta = CuentaContable::where('codigo', 'like', '6.%')->where('permite_movimiento', true)->value('id');
        foreach ([1, 2] as $i) {
            $this->post('/contabilidad/gasto', ['descripcion' => 'Gasto '.$i, 'monto' => 10 * $i, 'cuenta_id' => $cuenta, 'metodo_pago' => 'efectivo'])
                ->assertSessionHasNoErrors();
        }

        $asientos = AsientoContable::where('modulo_origen', 'gastos')->orderBy('id')->get();
        $this->assertCount(2, $asientos);
        foreach ($asientos as $asiento) {
            $this->assertSame(ContabilidadService::numeroPorId('GST', (int) $asiento->id), $asiento->numero_asiento);
        }
    }

    public function test_dos_registros_de_propinas_seguidos_no_chocan(): void
    {
        $colaborador = $this->crearUsuario('estilista-num@t.com', 'estilista', 'Estilista', ['salario_fijo' => 10000]);
        $empleado = Empleado::crearParaUsuario($colaborador, ['salario_base' => 10000, 'fecha_ingreso' => '2026-01-01']);

        foreach ([120, 80] as $monto) {
            $this->post('/rrhh/propinas', ['employee_id' => $empleado->id, 'fecha' => '2026-11-05', 'monto' => $monto])
                ->assertSessionHasNoErrors();
        }

        $this->assertSame(2, Propina::where('employee_id', $empleado->id)->count());
        foreach (AsientoContable::where('modulo_origen', 'propinas')->get() as $asiento) {
            $this->assertSame(ContabilidadService::numeroPorId('PRO', (int) $asiento->id), $asiento->numero_asiento);
        }
    }

    public function test_dos_gastos_de_caja_chica_seguidos_no_chocan_y_bloquean_el_fondo(): void
    {
        $caja = CajaChica::create(['codigo' => 'CCH-NUM-'.uniqid(), 'responsable_id' => $this->alvaro->id, 'monto_fondo' => 2000, 'estado' => 'activa']);
        $tipo = TipoGasto::create([
            'codigo' => 'TG-NUM-'.uniqid(), 'nombre' => 'Prueba numeración',
            'cuenta_contable_id' => CuentaContable::where('codigo', 'like', '6.%')->where('permite_movimiento', true)->value('id'),
        ]);

        $consultas = [];
        DB::listen(function ($q) use (&$consultas) {
            $consultas[] = strtolower($q->sql);
        });

        foreach ([25, 40] as $monto) {
            $this->post('/caja-chica/gasto', [
                'caja_chica_id' => $caja->id, 'tipo_gasto_id' => $tipo->id, 'descripcion' => 'Gasto menor '.$monto,
                'monto' => $monto, 'pin_supervisor' => self::PIN_ALVARO,
            ])->assertSessionHasNoErrors();
        }

        foreach (MovimientoCajaChica::where('caja_chica_id', $caja->id)->get() as $movimiento) {
            $this->assertDatabaseHas('asientos_contables', ['numero_asiento' => ContabilidadService::numeroPorId('CCH', (int) $movimiento->id)]);
        }
        $this->assertNotEmpty(
            array_filter($consultas, fn ($sql) => str_contains($sql, 'from `cajas_chicas`') && str_contains($sql, 'for update')),
            'El fondo de caja chica se lee bloqueado (FOR UPDATE).',
        );
    }
}
