<?php

namespace App\Support;

use App\Exceptions\ContabilidadException;

final class CashRefundMath
{
    public static function cents($value): int { return InventoryDecimal::scaled($value, 2, 999999999999999); }
    public static function sum(int $a, int $b): int
    {
        $r = $a + $b;
        if (abs($r) > 999999999999999) throw new ContabilidadException('Saldo de efectivo fuera de precisión.');
        return $r;
    }
    /** Physical cash and moving accounting reversals are separate sources. */
    public static function payments(array $rows, int $sale, int $session, int $total): array
    {
        if (! $rows || $total <= 0) throw new ContabilidadException('Falta el comprobante de cobro original.');
        $net = 0; $ids = []; $source = [];
        foreach ($rows as $r) {
            if (! isset($r['id']) || isset($ids[$r['id']]) || (int) $r['venta_id'] !== $sale || (int) ($r['cash_session_id'] ?? 0) !== $session
                || $r['moneda'] !== 'nio' || $r['metodo'] !== 'efectivo' || ! in_array($r['tipo'], ['pago', 'vuelto'], true)) throw new ContabilidadException('Cobro/fondo original incompatible con efectivo NIO.');
            $v = self::cents($r['valor_nio']);
            if ($v <= 0 || self::cents($r['monto']) !== $v || InventoryDecimal::scaled($r['tasa'], 6, 999999999999999) !== 1000000) throw new ContabilidadException('Valor/tasa original de efectivo incompatible.');
            $delta = $r['tipo'] === 'pago' ? $v : -$v;
            $net = self::sum($net, $delta); $ids[$r['id']] = true; $source[] = ['id' => (int) $r['id'], 'delta' => $delta];
        }
        if ($net !== $total) throw new ContabilidadException('El cobro neto de vuelto no concilia con la venta.');
        return $source;
    }
    public static function available(int $opening, array $paymentDeltas, array $refundDeltas): int
    {
        $r = $opening;
        foreach (array_merge($paymentDeltas, $refundDeltas) as $v) $r = self::sum($r, $v);
        if ($r < 0) throw new ContabilidadException('El fondo operativo presenta saldo negativo o fuentes incompletas.');
        return $r;
    }
}
