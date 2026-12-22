<?php

namespace Tests\Support;

use App\Models\BitacoraAccion;
use App\Services\BitacoraService;
use Illuminate\Container\Container;
use Mockery;

/**
 * Doble de BitacoraService para las pruebas en memoria (sin base de datos real): anota cada llamada a
 * `registrarOperacion` y devuelve una fila vacía. Así esas pruebas siguen afirmando su secuencia de eventos y, de paso,
 * pueden afirmar que la operación dejó su fila de bitácora (regla del 2026-12-22).
 */
final class BitacoraDoble
{
    /** @var list<array<int, mixed>> argumentos de cada llamada a registrarOperacion, en orden */
    public array $llamadas = [];

    public static function instalar(Container $app): self
    {
        $doble = new self;
        $mock = Mockery::mock(BitacoraService::class);
        $mock->shouldReceive('registrarOperacion')->andReturnUsing(function (...$args) use ($doble) {
            $doble->llamadas[] = $args;

            return new BitacoraAccion;
        });
        $app->instance(BitacoraService::class, $mock);

        return $doble;
    }

    /** Llamadas de una acción del catálogo (primer argumento). */
    public function de(string $accion): array
    {
        return array_values(array_filter($this->llamadas, fn (array $a) => $a[0] === $accion));
    }
}
