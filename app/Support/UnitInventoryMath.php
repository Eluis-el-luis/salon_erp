<?php

namespace App\Support;

use App\Exceptions\ContabilidadException;

/** Unidades enteras; importes en centavos, costos informativos en millonésimas. */
final class UnitInventoryMath
{
    public static function units($raw): int
    {
        return InventoryDecimal::scaled($raw, 0, 2147483647);
    }

    public static function signedUnits($raw): int
    {
        $text = (string) $raw;
        return (str_starts_with($text, '-') ? -1 : 1) * self::units(ltrim($text, '-'));
    }

    public static function addCents(int $a, int $b): int
    {
        if ($a < 0 || $b < 0 || $a > 999999999999999 - $b) throw new ContabilidadException('Importe agregado fuera de precisión.');
        return $a + $b;
    }

    public static function position(int $units, int $cents): array
    {
        if ($units < 0 || $units > 2147483647 || $cents < 0 || $cents > 999999999999999 || ($units === 0 && $cents !== 0)) {
            throw new ContabilidadException('Saldo de unidades/valor incompatible; no se compensan residuos.');
        }
        $average = $units ? InventoryDecimal::ratio($cents, 10000, $units) : 0;
        if ($average > 999999999999999) throw new ContabilidadException('Costo fuera de precisión.');
        return ['units' => $units, 'cents' => $cents, 'average' => InventoryDecimal::text($average, 6)];
    }

    public static function output(int $units, int $balanceUnits, int $balanceCents): array
    {
        if ($units <= 0 || $units > $balanceUnits) throw new ContabilidadException('Unidades insuficientes o inválidas.');
        $cost = InventoryDecimal::ratio($balanceCents, 10000, $balanceUnits);
        // Mismo contrato matemático de StockLedger: costo a 6, producto a 2.
        $cents = InventoryDecimal::ratio($units, $cost, 10000);
        return ['cost' => InventoryDecimal::text($cost, 6), 'cents' => $cents,
            'after' => self::position($balanceUnits - $units, $balanceCents - $cents)];
    }

    /** Reparto acumulativo en orden FIFO; último tramo absorbe el residuo exacto. */
    public static function shares(int $cents, array $units): array
    {
        if ($cents < 0 || ! $units || array_filter($units, fn ($n) => ! is_int($n) || $n <= 0)) throw new ContabilidadException('Reparto inválido.');
        $total = array_sum($units);
        if ($total > 2147483647 || $cents > 999999999999999) throw new ContabilidadException('Reparto fuera de límite.');
        $result = []; $cumulative = 0; $previous = 0;
        foreach ($units as $key => $count) {
            $cumulative += $count;
            $allocated = InventoryDecimal::ratio($cents, $cumulative, $total);
            $result[$key] = $allocated - $previous; $previous = $allocated;
        }
        return $result;
    }
}
