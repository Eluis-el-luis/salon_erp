<?php

namespace Tests\Feature\Permisos;

use App\Models\Adelanto;
use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
use App\Models\Cliente;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\ComprobacionBitacoraOperacion;
use Tests\Support\EscenarioOperaciones;
use Tests\TestCase;

/**
 * POST /adelantos: cada movimiento de CxC (adelanto a un empleado, crédito a un cliente o abono) deja UNA fila
 * (`adelanto.crear`) en la transacción del controlador, con el importe en NIO, el tipo, el deudor y el enlace al movimiento y
 * a su asiento. Un movimiento rechazado no deja fila; si la bitácora falla, ni el movimiento ni su asiento quedan.
 * Revertirlo sigue siendo `adelanto.revertir` (cubierto en AdelantoRevertirBitacoraTest).
 */
class AdelantoCrearBitacoraTest extends TestCase
{
    use ComprobacionBitacoraOperacion, DatabaseTransactions, EscenarioOperaciones;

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

    /** ContabilidadService numera con 'CXC-'.time(): dos movimientos en el mismo segundo chocan (defecto aparte). Se renumeran. */
    private function renumerar(): void
    {
        foreach (AsientoContable::where('modulo_origen', 'adelantos')->where('numero_asiento', 'like', 'CXC-%')->where('numero_asiento', 'not like', 'CXC-T%')->get() as $a) {
            DB::table('asientos_contables')->where('id', $a->id)->update(['numero_asiento' => 'CXC-T'.uniqid()]);
        }
    }

    private function registrar(array $extra = [])
    {
        $r = $this->postJson('/adelantos', $extra + [
            'client_id' => Cliente::create(['name' => 'Cliente '.uniqid()])->id, 'type' => 'debe', 'date' => '2026-11-20',
            'amount' => 200, 'description' => 'Crédito de prueba',
        ]);
        $this->renumerar();

        return $r;
    }

    public function test_un_credito_a_un_cliente_deja_una_fila_con_importe_deudor_y_asiento(): void
    {
        $this->registrar()->assertOk();

        $adelanto = Adelanto::sole();
        $fila = $this->filasDe('adelanto.crear')->sole();
        $this->assertFilaDeOperacion($fila, 'adelanto', (int) $adelanto->id, '200.00', 'NIO', null, $this->alvaro->id, [
            'tipo' => 'debe', 'cliente_id' => (int) $adelanto->client_id, 'usuario_id' => null,
            'descripcion' => 'Crédito de prueba', 'metodo_pago' => 'efectivo',
        ]);
        $this->assertSame(
            (int) AsientoContable::where('modulo_origen', 'adelantos')->where('referencia_id', $adelanto->id)->value('id'),
            $fila->despues['asiento_contable_id'],
            'La fila enlaza al asiento del movimiento.',
        );
        $this->assertNotNull($fila->despues['asiento_contable_id']);
        $this->assertSame('contable', $fila->ambito);
        $this->assertNull($fila->motivo, 'El motivo solo se exige al anular, revertir o ajustar.');
    }

    public function test_un_adelanto_a_un_empleado_guarda_el_usuario_y_un_abono_el_tipo_haber(): void
    {
        $empleado = $this->crearUsuario('empleado-adel@t.com', 'estilista', 'Estilista');

        $this->registrar(['client_id' => null, 'user_id' => $empleado->id, 'amount' => 500])->assertOk();
        $this->registrar(['type' => 'haber', 'amount' => 150])->assertOk();

        $filas = $this->filasDe('adelanto.crear');
        $this->assertCount(2, $filas, 'Una fila por movimiento.');
        $this->assertSame((int) $empleado->id, $filas[0]->despues['usuario_id']);
        $this->assertNull($filas[0]->despues['cliente_id']);
        $this->assertSame('500.00', $filas[0]->despues['monto']);
        $this->assertSame('haber', $filas[1]->despues['tipo']);
        $this->assertSame('150.00', $filas[1]->despues['monto']);
    }

    public function test_un_movimiento_invalido_no_deja_fila(): void
    {
        $this->registrar(['amount' => 0])->assertStatus(422);
        $this->registrar(['client_id' => null])->assertStatus(422); // sin empleado ni cliente
        $this->registrar(['type' => 'otro'])->assertStatus(422);

        $this->assertSame(0, BitacoraAccion::where('accion', 'adelanto.crear')->count());
        $this->assertSame(0, Adelanto::count());
    }

    public function test_si_la_bitacora_falla_ni_el_movimiento_ni_su_asiento_quedan(): void
    {
        $this->fallarLaBitacora();

        $this->registrar()->assertStatus(500);

        $this->assertSame(0, Adelanto::count());
        $this->assertSame(0, AsientoContable::where('modulo_origen', 'adelantos')->count());
    }
}
