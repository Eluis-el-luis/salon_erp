<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\{Articulo, AsientoContable, ComisionGenerada, CuentaContable, Lote, StockLedger, UnitStockAllocation, UnitStockMovement, Usuario, Venta};
use App\Support\{Cuentas, InventoryDecimal as D, UnitInventoryMath as M};
use Illuminate\Http\Request;
use Illuminate\Support\Facades\{DB, Validator};

/** Contrato prospectivo v1. El caso de uso exterior conserva el commit/rollback. */
class UnitInventoryService
{
    public static function marked(Venta $sale): bool { return $sale->getRawOriginal('unit_inventory_version') !== null; }

    public function validateCreation(Request $request, array $cart, string $status, bool $shared): void
    {
        app(UnitInventoryGate::class)->assertAvailable();
        if (! in_array($request->input('unit_inventory_version'), [1, '1'], true) || $request->draft_id || $shared
            || ! in_array($status, ['pagada', 'emitida'], true) || strtolower($request->input('currency', 'nio')) !== 'nio'
            || $request->input('change_currency', 'nio') !== 'nio' || ! $cart) $this->reject('Creación fuera del contrato prospectivo de unidades.');
        foreach ($request->input('payments', []) as $payment) if (($payment['moneda'] ?? null) !== 'nio') $this->reject('Unidades v1 solo admite NIO.');
        foreach ($cart as $row) if (($row['type'] ?? null) !== 'producto' || ! empty($row['appointment_id']) || ! empty($row['stylist_id']) || M::units($row['quantity']) <= 0) $this->reject('No se admiten partidas mixtas, citas o participantes en unidades v1.');
    }

    public function markNew(Venta $sale): void
    {
        app(UnitInventoryGate::class)->assertAvailable();
        if (! $sale->wasRecentlyCreated || self::marked($sale)) $this->reject('No se convierte historia al contrato de unidades.');
        $sale->forceFill(['unit_inventory_version' => 1])->save();
    }

    private function reject(string $message): never { throw new ContabilidadException($message); }

    private function lockSale(Venta $sale, bool $financialComplete = false): Venta
    {
        app(UnitInventoryGate::class)->assertAvailable();
        $locked = Venta::whereKey($sale->id)->lockForUpdate()->firstOrFail();
        if ((int) $locked->getRawOriginal('unit_inventory_version') !== 1 || $locked->currency !== 'nio'
            || ! in_array($locked->status, ['pagada', 'emitida'], true) || $locked->appointment_id
            || PrestacionCompartidaService::nueva($locked)) $this->reject('Venta incompatible con unidades v1 o ya anulada.');
        $locked->setRelation('detalles', $locked->detalles()->orderBy('id')->sharedLock()->get());
        if ($locked->detalles->isEmpty()) $this->reject('Venta sin partidas acreditadas.');
        foreach ($locked->detalles as $detail) {
            if (! $detail->item_id || $detail->service_id || $detail->stylist_id || $detail->consumption_snapshot || M::units($detail->getRawOriginal('quantity')) <= 0) $this->reject('La venta completa debe contener solo productos ordinarios acreditados.');
        }
        $payments = $locked->pagos()->orderBy('id')->lockForUpdate()->get();
        if ($payments->contains(fn ($p) => $p->moneda !== 'nio')) $this->reject('No se admite pago USD en unidades v1.');
        if ($financialComplete) {
            if ($locked->status === 'emitida' && $payments->isNotEmpty()) $this->reject('Crédito con cobros posteriores fuera del contrato inicial.');
            if ($locked->status === 'pagada') {
                $paid = 0; $change = 0;
                foreach ($payments as $payment) {
                    $value = D::scaled($payment->getRawOriginal('valor_nio'), 2, 999999999999999);
                    if ($payment->tipo === 'pago') $paid = M::addCents($paid, $value);
                    elseif ($payment->tipo === 'vuelto') $change = M::addCents($change, $value);
                    else $this->reject('Libro de pagos original incompatible.');
                }
                if ($paid - $change !== D::signed($locked->getRawOriginal('total'))) $this->reject('El libro de pagos no concilia con la venta original.');
            }
        }
        return $locked;
    }

    private function lockItems(Venta $sale): array
    {
        (new InventarioService)->bloquearUsuarios([auth()->id()]);
        $ids = $sale->detalles->pluck('item_id')->unique()->sort()->values()->all();
        $items = (new InventarioService)->bloquearArticulos($ids);
        if ($items->count() !== count($ids)) $this->reject('Artículo no disponible; requiere conciliación.');
        $states = [];
        foreach ($ids as $id) {
            $item = $items[$id];
            if ($item->is_fractionable || $item->type !== 'producto_venta' || $item->inventory_representation_version !== null
                || D::stored($item->getRawOriginal('current_volume') ?? '0') !== 0) $this->reject('Solo reventa ordinaria no fraccionable, sin representación V2.');
            $lots = Lote::where('item_id', $id)->orderBy('fecha_entrada')->orderBy('id')->lockForUpdate()->get();
            $lotUnits = 0;
            foreach ($lots as $lot) {
                $available = M::units($lot->getRawOriginal('cantidad_disponible'));
                if ($available > M::units($lot->getRawOriginal('cantidad_entrada')) || $lot->inventory_representation_version !== null) $this->reject('Lote incompatible con unidades ordinarias.');
                $lotUnits += $available;
            }
            $last = StockLedger::where('item_id', $id)->orderByDesc('id')->lockForUpdate()->first();
            $units = M::units($item->getRawOriginal('existencia_actual'));
            if (! $last || $last->volumen !== null || $last->saldo_volumen !== null || $last->inventory_representation_version !== null
                || M::units($last->getRawOriginal('saldo_cantidad')) !== $units || $units !== $lotUnits) $this->reject('Artículo, lotes y kárdex no conciliados.');
            $position = M::position($units, D::signed($last->getRawOriginal('saldo_valor')));
            if (D::scaled($item->getRawOriginal('costo_promedio'), 6, 999999999999999) !== D::scaled($position['average'], 6, 999999999999999)) $this->reject('Promedio del artículo no concilia con el saldo monetario.');
            $states[$id] = ['item' => $item, 'lots' => $lots, 'position' => $position];
        }
        return $states;
    }

    /** Solo ventas marcadas al crearse; no genera asignaciones retrospectivas. */
    public function consume(Venta $sale): array
    {
        $sale = $this->lockSale($sale); $states = $this->lockItems($sale);
        if (UnitStockMovement::where('sale_id', $sale->id)->lockForUpdate()->get()->isNotEmpty()
            || StockLedger::where('referencia_tipo', 'venta')->where('referencia_id', $sale->id)->lockForUpdate()->get()->isNotEmpty()) $this->reject('La venta ya tiene consumo; no se reconstruyen asignaciones.');
        $account = CuentaContable::where('codigo', Cuentas::codigo('inventario_mercaderia'))->sharedLock()->firstOrFail();
        $demand = [];
        foreach ($sale->detalles as $detail) $demand[$detail->item_id] = ($demand[$detail->item_id] ?? 0) + M::units($detail->getRawOriginal('quantity'));
        foreach ($demand as $id => $quantity) if ($quantity > $states[$id]['position']['units']) $this->reject('Existencias insuficientes para la venta completa.');
        $critical = [];
        foreach ($sale->detalles as $detail) {
            $s = &$states[$detail->item_id]; $quantity = M::units($detail->getRawOriginal('quantity'));
            $output = M::output($quantity, $s['position']['units'], $s['position']['cents']);
            $remaining = $quantity; $changes = [];
            foreach ($s['lots'] as $lot) {
                $before = M::units($lot->getRawOriginal('cantidad_disponible')); $take = min($remaining, $before);
                if ($take) $changes[] = [$lot, $before, $before - $take, -$take];
                $remaining -= $take; if (! $remaining) break;
            }
            if ($remaining) $this->reject('Cobertura FIFO insuficiente.');
            $shares = M::shares($output['cents'], array_map(fn ($c) => -$c[3], $changes));
            $movement = $this->append($s['item'], $sale, $detail->id, -$quantity, -$output['cents'], $output['cost'], $output['after'], (int) $account->id, null);
            foreach ($changes as $n => [$lot, $before, $after, $delta]) {
                $lot->cantidad_disponible = $after; $lot->save();
                $this->allocate($movement, $lot, $before, $after, $delta, -$shares[$n], null);
            }
            $s['position'] = $output['after'];
            if ($s['item']->stockCritico()) $critical[$s['item']->id] = $s['item']->producto;
            unset($s);
        }
        return $critical;
    }

    private function append(Articulo $item, Venta $sale, int $detail, int $quantity, int $cents, string $cost, array $position, int $account, ?UnitStockMovement $source): UnitStockMovement
    {
        $ledger = StockLedger::create([
            'item_id' => $item->id, 'fecha' => now(), 'movimiento' => $source ? 'entrada' : 'salida',
            'origen' => $source ? StockLedger::ORIGEN_REVERSION_VENTA : StockLedger::ORIGEN_VENTA,
            'referencia_tipo' => 'venta', 'referencia_id' => $sale->id, 'cantidad' => (string) $quantity.'.0000',
            'volumen' => null, 'costo_unitario' => $cost, 'valor' => D::text($cents), 'saldo_cantidad' => (string) $position['units'].'.0000',
            'saldo_volumen' => null, 'saldo_valor' => D::text($position['cents']), 'costo_promedio' => $position['average'],
            'usuario_id' => auth()->id(), 'notas' => 'unit-inventory-v1; detail='.$detail,
        ]);
        $movement = UnitStockMovement::create(['stock_ledger_entry_id' => $ledger->id, 'sale_id' => $sale->id, 'sale_detail_id' => $detail,
            'item_id' => $item->id, 'quantity_delta' => $quantity, 'value_delta' => D::text($cents), 'inventory_account_id' => $account,
            'reverses_movement_id' => $source?->id]);
        $item->existencia_actual = $position['units']; $item->costo_promedio = $position['average']; $item->save();
        return $movement;
    }

    private function allocate(UnitStockMovement $movement, Lote $lot, int $before, int $after, int $quantity, int $cents, ?UnitStockAllocation $source): void
    {
        UnitStockAllocation::create(['unit_movement_id' => $movement->id, 'sale_id' => $movement->sale_id, 'sale_detail_id' => $movement->sale_detail_id,
            'item_id' => $movement->item_id, 'lote_id' => $lot->id, 'units_before' => $before, 'units_after' => $after,
            'units_delta' => $quantity, 'value_delta' => D::text($cents), 'reverses_allocation_id' => $source?->id]);
    }

    /** La creación tampoco confirma si el emisor vigente difiere en centavos. */
    public function verifyAppliedAccounting(Venta $sale): void
    {
        $sale = $this->lockSale($sale, true);
        $sources = UnitStockMovement::where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        if ($sources->count() !== $sale->detalles->count()) $this->reject('Contabilización sin cobertura de unidades.');
        $costs = [];
        foreach ($sources as $source) {
            if ($source->reverses_movement_id !== null) $this->reject('La venta ya fue invertida.');
            $value = D::signed($source->getRawOriginal('value_delta'));
            if ($value > 0) $this->reject('Fuente monetaria inválida.');
            $costs[(int) $source->inventory_account_id] = M::addCents($costs[(int) $source->inventory_account_id] ?? 0, -$value);
        }
        $this->originalJournals($sale, $costs);
    }

    /** No representa desembolso: usa la reversa contable existente y conserva pagos. */
    public function annul(Venta $sale, Request $request, int $supervisor): void
    {
        if ($sale->getRawOriginal('cash_refund_version') !== null) app(CashRefundService::class)->assertCoordinated($sale);
        $sale = $this->lockSale($sale, true);
        if ($sale->getRawOriginal('cash_refund_version') !== null) app(CashRefundService::class)->assertCoordinated($sale);
        if ($sale->getRawOriginal('unit_return_evidence') !== null) $this->reject('La restitución ya está documentada.');
        $data = Validator::make($request->all(), [
            'unit_return_version' => 'required|integer|in:1', 'inventory_intent' => 'required|in:devolucion_completa',
            'verification_reference' => 'required|string|max:160', 'verification_description' => 'required|string|min:10|max:2000',
            'verified_on' => 'required|date_format:Y-m-d|before_or_equal:today', 'verification_confirmed' => 'required|accepted',
            'motivo' => 'required|string|min:5|max:255',
            'original_movement_ids' => 'prohibited', 'original_allocation_ids' => 'prohibited', 'lote_id' => 'prohibited',
            'cost' => 'prohibited', 'amount' => 'prohibited',
        ])->validate();
        $authority = Usuario::whereKey($supervisor)->sharedLock()->firstOrFail();
        if (! auth()->id() || ! $authority->is_active || ! in_array($authority->role, config('salon.seguridad.roles_supervisor', []), true)) $this->reject('Supervisor no autorizado para documentar recepción.');
        $states = $this->lockItems($sale);
        $commissions = ComisionGenerada::where('venta_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        if ($commissions->contains(fn ($c) => $c->estado === 'pagada')) $this->reject('Las comisiones ya fueron pagadas.');
        $sources = UnitStockMovement::where('sale_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        $ledger = StockLedger::where('referencia_tipo', 'venta')->where('referencia_id', $sale->id)->orderBy('id')->lockForUpdate()->get();
        if ($sources->count() !== $sale->detalles->count() || $ledger->count() !== $sources->count()) $this->reject('Faltan fuentes completas o existe inversión previa.');
        $details = $sale->detalles->keyBy('id'); $seen = []; $seenEntries = []; $plan = []; $costs = [];
        foreach ($sources as $source) {
            $detail = $details->get($source->sale_detail_id); $entry = $ledger->firstWhere('id', $source->stock_ledger_entry_id);
            if (! $detail || isset($seen[$detail->id]) || ! $entry || isset($seenEntries[$entry->id]) || $source->reverses_movement_id !== null
                || (int) $source->item_id !== (int) $detail->item_id || (int) $entry->item_id !== (int) $detail->item_id
                || $entry->origen !== 'venta' || $entry->movimiento !== 'salida' || $entry->volumen !== null) $this->reject('Fuente de unidades incompatible.');
            $quantity = M::units($detail->getRawOriginal('quantity')); $value = D::signed($entry->getRawOriginal('valor'));
            if (M::signedUnits($entry->getRawOriginal('cantidad')) !== -$quantity || M::signedUnits($source->getRawOriginal('quantity_delta')) !== -$quantity
                || $value > 0 || D::signed($source->getRawOriginal('value_delta')) !== $value) $this->reject('Cantidad/valor histórico no conciliados.');
            $allocations = $source->allocations()->lockForUpdate()->get(); $sumQ = 0; $sumV = 0; $lotsSeen = [];
            foreach ($allocations as $a) {
                $q = M::signedUnits($a->getRawOriginal('units_delta')); $v = D::signed($a->getRawOriginal('value_delta'));
                $lot = $states[$detail->item_id]['lots']->firstWhere('id', $a->lote_id);
                if (! $lot || isset($lotsSeen[$lot->id]) || $a->reverses_allocation_id !== null || $q >= 0 || $v > 0
                    || (int) $a->item_id !== (int) $source->item_id || (int) $a->sale_id !== (int) $sale->id || (int) $a->sale_detail_id !== (int) $detail->id
                    || M::units($a->getRawOriginal('units_after')) - M::units($a->getRawOriginal('units_before')) !== $q
                    || UnitStockAllocation::where('reverses_allocation_id', $a->id)->lockForUpdate()->get()->isNotEmpty()) $this->reject('Asignación incompleta, contradictoria o ya invertida.');
                $lotsSeen[$lot->id] = true; $sumQ += $q; $sumV = -M::addCents(-$sumV, -$v);
            }
            if ($sumQ !== -$quantity || $sumV !== $value || $allocations->isEmpty()
                || UnitStockMovement::where('reverses_movement_id', $source->id)->lockForUpdate()->get()->isNotEmpty()) $this->reject('Cobertura o unicidad del origen inválida.');
            $seen[$detail->id] = true; $seenEntries[$entry->id] = true;
            $costs[(int) $source->inventory_account_id] = M::addCents($costs[(int) $source->inventory_account_id] ?? 0, -$value);
            $plan[] = [$source, $entry, $allocations];
        }
        $originals = $this->originalJournals($sale, $costs);
        // Validación completa anterior a la primera escritura. Los límites se vuelven a comprobar al aplicar.
        $lotReturns = []; $unitReturns = []; $valueReturns = [];
        foreach ($plan as [$source, $entry, $allocations]) {
            $unitReturns[$source->item_id] = ($unitReturns[$source->item_id] ?? 0) - M::signedUnits($entry->getRawOriginal('cantidad'));
            $valueReturns[$source->item_id] = M::addCents($valueReturns[$source->item_id] ?? 0, -D::signed($entry->getRawOriginal('valor')));
            foreach ($allocations as $a) $lotReturns[$a->lote_id] = ($lotReturns[$a->lote_id] ?? 0) - M::signedUnits($a->getRawOriginal('units_delta'));
        }
        foreach ($states as $id => $s) {
            M::position($s['position']['units'] + $unitReturns[$id], $s['position']['cents'] + $valueReturns[$id]);
            foreach ($s['lots'] as $lot) if (M::units($lot->getRawOriginal('cantidad_disponible')) + ($lotReturns[$lot->id] ?? 0) > M::units($lot->getRawOriginal('cantidad_entrada'))) $this->reject('La recepción excede la cantidad acreditada del lote.');
        }
        $inverseIds = [];
        foreach (array_reverse($plan) as [$source, $entry, $allocations]) {
            $s = &$states[$source->item_id]; $quantity = -M::signedUnits($entry->getRawOriginal('cantidad')); $cents = -D::signed($entry->getRawOriginal('valor'));
            $position = M::position($s['position']['units'] + $quantity, $s['position']['cents'] + $cents);
            $inverse = $this->append($s['item'], $sale, (int) $source->sale_detail_id, $quantity, $cents, $entry->getRawOriginal('costo_unitario'), $position, (int) $source->inventory_account_id, $source);
            foreach ($allocations as $a) {
                $lot = $s['lots']->firstWhere('id', $a->lote_id); $before = M::units($lot->getRawOriginal('cantidad_disponible'));
                $delta = -M::signedUnits($a->getRawOriginal('units_delta')); $lot->cantidad_disponible = $before + $delta; $lot->save();
                $this->allocate($inverse, $lot, $before, $before + $delta, $delta, -D::signed($a->getRawOriginal('value_delta')), $a);
            }
            $inverseIds[] = $inverse->id; $s['position'] = $position; unset($s);
        }
        app(ContabilidadService::class)->reversarVenta($sale, trim($data['motivo']));
        $reversals = $this->verifyMirrors($originals);
        ComisionGenerada::where('venta_id', $sale->id)->where('estado', 'pendiente')->update(['estado' => 'anulada']);
        $sale->forceFill(['status' => 'anulada', 'anulada_at' => now(), 'anulada_por' => auth()->id(), 'motivo_anulacion' => trim($data['motivo']), 'payload_aprobacion' => null,
            'unit_return_evidence' => ['version' => 1, 'intent' => 'devolucion_completa', 'sale_id' => $sale->id, 'actor_id' => auth()->id(), 'supervisor_id' => $supervisor,
                'verification' => array_intersect_key($data, array_flip(['verification_reference', 'verification_description', 'verified_on', 'verification_confirmed'])),
                'recorded_at' => now()->toIso8601String(), 'original_movement_ids' => $sources->modelKeys(), 'inverse_movement_ids' => $inverseIds,
                'original_journal_ids' => array_keys($originals), 'inverse_journal_ids' => $reversals, 'refund_disbursed' => false]])->save();
    }

    private function originalJournals(Venta $sale, array $expected): array
    {
        $headers = AsientoContable::where('referencia_id', $sale->id)->whereIn('modulo_origen', ['ventas', 'inventario'])->orderBy('id')->lockForUpdate()->get();
        $cost = CuentaContable::where('codigo', Cuentas::codigo('costo_mercaderia'))->sharedLock()->firstOrFail();
        $asset = CuentaContable::where('codigo', Cuentas::codigo('inventario_mercaderia'))->sharedLock()->firstOrFail();
        if (array_keys($expected) !== [(int) $asset->id]) $this->reject('Clasificación histórica incompatible; no se sustituye la cuenta de origen.');
        $originals = []; $seenCost = false; $seenIncome = false;
        foreach ($headers as $header) {
            $lines = DB::table('detalle_asientos')->where('asiento_id', $header->id)->orderBy('id')->lockForUpdate()->get()->all();
            $d = 0; $h = 0;
            foreach ($lines as $line) { $d = M::addCents($d, D::scaled($line->debe, 2, 999999999999999)); $h = M::addCents($h, D::scaled($line->haber, 2, 999999999999999)); }
            if (! $lines || $d !== $h || $header->estado !== 'contabilizado') $this->reject('Asiento original inválido.');
            $suffix = str_pad((string) $sale->id, 5, '0', STR_PAD_LEFT);
            if ($header->modulo_origen === 'inventario') {
                if ($seenCost || $header->numero_asiento !== 'CMV-'.$suffix || count($lines) !== 2) $this->reject('CMV original ambiguo o repetido.');
                $vector = [(int) $cost->id => [$expected[$asset->id], 0], (int) $asset->id => [0, $expected[$asset->id]]];
                foreach ($lines as $line) {
                    if (! isset($vector[$line->cuenta_id]) || $vector[$line->cuenta_id] !== [D::signed($line->debe), D::signed($line->haber)]) $this->reject('CMV y valor histórico de unidades no concilian.');
                    unset($vector[$line->cuenta_id]);
                }
                if ($vector) $this->reject('Falta contrapartida original de inventario.');
                $seenCost = true;
            } elseif ($seenIncome || $header->numero_asiento !== 'ING-'.$suffix) $this->reject('Ingreso/cobro original fuera del contrato completo.');
            else {
                if (array_filter($lines, fn ($l) => in_array((int) $l->cuenta_id, [(int) $cost->id, (int) $asset->id], true))) $this->reject('Ingreso contiene inventario/costo inesperado.');
                $seenIncome = true;
            }
            $nio = DB::table('monedas')->where('codigo', 'NIO')->sharedLock()->first();
            if (! $nio || array_filter($lines, fn ($l) => (int) $l->moneda_id !== (int) $nio->id)) $this->reject('Asiento fuera de NIO.');
            $originals[(int) $header->id] = ['header' => $header, 'lines' => $lines];
        }
        if (! $seenIncome || (array_sum($expected) > 0 && ! $seenCost)) $this->reject('Faltan ingreso o CMV originales.');
        return $originals;
    }

    private function verifyMirrors(array $originals): array
    {
        $ids = [];
        foreach ($originals as $id => $source) {
            $mirrors = AsientoContable::where('numero_asiento', 'REV-'.$source['header']->numero_asiento)->lockForUpdate()->get();
            if ($mirrors->count() !== 1 || (int) $mirrors[0]->referencia_id !== (int) $source['header']->referencia_id) $this->reject('Falta reversa única de origen.');
            $lines = DB::table('detalle_asientos')->where('asiento_id', $mirrors[0]->id)->orderBy('id')->lockForUpdate()->get()->all();
            if (count($lines) !== count($source['lines'])) $this->reject('Reversa incompleta.');
            $normalize = static fn ($l, $inverse) => [(int) $l->cuenta_id, (int) $l->moneda_id, D::signed($inverse ? $l->haber : $l->debe), D::signed($inverse ? $l->debe : $l->haber)];
            $expected = array_map(fn ($l) => $normalize($l, true), $source['lines']); $actual = array_map(fn ($l) => $normalize($l, false), $lines);
            sort($expected); sort($actual);
            if ($actual !== $expected) $this->reject('La reversa no invierte exactamente las cuentas/centavos originales.');
            $ids[] = $mirrors[0]->id;
        }
        return $ids;
    }

    /** Gancho mínimo: la compra conserva su valor, el artículo deriva promedio del ledger. */
    public function synchronizePurchase(Articulo $item, $line): void
    {
        app(UnitInventoryGate::class)->assertAvailable();
        $last = StockLedger::where('item_id', $item->id)->orderByDesc('id')->lockForUpdate()->firstOrFail();
        if ($last->origen !== 'compra' || D::signed($last->getRawOriginal('valor')) !== D::signed($line->getRawOriginal('valor_neto'))) $this->reject('Compra redondeada no concilia con su valor documental.');
        $position = M::position(M::units($last->getRawOriginal('saldo_cantidad')), D::signed($last->getRawOriginal('saldo_valor')));
        if (M::units($item->getRawOriginal('existencia_actual')) !== $position['units']) $this->reject('Compra física no concilia con el kárdex.');
        $item->costo_promedio = $position['average']; $item->save();
    }
}
