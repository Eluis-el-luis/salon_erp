<?php

namespace Tests\Feature\Permisos;

use App\Models\AccionAutorizador;
use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\SesionCaja;
use App\Models\Usuario;
use App\Models\Venta;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * D3: aprobar o rechazar una venta retenida exige el PIN de un autorizador y deja en la bitacora quien
 * la pidio, quien autorizo, el estado antes/despues y el motivo del rechazo.
 */
class AprobacionBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private Usuario $alvaro;

    private Usuario $recepcion;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->alvaro = $this->usuario('alvaro', self::PIN_ALVARO);
        $this->recepcion = $this->usuario('recepcion', '9137');
        SesionCaja::create(['user_id' => $this->recepcion->id, 'monto_apertura' => 100, 'estado' => 'abierta', 'fecha_apertura' => now()]);
    }

    private function usuario(string $role, string $pin): Usuario
    {
        return Usuario::create([
            'name' => 'D3 '.$role, 'email' => uniqid('d3'.$role).'@d3.test', 'password' => 'clave-segura-1',
            'pin_seguridad' => Hash::make($pin), 'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D3 '.$role])->id, 'is_active' => true,
        ]);
    }

    /** Venta de recepcion: queda retenida (pendiente_aprobacion) sin efectos. */
    private function ventaRetenida(): Venta
    {
        $servicio = Servicio::create(['name' => 'Corte D3', 'price' => 1000, 'duration' => 30, 'is_active' => true]);
        $this->actingAs($this->recepcion);
        $id = $this->postJson('/sales', [
            'cart' => [['id' => $servicio->id, 'precio_c' => 1000, 'quantity' => 1, 'type' => 'servicio']],
            'action' => 'pagar',
        ])->assertStatus(201)->json('sale_id');
        $venta = Venta::findOrFail($id);
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->status);

        return $venta;
    }

    public function test_aprobar_con_pin_de_autorizador_registra_estado_antes_y_despues(): void
    {
        $venta = $this->ventaRetenida();
        $this->actingAs($this->alvaro);

        $this->post('/aprobaciones/venta/'.$venta->id.'/aprobar', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_PAGADA, $venta->fresh()->status);
        $fila = BitacoraAccion::where('accion', 'aprobacion.venta')->where('resultado', 'ejecutada')->sole();
        $this->assertSame($venta->id, $fila->documento_id);
        $this->assertSame($this->alvaro->id, $fila->usuario_id);
        $this->assertSame($this->alvaro->id, $fila->autorizado_por);
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $fila->antes['status']);
        $this->assertSame(Venta::ESTADO_PAGADA, $fila->despues['status']);
        $this->assertSame('aprobada', $fila->despues['decision']);
    }

    public function test_aprobar_sin_pin_o_con_pin_ajeno_no_cambia_nada_y_deja_pin_fallido(): void
    {
        $venta = $this->ventaRetenida();
        $this->actingAs($this->alvaro);

        $this->post('/aprobaciones/venta/'.$venta->id.'/aprobar')->assertSessionHasErrors('pin_supervisor');
        $this->post('/aprobaciones/venta/'.$venta->id.'/aprobar', ['pin_supervisor' => '0000'])->assertSessionHasErrors('pin_supervisor');

        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->fresh()->status);
        $this->assertSame(0, BitacoraAccion::where('accion', 'aprobacion.venta')->where('resultado', 'ejecutada')->count());
        $this->assertSame(1, BitacoraAccion::where('accion', 'aprobacion.venta')->where('resultado', 'pin_fallido')->count());
    }

    public function test_rechazar_exige_motivo_y_lo_deja_en_la_bitacora(): void
    {
        $venta = $this->ventaRetenida();
        $this->actingAs($this->alvaro);

        $this->post('/aprobaciones/venta/'.$venta->id.'/rechazar', ['pin_supervisor' => self::PIN_ALVARO, 'motivo' => 'abc'])
            ->assertSessionHasErrors('motivo');
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->fresh()->status);

        $this->post('/aprobaciones/venta/'.$venta->id.'/rechazar', ['pin_supervisor' => self::PIN_ALVARO, 'motivo' => 'Precio fuera de lo acordado'])
            ->assertSessionHas('success');

        $this->assertSame(Venta::ESTADO_ANULADA, $venta->fresh()->status);
        $fila = BitacoraAccion::where('accion', 'aprobacion.venta')->where('resultado', 'ejecutada')->sole();
        $this->assertSame('Precio fuera de lo acordado', $fila->motivo);
        $this->assertSame('rechazada', $fila->despues['decision']);
        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $fila->antes['status']);
    }

    public function test_una_segunda_aprobacion_rechazada_no_deja_otra_fila_ejecutada(): void
    {
        $venta = $this->ventaRetenida();
        $this->actingAs($this->alvaro);
        $this->post('/aprobaciones/venta/'.$venta->id.'/aprobar', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('success');

        // Segunda aprobación del mismo documento: el servicio la rechaza y la bitácora hace rollback con ella.
        $this->post('/aprobaciones/venta/'.$venta->id.'/aprobar', ['pin_supervisor' => self::PIN_ALVARO])->assertSessionHas('error');

        $this->assertSame(1, BitacoraAccion::where('accion', 'aprobacion.venta')->where('resultado', 'ejecutada')->count());
    }

    public function test_un_delegado_no_entra_por_rol_aunque_tenga_el_pin_de_la_accion(): void
    {
        // La ruta es solo de alvaro: el delegado autoriza acciones de otros solicitantes, no usa esta pantalla.
        $delegado = $this->usuario('admin', '5582');
        AccionAutorizador::create(['accion' => 'aprobacion.venta', 'user_id' => $delegado->id]);
        $venta = $this->ventaRetenida();
        $this->actingAs($delegado);

        $this->post('/aprobaciones/venta/'.$venta->id.'/aprobar', ['pin_supervisor' => '5582'])->assertForbidden();

        $this->assertSame(Venta::ESTADO_PENDIENTE_APROBACION, $venta->fresh()->status);
    }
}
