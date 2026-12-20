<?php

namespace Tests\Unit;

use App\Services\AprobacionService;
use Tests\TestCase;

/**
 * D6 (A6), caracterizacion SIN cambio de codigo: toda venta de un rol distinto de `alvaro`
 * (admin, recepcion, contador, estilista) queda retenida (`pendiente_aprobacion`) con el umbral
 * vigente; solo las de `alvaro` estan exentas, y el flag explicito siempre retiene.
 * La delegacion para admin es futura (fase D): si se implementa, esta prueba debe cambiar a proposito.
 *
 * Lee el valor real de config('salon.aprobaciones'); si el entorno de pruebas lo cambia
 * (SALON_APROBACION_MONTO_VENTA), se fijan los valores vigentes en el codigo con config()->set.
 */
class RetencionVentasPorRolTest extends TestCase
{
    private function servicio(): AprobacionService
    {
        return new AprobacionService();
    }

    /** @return array<string, array{string}> */
    public static function rolesRetenidos(): array
    {
        return [
            'admin' => ['admin'], 'recepcion' => ['recepcion'], 'contador' => ['contador'], 'estilista' => ['estilista'],
        ];
    }

    public function test_la_configuracion_vigente_es_umbral_uno_y_solo_alvaro_supervisa(): void
    {
        $this->assertSame(1.0, (float) config('salon.aprobaciones.monto_venta'));
        $this->assertSame(['alvaro'], config('salon.aprobaciones.roles_supervisor'));
        $this->assertSame(['alvaro'], config('salon.seguridad.roles_supervisor'));
    }

    public function test_las_ventas_de_alvaro_no_se_retienen(): void
    {
        $this->assertFalse($this->servicio()->requiereAprobacionVenta(1.0, 'alvaro'));
        $this->assertFalse($this->servicio()->requiereAprobacionVenta(250.0, 'alvaro'));
        $this->assertFalse($this->servicio()->requiereAprobacionVenta(1000000.0, 'alvaro'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesRetenidos')]
    public function test_las_ventas_de_los_demas_roles_se_retienen_desde_el_umbral(string $rol): void
    {
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(1.0, $rol), $rol.' con total igual al umbral');
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(250.0, $rol), $rol.' con total mayor al umbral');
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(1000000.0, $rol), $rol.' con total alto');
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesRetenidos')]
    public function test_por_debajo_del_umbral_no_se_retiene(string $rol): void
    {
        $this->assertFalse($this->servicio()->requiereAprobacionVenta(0.99, $rol));
    }

    public function test_un_rol_desconocido_o_sin_rol_tambien_se_retiene(): void
    {
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(100.0, null));
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(100.0, 'otro'));
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('rolesRetenidos')]
    public function test_con_el_flag_explicito_siempre_se_retiene(string $rol): void
    {
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(0.5, $rol, true));
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(250.0, $rol, true));
    }

    public function test_con_el_flag_explicito_tambien_se_retiene_la_venta_de_alvaro(): void
    {
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(0.5, 'alvaro', true));
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(250.0, 'alvaro', true));
    }

    public function test_umbral_cero_desactiva_la_retencion_por_monto_pero_no_la_del_flag(): void
    {
        config()->set('salon.aprobaciones.monto_venta', 0);

        $this->assertFalse($this->servicio()->requiereAprobacionVenta(250.0, 'admin'));
        $this->assertTrue($this->servicio()->requiereAprobacionVenta(250.0, 'admin', true));
    }
}
