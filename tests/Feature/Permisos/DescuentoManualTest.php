<?php

namespace Tests\Feature\Permisos;

use App\Models\AccionAutorizador;
use App\Models\BitacoraAccion;
use App\Models\Rol;
use App\Models\Servicio;
use App\Models\SesionCaja;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * D7: un descuento manual (`discount` explicito > 0) exige motivo y, salvo Alvaro, el PIN de un autorizador.
 * El descuento 0 y el automatico del grupo de cliente no cuentan. Queda en la bitacora con antes/despues.
 */
class DescuentoManualTest extends TestCase
{
    use DatabaseTransactions;

    private const PIN_ALVARO = '4826';

    private const PIN_PROPIO = '9137';

    private Servicio $servicio;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->servicio = Servicio::create(['name' => 'Corte D7', 'price' => 1000, 'duration' => 30, 'is_active' => true]);
    }

    private function usuario(string $role, string $pin): Usuario
    {
        return Usuario::create([
            'name' => 'D7 '.$role, 'email' => uniqid('d7'.$role).'@d7.test', 'password' => 'clave-segura-1',
            'pin_seguridad' => Hash::make($pin), 'role' => $role,
            'role_id' => Rol::firstOrCreate(['name' => 'D7 '.$role])->id, 'is_active' => true,
        ]);
    }

    /** Usuario con turno de caja abierto (requisito para cobrar). */
    private function cajero(string $role, string $pin = self::PIN_PROPIO): Usuario
    {
        $u = $this->usuario($role, $pin);
        SesionCaja::create(['user_id' => $u->id, 'monto_apertura' => 100, 'estado' => 'abierta', 'fecha_apertura' => now()]);

        return $u;
    }

    private function venta(array $extra = [], string $action = 'pagar')
    {
        return $this->postJson('/sales', array_merge([
            'cart' => [['id' => $this->servicio->id, 'precio_c' => 1000, 'quantity' => 1, 'type' => 'servicio']],
            'action' => $action,
        ], $extra));
    }

    private function ventasEnBd(): int
    {
        return (int) DB::table('sales')->count();
    }

    public function test_alvaro_con_motivo_vende_sin_pin_y_queda_registrado_como_exento(): void
    {
        $alvaro = $this->cajero('alvaro', self::PIN_ALVARO);
        $this->actingAs($alvaro);

        $r = $this->venta(['discount' => 150, 'motivo_descuento' => 'Cliente frecuente, cortesía'])->assertStatus(201);

        $fila = BitacoraAccion::where('accion', 'descuento.manual')->sole();
        $this->assertSame($r->json('sale_id'), $fila->documento_id);
        $this->assertSame('sin_pin_propietario', $fila->modo_autorizacion);
        $this->assertNull($fila->autorizado_por);
        $this->assertSame($alvaro->id, $fila->usuario_id);
        $this->assertSame('Cliente frecuente, cortesía', $fila->motivo);
        $this->assertEquals(0, $fila->antes['discount']);
        $this->assertEquals(1000, $fila->antes['total']);
        $this->assertEquals(150, $fila->despues['discount']);
        $this->assertEquals(850, $fila->despues['total']);
    }

    public function test_alvaro_tampoco_se_libra_del_motivo(): void
    {
        $this->actingAs($this->cajero('alvaro', self::PIN_ALVARO));
        $antes = $this->ventasEnBd();

        $this->venta(['discount' => 150])->assertStatus(422)->assertJsonValidationErrors('motivo_descuento');
        $this->venta(['discount' => 150, 'motivo_descuento' => 'abc'])->assertStatus(422)->assertJsonValidationErrors('motivo_descuento');

        $this->assertSame($antes, $this->ventasEnBd());
        $this->assertSame(0, BitacoraAccion::where('accion', 'descuento.manual')->count());
    }

    public function test_recepcion_necesita_el_pin_de_un_autorizador(): void
    {
        $alvaro = $this->usuario('alvaro', self::PIN_ALVARO);
        $recepcion = $this->cajero('recepcion');
        $this->actingAs($recepcion);
        $antes = $this->ventasEnBd();

        // Sin PIN.
        $this->venta(['discount' => 100, 'motivo_descuento' => 'Promoción de apertura'])
            ->assertStatus(422)->assertJsonValidationErrors('pin_supervisor');
        // Con su PIN propio: no vale en descuentos.
        $this->venta(['discount' => 100, 'motivo_descuento' => 'Promoción de apertura', 'pin_supervisor' => self::PIN_PROPIO])
            ->assertStatus(422)->assertJsonValidationErrors('pin_supervisor');

        $this->assertSame($antes, $this->ventasEnBd(), 'Ninguna venta debe crearse sin autorización.');
        $this->assertSame(1, BitacoraAccion::where('accion', 'descuento.manual')->where('resultado', 'pin_fallido')->where('usuario_id', $recepcion->id)->count());

        // Con el PIN de Álvaro: pasa y queda el autorizador.
        $r = $this->venta(['discount' => 100, 'motivo_descuento' => 'Promoción de apertura', 'pin_supervisor' => self::PIN_ALVARO])->assertStatus(201);

        $fila = BitacoraAccion::where('accion', 'descuento.manual')->where('resultado', 'ejecutada')->sole();
        $this->assertSame($recepcion->id, $fila->usuario_id);
        $this->assertSame($alvaro->id, $fila->autorizado_por);
        $this->assertSame('pin_autorizador', $fila->modo_autorizacion);
        $this->assertSame($r->json('sale_id'), $fila->documento_id);
        $this->assertSame('Promoción de apertura', $fila->motivo);
        $this->assertEquals(900, $fila->despues['total']);
    }

    public function test_un_delegado_del_descuento_autoriza(): void
    {
        $this->usuario('alvaro', self::PIN_ALVARO);
        $delegado = $this->usuario('admin', '5582');
        AccionAutorizador::create(['accion' => 'descuento.manual', 'user_id' => $delegado->id]);
        $this->actingAs($this->cajero('recepcion'));

        $this->venta(['discount' => 50, 'motivo_descuento' => 'Autoriza delegado', 'pin_supervisor' => '5582'])->assertStatus(201);

        $this->assertSame($delegado->id, BitacoraAccion::where('accion', 'descuento.manual')->where('resultado', 'ejecutada')->sole()->autorizado_por);
    }

    public function test_sin_descuento_o_con_descuento_cero_no_pide_nada_ni_registra(): void
    {
        $this->usuario('alvaro', self::PIN_ALVARO);
        $this->actingAs($this->cajero('recepcion'));

        $this->venta(['discount' => 0])->assertStatus(201);
        $this->venta()->assertStatus(201);

        $this->assertSame(0, BitacoraAccion::where('accion', 'descuento.manual')->count());
    }

    public function test_una_cotizacion_con_descuento_no_exige_autorizacion(): void
    {
        $this->actingAs($this->cajero('recepcion'));

        $this->venta(['discount' => 100], 'cotizar')->assertStatus(201);

        $this->assertSame(0, BitacoraAccion::where('accion', 'descuento.manual')->count());
    }

    public function test_el_rollback_de_la_venta_no_deja_bitacora_ejecutada(): void
    {
        $this->actingAs($this->cajero('alvaro', self::PIN_ALVARO));

        // Descuento mayor que el subtotal: la venta se rechaza y no queda registro de un descuento aplicado.
        $this->venta(['discount' => 5000, 'motivo_descuento' => 'Descuento imposible'])->assertStatus(422);

        $this->assertSame(0, BitacoraAccion::where('accion', 'descuento.manual')->where('resultado', 'ejecutada')->count());
    }
}
