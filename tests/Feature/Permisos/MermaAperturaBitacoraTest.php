<?php

namespace Tests\Feature\Permisos;

use App\Models\Articulo;
use App\Models\BitacoraAccion;
use App\Models\Merma;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\SesionCaja;
use App\Models\StockLedger;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * D3: mermas y saldo de apertura del kardex exigen motivo (min. 5) y dejan en la bitacora la existencia
 * y el volumen antes y despues. Sin motivo no cambia nada.
 */
class MermaAperturaBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->admin = Usuario::create([
            'name' => 'D3 admin', 'email' => uniqid('d3a').'@d3.test', 'password' => 'clave-segura-1',
            'role' => 'admin', 'role_id' => Rol::firstOrCreate(['name' => 'D3 admin'])->id, 'is_active' => true,
        ]);
        SesionCaja::create(['user_id' => $this->admin->id, 'monto_apertura' => 5000, 'estado' => 'abierta', 'fecha_apertura' => now()]);
        $this->actingAs($this->admin);
    }

    private function articuloConStock(int $cantidad = 5): Articulo
    {
        $articulo = Articulo::create([
            'producto' => 'Producto D3 '.uniqid(), 'type' => 'producto_venta', 'precio_c' => 100, 'precio_usd' => 0,
            'existencia_actual' => 0, 'is_fractionable' => false, 'unit_measure' => 'und', 'total_volume' => 0, 'current_volume' => 0,
        ]);
        $proveedor = Proveedor::create(['name' => 'Proveedor D3', 'credit_days' => 0]);
        $this->postJson('/inventario/comprar', [
            'provider_id' => $proveedor->id, 'condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo',
            'articulos' => [['id' => $articulo->id, 'cantidad' => $cantidad, 'costo' => 50]],
        ])->assertStatus(201);

        return $articulo->fresh();
    }

    private function merma(Articulo $a, array $extra = [])
    {
        return $this->post('/mermas', array_merge([
            'item_id' => $a->id, 'fecha' => today()->toDateString(), 'tipo' => 'unidad', 'cantidad' => 2, 'motivo' => 'Frascos rotos en bodega',
        ], $extra));
    }

    public function test_la_merma_registra_existencia_antes_y_despues_con_su_motivo(): void
    {
        $articulo = $this->articuloConStock(5);

        $this->merma($articulo)->assertSessionHas('success');

        $merma = Merma::where('item_id', $articulo->id)->sole();
        $fila = BitacoraAccion::where('accion', 'inventario.merma')->where('documento_id', $merma->id)->sole();
        $this->assertSame($this->admin->id, $fila->usuario_id);
        $this->assertSame('Frascos rotos en bodega', $fila->motivo);
        $this->assertEquals(5, $fila->antes['existencia_actual']);
        $this->assertEquals(3, $fila->despues['existencia_actual']);
        $this->assertEquals(2, $fila->despues['cantidad']);
        $this->assertEquals(100, $fila->despues['valor']); // 2 unidades al costo real de 50
    }

    public function test_la_merma_sin_motivo_suficiente_no_cambia_nada(): void
    {
        $articulo = $this->articuloConStock(5);

        foreach ([null, '', 'abc'] as $motivo) {
            $this->merma($articulo, ['motivo' => $motivo])->assertSessionHasErrors('motivo');
        }

        $this->assertSame(0, Merma::where('item_id', $articulo->id)->count());
        $this->assertEquals(5, $articulo->fresh()->existencia_actual);
        $this->assertSame(0, BitacoraAccion::where('accion', 'inventario.merma')->count());
    }

    public function test_una_merma_rechazada_por_saldo_insuficiente_no_deja_bitacora(): void
    {
        $articulo = $this->articuloConStock(1);

        $this->merma($articulo, ['cantidad' => 3]);

        $this->assertEquals(1, $articulo->fresh()->existencia_actual);
        $this->assertSame(0, Merma::where('item_id', $articulo->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'inventario.merma')->count());
    }

    public function test_la_apertura_del_kardex_exige_motivo_y_queda_en_la_bitacora(): void
    {
        $articulo = Articulo::create([
            'producto' => 'Heredado D3 '.uniqid(), 'type' => 'producto_venta', 'precio_c' => 20, 'precio_usd' => 0,
            'existencia_actual' => 7, 'is_fractionable' => false, 'unit_measure' => 'und', 'total_volume' => 0, 'current_volume' => 0, 'costo_promedio' => 12,
        ]);

        foreach ([null, 'abc'] as $motivo) {
            $this->post('/inventario/kardex/apertura', ['item_id' => $articulo->id, 'motivo' => $motivo])->assertSessionHasErrors('motivo');
        }
        $this->assertSame(0, StockLedger::where('item_id', $articulo->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'inventario.apertura')->count());

        $this->post('/inventario/kardex/apertura', ['item_id' => $articulo->id, 'motivo' => 'Saldo físico contado el 1 de diciembre'])
            ->assertSessionHas('success');

        $entrada = StockLedger::where('item_id', $articulo->id)->sole();
        $fila = BitacoraAccion::where('accion', 'inventario.apertura')->sole();
        $this->assertSame($entrada->id, $fila->documento_id);
        $this->assertSame('Saldo físico contado el 1 de diciembre', $fila->motivo);
        $this->assertEquals(7, $fila->antes['existencia_actual']);
        $this->assertEquals(7, $fila->despues['saldo_cantidad']);

        // Una segunda apertura se rechaza y no deja una segunda fila.
        $this->post('/inventario/kardex/apertura', ['item_id' => $articulo->id, 'motivo' => 'Segundo intento de apertura'])->assertSessionHasErrors('error');
        $this->assertSame(1, BitacoraAccion::where('accion', 'inventario.apertura')->count());
    }
}
