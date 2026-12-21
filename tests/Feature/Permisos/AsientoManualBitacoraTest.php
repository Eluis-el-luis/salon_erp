<?php

namespace Tests\Feature\Permisos;

use App\Models\AsientoContable;
use App\Models\BitacoraAccion;
use App\Models\CuentaContable;
use App\Models\Rol;
use App\Models\Usuario;
use Database\Seeders\ContabilidadBaseSeeder;
use Database\Seeders\CuentasComplementariasSeeder;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

/**
 * D3: el asiento manual y su reversion exigen motivo (distinto del concepto) y quedan en la bitacora
 * con las lineas. Sin motivo no se crea nada.
 */
class AsientoManualBitacoraTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(ContabilidadBaseSeeder::class);
        $this->seed(CuentasComplementariasSeeder::class);
        $this->actingAs(Usuario::create([
            'name' => 'D3 contador', 'email' => uniqid('d3').'@d3.test', 'password' => 'clave-segura-1',
            'role' => 'contador', 'role_id' => Rol::firstOrCreate(['name' => 'D3 contador'])->id, 'is_active' => true,
        ]));
    }

    private function datos(array $extra = []): array
    {
        return array_merge([
            'fecha' => today()->toDateString(),
            'concepto' => 'Ajuste de caja D3',
            'motivo' => 'Corrección de un cobro mal registrado',
            'lineas' => [
                ['cuenta_id' => CuentaContable::where('codigo', '1.1.1')->value('id'), 'debe' => '12.50', 'haber' => 0],
                ['cuenta_id' => CuentaContable::where('codigo', '3.3')->value('id'), 'debe' => 0, 'haber' => '12.50'],
            ],
        ], $extra);
    }

    public function test_el_asiento_manual_con_motivo_queda_en_la_bitacora_con_sus_lineas(): void
    {
        $this->post('/asientos', $this->datos())->assertSessionHasNoErrors();

        $asiento = AsientoContable::where('modulo_origen', 'manual')->latest('id')->firstOrFail();
        $fila = BitacoraAccion::where('accion', 'asiento.manual')->where('documento_id', $asiento->id)->sole();
        $this->assertSame('contable', $fila->ambito);
        $this->assertSame('Corrección de un cobro mal registrado', $fila->motivo);
        $this->assertSame('ninguno', $fila->modo_autorizacion);
        $this->assertSame($asiento->numero_asiento, $fila->despues['numero_asiento']);
        $this->assertEquals(12.5, $fila->despues['total']);
        $this->assertEquals([
            ['cuenta' => '1.1.1', 'debe' => 12.5, 'haber' => 0],
            ['cuenta' => '3.3', 'debe' => 0, 'haber' => 12.5],
        ], $fila->despues['lineas']);
    }

    public function test_sin_motivo_o_con_motivo_igual_al_concepto_no_crea_el_asiento(): void
    {
        $antes = AsientoContable::count();

        foreach ([['motivo' => ''], ['motivo' => 'abc'], ['motivo' => ' ajuste de CAJA d3 ']] as $malo) {
            $this->post('/asientos', $this->datos($malo))->assertSessionHasErrors('motivo');
        }

        $this->assertSame($antes, AsientoContable::count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'asiento.manual')->count());
    }

    public function test_un_descuadre_de_un_centavo_se_rechaza_en_la_validacion_sin_tolerancia(): void
    {
        $antes = AsientoContable::count();
        $datos = $this->datos();
        $datos['lineas'][1]['haber'] = '12.49';

        // El rechazo debe venir de la validación del controlador (error 'lineas'), no de una excepción posterior.
        $this->post('/asientos', $datos)->assertSessionHasErrors('lineas')->assertSessionDoesntHaveErrors('error');

        $this->assertSame($antes, AsientoContable::count());
        $this->assertSame(0, BitacoraAccion::where('accion', 'asiento.manual')->count());
    }

    public function test_importes_con_mas_de_dos_decimales_se_rechazan(): void
    {
        $datos = $this->datos();
        $datos['lineas'][0]['debe'] = '12.504';
        $datos['lineas'][1]['haber'] = '12.504';

        $this->post('/asientos', $datos)->assertSessionHasErrors('lineas.0.debe');
    }

    public function test_la_reversion_exige_motivo_y_queda_en_la_bitacora(): void
    {
        $this->post('/asientos', $this->datos())->assertSessionHasNoErrors();
        $asiento = AsientoContable::where('modulo_origen', 'manual')->latest('id')->firstOrFail();
        $antes = AsientoContable::count();

        $this->post('/asientos/'.$asiento->id.'/reversar')->assertSessionHasErrors('motivo');
        $this->post('/asientos/'.$asiento->id.'/reversar', ['motivo' => 'abc'])->assertSessionHasErrors('motivo');
        $this->assertSame($antes, AsientoContable::count(), 'Sin motivo no se crea la reversión.');

        $this->post('/asientos/'.$asiento->id.'/reversar', ['motivo' => 'Se registró en la cuenta equivocada'])->assertSessionHasNoErrors();

        $reversion = AsientoContable::where('modulo_origen', 'reversion')->where('referencia_id', $asiento->id)->sole();
        $fila = BitacoraAccion::where('accion', 'asiento.reversar')->where('documento_id', $asiento->id)->sole();
        $this->assertSame('Se registró en la cuenta equivocada', $fila->motivo);
        $this->assertSame($asiento->numero_asiento, $fila->antes['numero_asiento']);
        $this->assertSame($reversion->numero_asiento, $fila->despues['asiento_reversion']);
    }

    public function test_una_reversion_rechazada_no_deja_bitacora_ejecutada(): void
    {
        $this->post('/asientos', $this->datos())->assertSessionHasNoErrors();
        $asiento = AsientoContable::where('modulo_origen', 'manual')->latest('id')->firstOrFail();
        $this->post('/asientos/'.$asiento->id.'/reversar', ['motivo' => 'Primera reversión'])->assertSessionHasNoErrors();

        // Segunda reversión del mismo asiento: la regla de negocio la rechaza y la bitácora hace rollback con ella.
        $this->post('/asientos/'.$asiento->id.'/reversar', ['motivo' => 'Segundo intento'])->assertSessionHasErrors('error');

        $this->assertSame(1, BitacoraAccion::where('accion', 'asiento.reversar')->where('documento_id', $asiento->id)->count());
    }
}
