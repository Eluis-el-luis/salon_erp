<?php

namespace Tests\Isolated\H04F1a;

use App\Exceptions\ContabilidadException;
use App\Models\Venta;
use App\Services\{AgendaService, CapturaConsumoService, InventarioService};
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\H04ContainmentTestCase;

/** Sin bootstrap histórico ni PDO: prueba flujo real con persistencia simulada. */
final class H04LegacyContainmentTest extends H04ContainmentTestCase
{
    public static function unapplied(): array { return [['borrador'], ['pendiente_aprobacion']]; }

    #[DataProvider('unapplied')]
    public function test_document_without_effects_still_annuls_without_restitution(string $status): void
    {
        $this->db->rows['sales'][9]['status'] = $status;
        $before = $this->db->rows;
        $response = $this->controller->anular($this->request(), 9);
        self::assertSame(302, $response->getStatusCode());
        self::assertStringContainsString('sin movimientos de devolución', $this->session->get('success'));
        self::assertSame('anulada', $this->db->rows['sales'][9]['status']);
        self::assertSame(7, $this->db->rows['sales'][9]['anulada_por']);
        self::assertNull($this->db->rows['sales'][9]['payload_aprobacion']);
        self::assertCount(1, $this->db->writes);
        $after = $this->db->rows;
        unset($before['sales'], $after['sales']);
        self::assertSame($before, $after);
        self::assertSame(['begin', 'commit'], $this->db->transactionsTrace);
        self::assertSame(0, $this->db->transactionLevel());
    }

    public static function applied(): array
    {
        return [['pagada', '20.000000'], ['emitida', '20.000000'], ['pagada', '38.750000'], ['emitida', '38.750000']];
    }

    #[DataProvider('applied')]
    public function test_legacy_applied_rejects_even_with_matching_quantity_and_constant_cost(string $status, string $average): void
    {
        $this->db->rows['sales'][9]['status'] = $status;
        $this->db->rows['items'][30]['costo_promedio'] = $average;
        if ($average === '20.000000') unset($this->db->rows['lotes'][61]); // Tampoco excepción por lote único.
        $this->db->rows['stock_ledger_entries'][90] = ['id' => 90, 'item_id' => 30, 'referencia_tipo' => 'venta',
            'referencia_id' => 9, 'origen' => 'venta', 'movimiento' => 'salida', 'cantidad' => '-2.0000', 'valor' => '-40.00'];
        $this->db->rows['asientos_contables'][80] = ['id' => 80, 'referencia_id' => 9, 'modulo_origen' => 'inventario', 'numero_asiento' => 'CMV-00009'];
        $this->db->rows['pagos'][20] = ['id' => 20, 'venta_id' => 9, 'moneda' => 'nio', 'metodo' => 'efectivo', 'monto' => '200.00'];
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'mecanismo heredado no acredita');
        self::assertNotEmpty(array_filter($this->db->reads, fn ($r) => str_contains($r[0], 'from `sales`') && str_contains($r[0], 'for update') && $r[2] === 1));
        self::assertNotEmpty(array_filter($this->db->reads, fn ($r) => str_contains($r[0], 'from `items`') && str_contains($r[0], 'for update') && $r[2] === 1));
    }

    public function test_missing_original_sources_does_not_allow_an_applied_annulment(): void
    {
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'recepción física');
    }

    public function test_applied_without_physical_lines_is_not_a_legacy_bypass(): void
    {
        $this->db->rows['sale_details'] = [];
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'restitución documentada');
    }

    public function test_already_annulled_keeps_original_rejection_before_containment(): void
    {
        $this->db->rows['sales'][9]['status'] = 'anulada';
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'ya está anulada');
    }

    public function test_paid_commission_keeps_original_rejection_before_containment(): void
    {
        $this->db->rows['comisiones_generadas'][10] = ['id' => 10, 'venta_id' => 9, 'estado' => 'pagada'];
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'ya fueron pagadas en una nómina');
    }

    public static function contradictory(): array { return [['pagos'], ['asientos_contables'], ['stock_ledger_entries'], ['comisiones_generadas']]; }

    #[DataProvider('contradictory')]
    public function test_retained_document_with_effects_keeps_original_rejection(string $table): void
    {
        $this->db->rows['sales'][9]['status'] = 'pendiente_aprobacion';
        $this->db->rows[$table][1] = ['id' => 1, 'venta_id' => 9, 'referencia_tipo' => 'venta', 'referencia_id' => 9,
            'modulo_origen' => 'ventas', 'numero_asiento' => 'ING-00009', 'estado' => 'pendiente'];
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'presenta efectos registrados');
    }

    public static function invalidPins(): array { return [[''], ['abc'], ['1234'], ['9999']]; }

    #[DataProvider('invalidPins')]
    public function test_actual_pin_trait_rejects_missing_invalid_cashier_and_wrong_pins_before_transaction(string $pin): void
    {
        $before = $this->db->rows;
        try {
            $this->controller->anular($this->request(['pin_supervisor' => $pin]), 9);
            self::fail('No debe superar la autorización de supervisor.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('pin_supervisor', $error->errors());
        }
        self::assertSame([], $this->db->transactionsTrace);
        self::assertSame([], $this->db->writes);
        self::assertSame($before, $this->db->rows);
    }

    public function test_agenda_rejection_is_not_skipped(): void
    {
        $agenda = Mockery::mock(AgendaService::class);
        $agenda->shouldReceive('bloquearVenta')->once()->with(9, false)->andThrow(new ContabilidadException('Restricción de agenda de ensayo.'));
        $this->app->instance(AgendaService::class, $agenda);
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'Restricción de agenda');
    }

    public function test_direct_public_service_call_cannot_bypass_controller_containment(): void
    {
        $this->db->beginTransaction();
        $before = $this->db->rows;
        try {
            (new InventarioService)->revertirPorVenta(Venta::with('detalles')->findOrFail(9));
            self::fail('La entrada pública no puede devolver stock heredado.');
        } catch (ContabilidadException $error) {
            self::assertStringContainsString('mecanismo heredado', $error->getMessage());
        }
        self::assertSame([], $this->db->writes);
        self::assertSame($before, $this->db->rows);
        self::assertSame(1, $this->db->transactionLevel(), 'El servicio no es dueño del rollback exterior.');
        $this->db->rollBack();
        self::assertSame(0, $this->db->transactionLevel());
        foreach (['revertirProductoFisico', 'revertirVolumen', 'devolverUnidadesALoteReciente'] as $method) {
            self::assertTrue((new \ReflectionMethod(InventarioService::class, $method))->isProtected());
        }
    }

    public function test_direct_call_without_transaction_is_rejected_before_reads_or_writes(): void
    {
        $sale = new Venta;
        try {
            (new InventarioService)->revertirPorVenta($sale);
            self::fail('Debe exigir transacción.');
        } catch (\LogicException $error) {
            self::assertSame('Inventario requiere una transacción activa.', $error->getMessage());
        }
        self::assertSame([], $this->db->reads);
        self::assertSame([], $this->db->writes);
    }

    public function test_actual_capture_gate_remains_closed_without_historical_identity(): void
    {
        self::assertFalse(CapturaConsumoService::activa());
        $this->app['config']->set('salon.inventory_fractional_v2', true);
        self::assertFalse(CapturaConsumoService::activa());
        $this->app->instance('env', 'testing');
        self::assertFalse(CapturaConsumoService::activa());
        self::assertSame([], $this->db->reads);
        self::assertSame([], $this->db->writes);
    }
}
