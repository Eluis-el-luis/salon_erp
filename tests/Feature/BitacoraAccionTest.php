<?php

namespace Tests\Feature;

use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\BitacoraService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Fase D, D1: bitácora central inmutable. Requiere la migración 2026_12_21_000001 aplicada en
 * salon_erp_test (se aplica con --path; ver docs/PLAN-ACTIVO.md).
 */
class BitacoraAccionTest extends TestCase
{
    use DatabaseTransactions;

    private function usuario(string $role = 'recepcion'): Usuario
    {
        return Usuario::create([
            'name' => 'D1 '.$role,
            'email' => uniqid('d1'.$role).'@d1.test',
            'password' => 'clave-segura-1',
            'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D1 '.$role])->id,
            'is_active' => true,
        ]);
    }

    private function servicio(): BitacoraService
    {
        return app(BitacoraService::class);
    }

    public function test_registra_quien_cuando_pantalla_antes_despues_y_motivo(): void
    {
        $solicita = $this->usuario('recepcion');
        $autoriza = $this->usuario('alvaro');
        $this->actingAs($solicita);

        $fila = $this->servicio()->registrar('venta.anular', [
            'autorizado_por' => $autoriza->id, 'modo' => 'pin_autorizador',
            'documento_tipo' => 'venta', 'documento_id' => 77,
            'motivo' => 'Cliente se arrepintió',
            'antes' => ['status' => 'pagada', 'total' => 100],
            'despues' => ['status' => 'anulada', 'total' => 100],
        ])->fresh();

        $this->assertSame('venta.anular', $fila->accion);
        $this->assertSame('contable', $fila->ambito);
        $this->assertSame('ejecutada', $fila->resultado);
        $this->assertSame($solicita->id, $fila->usuario_id);
        $this->assertSame($autoriza->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('venta', $fila->documento_tipo);
        $this->assertSame(77, $fila->documento_id);
        $this->assertSame('Cliente se arrepintió', $fila->motivo);
        // MySQL normaliza el orden de las claves del JSON: se compara sin importar el orden.
        $this->assertEquals(['status' => 'pagada', 'total' => 100], $fila->antes);
        $this->assertEquals(['status' => 'anulada', 'total' => 100], $fila->despues);
        $this->assertNotNull($fila->created_at);
        $this->assertNotEmpty($fila->pantalla);
        $this->assertNotEmpty($fila->metodo);
    }

    public function test_la_bitacora_es_inmutable_no_se_actualiza_ni_se_borra(): void
    {
        $this->actingAs($this->usuario());
        $fila = $this->servicio()->registrar('cita.estado', ['antes' => ['status' => 'pendiente'], 'despues' => ['status' => 'cancelada']]);

        try {
            $fila->update(['motivo' => 'reescrito']);
            $this->fail('La bitácora no debe poder actualizarse.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('inmutable', $e->getMessage());
        }
        try {
            $fila->delete();
            $this->fail('La bitácora no debe poder borrarse.');
        } catch (\LogicException $e) {
            $this->assertStringContainsString('inmutable', $e->getMessage());
        }

        $this->assertNull($fila->fresh()->motivo);
        $this->assertNotNull(BitacoraAccion::find($fila->id));
    }

    public function test_si_la_accion_hace_rollback_la_bitacora_tambien(): void
    {
        $this->actingAs($this->usuario());
        $antes = BitacoraAccion::count();

        DB::beginTransaction();
        $this->servicio()->registrar('cita.estado');
        $this->assertSame($antes + 1, BitacoraAccion::count());
        DB::rollBack();

        $this->assertSame($antes, BitacoraAccion::count());
    }

    public function test_el_pin_y_las_claves_secretas_nunca_se_guardan(): void
    {
        $this->actingAs($this->usuario());

        $fila = $this->servicio()->registrar('caja_chica.gasto', [
            'antes' => ['pin_supervisor' => '4826', 'saldo' => 100],
            'despues' => ['detalle' => ['pin_seguridad' => '1234', 'password' => 'x', 'saldo' => 90]],
        ])->fresh();

        $this->assertSame('[oculto]', $fila->antes['pin_supervisor']);
        $this->assertSame(100, $fila->antes['saldo']);
        $this->assertSame('[oculto]', $fila->despues['detalle']['pin_seguridad']);
        $this->assertSame('[oculto]', $fila->despues['detalle']['password']);
        $crudo = (string) DB::table('bitacora_acciones')->where('id', $fila->id)->value('antes').DB::table('bitacora_acciones')->where('id', $fila->id)->value('despues');
        $this->assertStringNotContainsString('4826', $crudo);
        $this->assertStringNotContainsString('1234', $crudo);
    }

    public function test_motivo_obligatorio_se_exige_y_no_se_guarda_nada(): void
    {
        $this->actingAs($this->usuario());
        $antes = BitacoraAccion::count();

        foreach ([null, '', '   ', 'abc'] as $motivo) {
            try {
                $this->servicio()->registrar('producto.eliminar', ['motivo' => $motivo]);
                $this->fail('Debe exigir el motivo.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('motivo', $e->errors());
            }
        }

        $this->assertSame($antes, BitacoraAccion::count());
        $this->assertSame('Producto dañado', $this->servicio()->registrar('producto.eliminar', ['motivo' => '  Producto dañado '])->motivo);
    }

    public function test_acciones_condicionales_y_opcionales_no_exigen_motivo_aqui(): void
    {
        $this->actingAs($this->usuario());

        $this->assertNull($this->servicio()->registrar('caja.cerrar')->motivo);
        $this->assertNull($this->servicio()->registrar('caja.abrir')->motivo);
    }

    public function test_pin_fallido_se_registra_sin_motivo_aunque_la_accion_lo_exija(): void
    {
        $usuario = $this->usuario();
        $this->actingAs($usuario);

        $fila = $this->servicio()->registrar('venta.anular', ['resultado' => 'pin_fallido', 'documento_tipo' => 'venta', 'documento_id' => 5]);

        $this->assertSame('pin_fallido', $fila->resultado);
        $this->assertNull($fila->motivo);
    }

    public function test_accion_resultado_y_modo_desconocidos_se_rechazan(): void
    {
        $this->actingAs($this->usuario());

        foreach ([
            ['no.existe', []],
            ['cita.estado', ['resultado' => 'quizas']],
            ['cita.estado', ['modo' => 'adivinado']],
        ] as [$accion, $datos]) {
            try {
                $this->servicio()->registrar($accion, $datos);
                $this->fail('Debe rechazar la entrada.');
            } catch (\InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_el_catalogo_de_acciones_es_coherente(): void
    {
        $acciones = config('bitacora.acciones');
        $this->assertNotEmpty($acciones);
        foreach ($acciones as $clave => $def) {
            $this->assertMatchesRegularExpression('/^[a-z_]+\.[a-z_]+$/', $clave);
            $this->assertNotEmpty($def['etiqueta'], $clave);
            $this->assertContains($def['ambito'], ['contable', 'operativo'], $clave);
            $this->assertContains($def['motivo'], ['si', 'condicional', 'opcional'], $clave);
        }
    }
}
