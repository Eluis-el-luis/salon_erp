<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\{AsientoContable, CashRefund, CashRefundPayment, DetalleAsiento, Pago, SesionCaja, Usuario, Venta};
use App\Support\{CashRefundMath as M, InventoryDecimal as D};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Validator};

/** No commit: the sale controller owns physical return, accounting and cash proof. */
class CashRefundService
{
    private ?int $coordinatedSale = null;
    public function prepareCreation(Request $request): SesionCaja
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Sale);
        app(CashRefundGate::class)->assertAvailable();
        $v = Validator::make($request->all(), ['cash_refund_version' => 'required|integer|in:1', 'refund_cash_session_id' => 'required|integer|min:1'])->validate();
        if ((int) $request->input('unit_inventory_version') !== 1 || $request->draft_id || $request->input('action') !== 'pagar') throw new ContabilidadException('Solo creación F1b nueva y pagada admite reembolso prospectivo.');
        $session = app(CashRefundFunds::class)->lock((int) $v['refund_cash_session_id'], [auth()->id()]);
        if ($session->estado !== 'abierta' || (int) $session->user_id !== (int) auth()->id()) throw new ContabilidadException('Caja incompatible con el actor de cobro.');
        return $session;
    }
    public function markNew(Venta $sale, SesionCaja $session): void
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Sale);
        app(CashRefundGate::class)->assertAvailable();
        app(CashDemoBoundary::class)->requireContext(DB::connection(), \App\Support\CashDemoOperation::Sale, (int) $session->id);
        if (! $sale->wasRecentlyCreated || (int) $sale->getRawOriginal('unit_inventory_version') !== 1 || $sale->status !== 'pagada' || $sale->currency !== 'nio'
            || $sale->getRawOriginal('cash_refund_version') !== null || (int) $sale->cashier_id !== (int) $session->user_id) throw new ContabilidadException('No se convierte historia al contrato de reembolso.');
        $sale->forceFill(['cash_refund_version' => 1, 'refund_cash_session_id' => $session->id])->save();
    }
    public function assertCoordinated(Venta $sale): void
    {
        app(CashRefundGate::class)->assertAvailable();
        if ($this->coordinatedSale !== (int) $sale->id) throw new ContabilidadException('La venta exige anulación y reembolso atómicos; no se permite una reversa sin desembolso documentado.');
    }
    private function evidence(Request $r): array
    {
        $d = Validator::make($r->all(), [
            'cash_refund_version' => 'required|integer|in:1', 'refund_operation_id' => 'required|uuid', 'refund_reference' => 'required|string|min:5|max:160',
            'refund_recipient' => 'required|string|min:5|max:255', 'refund_confirmed' => 'required|accepted', 'refund_mode' => 'required|in:synthetic',
            'motivo' => 'required|string|min:5|max:255', 'unit_return_version' => 'required|integer|in:1', 'inventory_intent' => 'required|in:devolucion_completa',
            'verification_reference' => 'required|string|min:5|max:160', 'verification_description' => 'required|string|min:10|max:2000',
            'verified_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'verification_confirmed' => 'required|accepted',
            'amount' => 'prohibited', 'cost' => 'prohibited', 'lote_id' => 'prohibited', 'original_movement_ids' => 'prohibited', 'original_allocation_ids' => 'prohibited',
            'refund_amount' => 'prohibited', 'refund_cash_session_id' => 'prohibited',
        ])->validate();
        foreach ($d as $k => $v) $d[$k] = is_string($v) ? trim($v) : $v;
        $d['refund_operation_id'] = strtolower($d['refund_operation_id']);
        $d['refund_confirmed'] = $d['verification_confirmed'] = true;
        $d['cash_refund_version'] = $d['unit_return_version'] = 1;
        return $d;
    }
    private function mirror(Venta $sale, int $sessionAccount, int $amount): int
    {
        $suffix = str_pad((string) $sale->id, 5, '0', STR_PAD_LEFT);
        $original = AsientoContable::where('numero_asiento', 'ING-'.$suffix)->lockForUpdate()->firstOrFail();
        $reverse = AsientoContable::where('numero_asiento', 'REV-ING-'.$suffix)->lockForUpdate()->firstOrFail();
        if ((int) $original->referencia_id !== (int) $sale->id || (int) $reverse->referencia_id !== (int) $sale->id || $original->estado !== 'contabilizado' || $reverse->estado !== 'contabilizado') throw new ContabilidadException('Asientos originales/reversa incompatibles.');
        $o = DetalleAsiento::where('asiento_id', $original->id)->orderBy('id')->lockForUpdate()->get();
        $r = DetalleAsiento::where('asiento_id', $reverse->id)->orderBy('id')->lockForUpdate()->get();
        $vector = static function ($lines, bool $flip): array {
            $v = []; $d = 0; $h = 0;
            foreach ($lines as $line) { $a = M::cents($line->getRawOriginal('debe')); $b = M::cents($line->getRawOriginal('haber')); $d = M::sum($d, $a); $h = M::sum($h, $b); $v[] = [(int) $line->cuenta_id, (int) $line->moneda_id, $flip ? $b : $a, $flip ? $a : $b]; }
            if (! $v || $d !== $h) throw new ContabilidadException('Reversa de ingreso desequilibrada.');
            sort($v); return $v;
        };
        if ($vector($o, true) !== $vector($r, false)) throw new ContabilidadException('La reversa no invierte exactamente el ingreso original.');
        $currency = \App\Models\Moneda::where('codigo', 'NIO')->sharedLock()->firstOrFail();
        $originalCash = $o->filter(fn ($l) => (int) $l->cuenta_id === $sessionAccount);
        $reverseCash = $r->filter(fn ($l) => (int) $l->cuenta_id === $sessionAccount);
        $net = static function ($lines): int {
            $value = 0;
            foreach ($lines as $line) $value = M::sum($value, M::sum(M::cents($line->getRawOriginal('debe')), -M::cents($line->getRawOriginal('haber'))));
            return $value;
        };
        // Keep the complete multiset above: equal net amounts alone do not prove a mirror.
        // Payment and change legitimately occupy different lines of the same cash account.
        $payments = Pago::where('venta_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        $sources = M::payments($payments->map(fn ($p) => $p->getAttributes())->all(), (int) $sale->id,
            (int) $sale->getRawOriginal('refund_cash_session_id'), $amount);
        $paidNet = 0;
        foreach ($sources as $source) $paidNet = M::sum($paidNet, $source['delta']);
        if ($originalCash->isEmpty() || $reverseCash->isEmpty()
            || $o->contains(fn ($l) => (int) $l->moneda_id !== (int) $currency->id)
            || $r->contains(fn ($l) => (int) $l->moneda_id !== (int) $currency->id)
            || $paidNet !== $amount || $net($originalCash) !== $paidNet || $net($reverseCash) !== -$paidNet) {
            throw new ContabilidadException('La cuenta/fondo original no concilia con el reembolso NIO.');
        }
        return (int) $reverse->id;
    }
    public function annul(int $saleId, Request $request, int $supervisor): CashRefund
    {
        \App\Services\CashDemoBoundary::entry(\App\Support\CashDemoOperation::Refund);
        app(CashRefundGate::class)->assertAvailable(); $data = $this->evidence($request);
        // Unlocked hint is only for mutex discovery; every field is revalidated under locks.
        $hint = Venta::findOrFail($saleId);
        if ((int) $hint->getRawOriginal('cash_refund_version') !== 1 || ! $hint->getRawOriginal('refund_cash_session_id')) throw new ContabilidadException('Venta sin origen prospectivo de efectivo; no hay reembolso heredado.');
        $session = app(CashRefundFunds::class)->lock((int) $hint->getRawOriginal('refund_cash_session_id'), [auth()->id(), $supervisor, $hint->cashier_id]);
        $sale = Venta::whereKey($saleId)->lockForUpdate()->firstOrFail();
        $authority = Usuario::whereKey($supervisor)->sharedLock()->firstOrFail();
        if (! $authority->is_active || ! in_array($authority->role, config('salon.seguridad.roles_supervisor', []), true) || ! auth()->id()) throw new ContabilidadException('Supervisor no autorizado para el reembolso.');
        if ((int) $sale->getRawOriginal('refund_cash_session_id') !== (int) $session->id || (int) $sale->getRawOriginal('cash_refund_version') !== 1 || (int) $sale->getRawOriginal('unit_inventory_version') !== 1
            || $sale->currency !== 'nio' || (int) $sale->cashier_id !== (int) $session->user_id || (int) auth()->id() !== (int) $session->user_id) throw new ContabilidadException('El fondo/cajero de cobro no es el fondo de devolución.');
        $fingerprint = hash('sha256', json_encode([$saleId, (int) $session->id, (int) auth()->id(), $supervisor, $data], JSON_THROW_ON_ERROR));
        $existing = CashRefund::where('sale_id', $saleId)->lockForUpdate()->first();
        if ($existing) {
            if ($existing->operation_id !== $data['refund_operation_id'] || $existing->fingerprint !== $fingerprint || $existing->state !== 'recorded' || $sale->status !== 'anulada') throw new ContabilidadException('Identidad de devolución conflictiva o incompleta.');
            return $existing; // replay: no inventory, no accounting and no second cash exit.
        }
        if (CashRefund::where('operation_id', $data['refund_operation_id'])->lockForUpdate()->first()) throw new ContabilidadException('Identidad de devolución utilizada en otra venta.');
        if ($session->estado !== 'abierta' || $sale->status !== 'pagada' || $sale->getRawOriginal('unit_return_evidence') !== null) throw new ContabilidadException('Caja cerrada o venta fuera del contrato de devolución inmediata.');
        $payments = Pago::where('venta_id', $saleId)->orderBy('id')->lockForUpdate()->get();
        $amount = M::cents($sale->getRawOriginal('total'));
        $sources = M::payments($payments->map(fn ($p) => $p->getAttributes())->all(), $saleId, (int) $session->id, $amount);
        $available = app(CashRefundFunds::class)->position($session)['cents'];
        if ($available < $amount) throw new ContabilidadException('Efectivo insuficiente en el fondo de cobro original.');
        $account = app(FondosService::class)->cuentaContableNio($session);
        $this->coordinatedSale = $saleId;
        try { app(UnitInventoryService::class)->annul($sale, $request, $supervisor); }
        finally { $this->coordinatedSale = null; }
        $sale = Venta::whereKey($saleId)->lockForUpdate()->firstOrFail();
        $reverse = $this->mirror($sale, $account, $amount);
        $receipt = CashRefund::create(['operation_id' => $data['refund_operation_id'], 'fingerprint' => $fingerprint, 'sale_id' => $saleId, 'cash_session_id' => $session->id,
            'amount' => D::text($amount), 'currency' => 'nio', 'actor_id' => auth()->id(), 'supervisor_id' => $supervisor, 'reference' => $data['refund_reference'], 'reason' => $data['motivo'],
            'income_reversal_id' => $reverse, 'state' => 'prepared', 'fund_delta' => null, 'disbursed_at' => null, 'delivery_evidence' => null]);
        foreach ($sources as $s) CashRefundPayment::create(['refund_id' => $receipt->id, 'sale_id' => $saleId, 'cash_session_id' => $session->id, 'payment_id' => $s['id'], 'original_delta' => D::text($s['delta'])]);
        $receipt->forceFill(['state' => 'recorded', 'fund_delta' => D::text(-$amount), 'disbursed_at' => now(), 'delivery_evidence' => ['version' => 1, 'mode' => 'synthetic',
            'recipient' => $data['refund_recipient'], 'reference' => $data['refund_reference'], 'confirmed' => true, 'actor_id' => auth()->id(), 'supervisor_id' => $supervisor, 'recorded_at' => now()->toIso8601String(), 'business_verified' => false]])->save();
        $evidence = $sale->unit_return_evidence;
        $evidence['refund_disbursed'] = true;
        $evidence['refund'] = ['version' => 1, 'receipt_id' => $receipt->id, 'operation_id' => $receipt->operation_id, 'mode' => 'synthetic', 'business_verified' => false];
        $sale->forceFill(['unit_return_evidence' => $evidence])->save();
        if (app(CashRefundFunds::class)->position($session)['cents'] !== $available - $amount) throw new ContabilidadException('El fondo no refleja una única salida de efectivo.');
        return $receipt;
    }
}
