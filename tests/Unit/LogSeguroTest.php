<?php

namespace Tests\Unit;

use App\Support\LogSeguro;
use PHPUnit\Framework\TestCase;

/** S5: LogSeguro enmascara secretos (también anidados) y conserva el resto para diagnosticar. */
final class LogSeguroTest extends TestCase
{
    public function test_enmascara_pin_clave_y_token_en_cualquier_nivel(): void
    {
        $r = LogSeguro::datos([
            'pin_supervisor' => '4826', 'pin_seguridad' => '1234', 'password' => 'x', 'password_confirmation' => 'x',
            '_token' => 't', 'monto' => 10, 'cart' => [['id' => 1, 'pin' => '9999']],
        ]);

        foreach (['pin_supervisor', 'pin_seguridad', 'password', 'password_confirmation', '_token'] as $k) {
            $this->assertSame('[oculto]', $r[$k], $k);
        }
        $this->assertSame('[oculto]', $r['cart'][0]['pin']);
        $this->assertSame(10, $r['monto']);
        $this->assertSame(1, $r['cart'][0]['id']);
    }

    public function test_no_distingue_mayusculas_en_las_claves(): void
    {
        $this->assertSame('[oculto]', LogSeguro::datos(['PIN_Supervisor' => '4826'])['PIN_Supervisor']);
    }
}
