<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\{CashRefund, Pago, SesionCaja, Usuario, Venta};
use App\Support\{CashRefundMath as M, InventoryDecimal as D};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Validator};

/** Exclusive prospective session book: original cash payments minus recorded refunds once. */
class CashRefundFunds
{
    public static function requireExactClose(int $theoretical, int $physical): void
    {
        if ($physical !== $theoretical) throw new ContabilidadException('Cierre de demostración con diferencia; no se emite un ajuste ARQ.');
    }
    public static function marked(SesionCaja $session): bool { return $session->getRawOriginal('cash_refund_version') !== null; }
    public static function rejectLegacy(SesionCaja $session): void
    {
        if (self::marked($session)) throw new ContabilidadException('Fondo F1c exclusivo: esta operación no tiene un escritor de fondos acreditado.');
    }
    public function lock(int $id, array $users): SesionCaja
    {
        app(CashRefundGate::class)->assertAvailable();
        app(CashDemoBoundary::class)->requireContext(DB::connection(), session: $id);
        (new InventarioService)->bloquearUsuarios($users);
        $session = SesionCaja::whereKey($id)->lockForUpdate()->firstOrFail();
        $evidence = $session->fund_evidence;
        if ((int) $session->getRawOriginal('cash_refund_version') !== 1 || ! is_array($evidence) || ($evidence['version'] ?? null) !== 1 || ($evidence['mode'] ?? null) !== 'synthetic' || ($evidence['confirmed'] ?? null) !== true || empty($evidence['reference'])) throw new ContabilidadException('No existe evidencia prospectiva del fondo.');
        app(\App\Contracts\CashRefundAuthorization::class)->assertFund(DB::connection(), $session);
        return $session;
    }
    public function open(Request $request): SesionCaja
    {
        CashDemoBoundary::entry(\App\Support\CashDemoOperation::Open);
        app(CashRefundGate::class)->assertAvailable();
        if (! in_array(auth()->user()->role, ['admin', 'contador'], true)) throw new ContabilidadException('La apertura acreditada requiere gestión autorizada de montos.');
        $v = Validator::make($request->all(), ['cash_refund_version' => 'required|integer|in:1', 'monto_apertura' => 'required|decimal:0,2|min:0',
            'fund_reference' => 'required|string|min:5|max:160', 'fund_confirmed' => 'required|accepted'])->validate();
        (new InventarioService)->bloquearUsuarios([auth()->id()]);
        if (SesionCaja::where('user_id', auth()->id())->where('estado', 'abierta')->lockForUpdate()->get()->isNotEmpty()) throw new ContabilidadException('Ya existe un turno abierto; no se transforma su historia.');
        $session = SesionCaja::create(['user_id' => auth()->id(), 'monto_apertura' => D::text(M::cents($v['monto_apertura'])), 'estado' => 'abierta', 'fecha_apertura' => now(),
            'cash_refund_version' => 1, 'fund_evidence' => ['version' => 1, 'mode' => 'synthetic', 'reference' => trim($v['fund_reference']), 'actor' => auth()->id(), 'confirmed' => true, 'recorded_at' => now()->toIso8601String()]]);
        app(CashDemoBoundary::class)->recordOpenedSession($session);
        app(\App\Contracts\CashRefundAuthorization::class)->assertFund(DB::connection(), $session);
        return $session;
    }
    /** Caller holds session mutex; current reads avoid stale REPEATABLE READ balances. */
    public function position(SesionCaja $session): array
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Position, \App\Support\CashDemoOperation::Sale, \App\Support\CashDemoOperation::Refund, \App\Support\CashDemoOperation::Close);
        app(CashRefundGate::class)->assertAvailable();
        app(CashDemoBoundary::class)->requireContext(DB::connection(), session: (int) $session->id);
        if (! self::marked($session)) throw new ContabilidadException('Fondo no prospectivo.');
        app(\App\Contracts\CashRefundAuthorization::class)->assertFund(DB::connection(), $session);
        $payments = Pago::where('cash_session_id', $session->id)->orderBy('id')->sharedLock()->get();
        $refunds = CashRefund::where('cash_session_id', $session->id)->orderBy('id')->sharedLock()->get();
        $sources = []; $saleTotals = [];
        foreach ($payments->groupBy('venta_id') as $id => $rows) {
            $sale = Venta::whereKey($id)->sharedLock()->firstOrFail();
            if ((int) $sale->getRawOriginal('cash_refund_version') !== 1 || (int) $sale->getRawOriginal('refund_cash_session_id') !== (int) $session->id
                || ! in_array($sale->status, ['pagada', 'anulada'], true)) throw new ContabilidadException('Libro de fondo con documento incompatible.');
            if ($sale->status === 'anulada' && ! $refunds->contains(fn ($r) => (int) $r->sale_id === (int) $sale->id && $r->state === 'recorded')) throw new ContabilidadException('Anulación del fondo sin salida acreditada.');
            $saleTotals[(int) $sale->id] = M::cents($sale->getRawOriginal('total'));
            foreach (M::payments($rows->map(fn ($p) => $p->getAttributes())->all(), (int) $id, (int) $session->id, M::cents($sale->getRawOriginal('total'))) as $p) $sources[] = $p['delta'];
        }
        $out = [];
        foreach ($refunds as $r) {
            if ($r->state !== 'recorded' || $r->currency !== 'nio' || ! isset($saleTotals[(int) $r->sale_id]) || $saleTotals[(int) $r->sale_id] !== M::cents($r->getRawOriginal('amount')) || D::signed($r->getRawOriginal('fund_delta')) !== -M::cents($r->getRawOriginal('amount'))) throw new ContabilidadException('Salida operativa incompleta.');
            $out[] = D::signed($r->getRawOriginal('fund_delta'));
        }
        return ['cents' => M::available(M::cents($session->getRawOriginal('monto_apertura')), $sources, $out), 'payment_deltas' => $sources, 'refund_deltas' => $out];
    }
}
