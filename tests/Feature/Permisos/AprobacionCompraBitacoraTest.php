<?php

namespace Tests\Feature\Permisos;

use App\Models\Articulo;
use App\Models\BitacoraAccion;
use App\Models\FacturaCompra;
use App\Models\Proveedor;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * D3: aprobar o rechazar una COMPRA retenida (accion aprobacion.compra) exige el PIN de un autorizador y deja en
 * la bitacora quien la pidio, quien autorizo, el estado antes/despues y, al rechazar, el motivo.
 * (La venta retenida se prueba en AprobacionBitacoraTest.)
 */
class AprobacionCompraBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private Usuario $alvaro;

    private Usuario $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->alvaro = $this->usuario('alvaro', self::PIN_ALVARO);
        $this->admin = $this->usuario('admin', '9137');
    }

    private function usuario(string $role, string $pin): Usuario
    {
        return Usuario::create([
            'name' => 'D6 '.$role, 'email' => uniqid('d6'.$role).'@d6.test', 'password' => 'clave-segura-1',
            'pin_seguridad' => Hash::make($pin), 'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D6 '.$role])->id, 'is_active' => true,
        ]);
    }

    /** Compra enviada a aprobacion por el admin: queda retenida, sin inventario, CxP ni asiento. */
    private function compraRetenida(): FacturaCompra
    {
        $proveedor = Proveedor::create(['name' => 'Proveedor D6 '.uniqid(), 'is_active' => true]);
        $articulo = Articulo::create(['producto' => 'Insumo D6 '.uniqid(), 'type' => 'producto_venta', 'precio_c' => 100,
            'existencia_actual' => 0, 'current_volume' => 0, 'stock_min' => 0]);

        $this->actingAs($this->admin);
        $id = $this->postJson('/inventario/comprar', [
            'provider_id' => $proveedor->id, 'condicion_pago' => 'contado', 'metodo_pago_contado' => 'efectivo',
            'requiere_aprobacion' => true,
            'articulos' => [['id' => $articulo->id, 'cantidad' => 2, 'costo' => 50]],
        ])->assertStatus(201)->json('factura_id');

        $factura = FacturaCompra::findOrFail($id);
        $this->assertSame('pendiente_aprobacion', $factura->estado);

        return $factura;
    }

    public function test_aprobar_con_pin_de_autorizador_registra_estado_antes_y_despues(): void
    {
        $factura = $this->compraRetenida();
        $this->actingAs($this->alvaro);
        // Fase 3 (dato de entrada): el contado sale al aprobar, de la caja abierta de quien aprueba.
        \App\Models\SesionCaja::create(['user_id' => $this->alvaro->id, 'monto_apertura' => 500, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        $this->post('/aprobaciones/compra/'.$factura->id.'/aprobar', ['pin_supervisor' => self::PIN_ALVARO])
            ->assertSessionHas('success');

        $fila = BitacoraAccion::where('accion', 'aprobacion.compra')->where('documento_id', $factura->id)->sole();
        $this->assertSame('ejecutada', $fila->resultado);
        $this->assertSame($this->alvaro->id, $fila->usuario_id);
        $this->assertSame($this->alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame('compra', $fila->documento_tipo);
        $this->assertSame('pendiente_aprobacion', $fila->antes['status']);
        $this->assertSame($factura->fresh()->estado, $fila->despues['status']);
        $this->assertNotSame('pendiente_aprobacion', $fila->despues['status']);
        $this->assertSame('aprobada', $fila->despues['decision']);
    }

    public function test_rechazar_exige_motivo_y_lo_deja_en_la_bitacora(): void
    {
        $factura = $this->compraRetenida();
        $this->actingAs($this->alvaro);

        $this->post('/aprobaciones/compra/'.$factura->id.'/rechazar', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHasErrors('motivo');
        $this->post('/aprobaciones/compra/'.$factura->id.'/rechazar', ['pin_supervisor' => self::PIN_ALVARO, 'motivo' => 'abc'])->assertSessionHasErrors('motivo');
        $this->assertSame('pendiente_aprobacion', $factura->fresh()->estado, 'Sin motivo, la compra sigue retenida.');
        $this->assertSame(0, BitacoraAccion::where('accion', 'aprobacion.compra')->where('resultado', 'ejecutada')->where('documento_id', $factura->id)->count());

        $this->post('/aprobaciones/compra/'.$factura->id.'/rechazar', ['pin_supervisor' => self::PIN_ALVARO, 'motivo' => 'Precio fuera de lo pactado'])
            ->assertSessionHas('success');

        $fila = BitacoraAccion::where('accion', 'aprobacion.compra')->where('documento_id', $factura->id)->sole();
        $this->assertSame('Precio fuera de lo pactado', $fila->motivo);
        $this->assertSame('rechazada', $fila->despues['decision']);
        $this->assertSame('pendiente_aprobacion', $fila->antes['status']);
    }

    public function test_un_pin_ajeno_no_cambia_nada_y_deja_pin_fallido(): void
    {
        $factura = $this->compraRetenida();
        $this->actingAs($this->alvaro);

        $this->post('/aprobaciones/compra/'.$factura->id.'/aprobar', ['pin_supervisor' => '0000'])->assertSessionHasErrors('pin_supervisor');

        $this->assertSame('pendiente_aprobacion', $factura->fresh()->estado);
        $this->assertSame(1, BitacoraAccion::where('accion', 'aprobacion.compra')->where('resultado', 'pin_fallido')->where('documento_id', $factura->id)->count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'aprobacion.compra')->where('resultado', 'ejecutada')->count());
    }

    public function test_el_admin_no_puede_aprobar_compras(): void
    {
        $factura = $this->compraRetenida();
        $this->actingAs($this->admin);

        $this->post('/aprobaciones/compra/'.$factura->id.'/aprobar', ['pin_supervisor' => self::PIN_ALVARO])->assertForbidden();

        $this->assertSame('pendiente_aprobacion', $factura->fresh()->estado);
        $this->assertSame(0, BitacoraAccion::where('accion', 'aprobacion.compra')->count());
    }
}
