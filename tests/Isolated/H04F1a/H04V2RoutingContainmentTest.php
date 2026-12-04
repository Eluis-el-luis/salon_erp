<?php

namespace Tests\Isolated\H04F1a;

use App\Exceptions\ContabilidadException;
use App\Services\{AnulacionVentaService, CapturaConsumoService, InventarioFraccionableService};
use Illuminate\Validation\ValidationException;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Support\H04ContainmentTestCase;

/** Ejecutar en proceso distinto de H04LegacyContainmentTest.
 * Capacidad H03 y contabilidad son dobles explícitos SOLO de encaminamiento.
 * No activa la puerta real, no falsifica configuración y no prueba persistencia V2.
 */
final class H04V2RoutingContainmentTest extends H04ContainmentTestCase
{
    public static function setUpBeforeClass(): void
    {
        if (class_exists(CapturaConsumoService::class, false) || class_exists(\App\Services\ContabilidadService::class, false)) {
            throw new \LogicException('Ejecutar el archivo V2 solo en su proceso aislado.');
        }
        class_alias(H04CaptureRoutingDouble::class, CapturaConsumoService::class);
        class_alias(H04AccountingRoutingDouble::class, \App\Services\ContabilidadService::class);
    }

    protected function setUp(): void
    {
        parent::setUp();
        H04AccountingRoutingDouble::$calls = [];
    }

    public static function intents(): array { return [['devolucion_completa', 1, false], ['sin_restitucion', 0, true]]; }

    #[DataProvider('intents')]
    public function test_existing_v2_dispatch_is_exclusive_and_does_not_enter_legacy(string $intent, int $physicalCalls, bool $keepCosts): void
    {
        $evidence = ['version' => 1, 'inventory_intent' => $intent];
        $preparer = Mockery::mock(AnulacionVentaService::class);
        $preparer->shouldReceive('preparar')->once()->withArgs(fn ($sale, $request, $supervisor, $withoutEffects) => $sale->id === 9 && $supervisor === 70 && ! $withoutEffects)->andReturn($evidence);
        $this->app->instance(AnulacionVentaService::class, $preparer);
        $physical = Mockery::mock(InventarioFraccionableService::class);
        $physical->shouldReceive('restituirVenta')->times($physicalCalls)->withArgs(fn ($sale, $received) => $sale->id === 9 && $received === $evidence);
        $this->app->instance(InventarioFraccionableService::class, $physical);
        $this->db->rows['asientos_contables'][80] = ['id' => 80, 'referencia_id' => 9, 'modulo_origen' => 'inventario', 'numero_asiento' => 'CMV-00009'];
        $this->controller->anular($this->request(), 9);
        self::assertTrue($this->session->has('success'));
        self::assertSame('anulada', $this->db->rows['sales'][9]['status']);
        self::assertSame($evidence, json_decode($this->db->rows['sales'][9]['annulment_evidence'], true));
        self::assertSame([[9, $keepCosts]], H04AccountingRoutingDouble::$calls);
        self::assertSame(['begin', 'commit'], $this->db->transactionsTrace);
        self::assertSame(0, $this->db->transactionLevel());
    }

    public function test_actual_v2_preparer_rejection_cannot_fall_back_to_legacy(): void
    {
        $before = $this->db->rows;
        try {
            $this->controller->anular($this->request(), 9); // Falta inventory_intent: preparador real.
            self::fail('La validación V2 debe propagarse.');
        } catch (ValidationException $error) {
            self::assertArrayHasKey('inventory_intent', $error->errors());
        }
        self::assertSame([], $this->db->writes);
        self::assertSame($before, $this->db->rows);
        self::assertSame([], H04AccountingRoutingDouble::$calls);
        self::assertSame(['begin', 'rollback'], $this->db->transactionsTrace);
        self::assertSame(0, $this->db->transactionLevel());
    }

    public function test_actual_v2_physical_rejection_cannot_fall_back_to_legacy(): void
    {
        $preparer = Mockery::mock(AnulacionVentaService::class);
        $preparer->shouldReceive('preparar')->once()->andReturn(['version' => 0, 'inventory_intent' => 'devolucion_completa']);
        $this->app->instance(AnulacionVentaService::class, $preparer);
        // Servicio físico real: la evidencia inválida se rechaza antes de escrituras.
        $before = $this->db->rows;
        $this->controller->anular($this->request(), 9);
        $this->assertRejectedWithoutWrites($before, 'restitución');
        self::assertStringNotContainsString('mecanismo heredado', $this->session->get('error'));
        self::assertSame([], H04AccountingRoutingDouble::$calls);
    }
}

final class H04CaptureRoutingDouble
{
    public static function activa(): bool { return true; }
}

final class H04AccountingRoutingDouble
{
    public static array $calls = [];
    public function reversarVenta($sale, string $reason, bool $keepCosts = false): int
    {
        self::$calls[] = [$sale->id, $keepCosts];
        return 1;
    }
}
