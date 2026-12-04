<?php

namespace App\Services;

use App\Contracts\CashRefundAuthorization;
use App\Exceptions\ContabilidadException;
use Illuminate\Support\Facades\DB;

final class CashRefundGate
{
    public function assertAvailable(): void
    {
        if (config('salon.cash_refund.enabled', false) !== true || ! app()->environment('testing') || ! app()->bound(CashRefundAuthorization::class)) {
            throw new ContabilidadException('Reembolso de efectivo deshabilitado: requiere capacidad técnica y fondo exclusivo verificados.');
        }
        if (config('salon.inventory_fractional_v2', false) === true || config('salon.shared_services.enabled', false) === true || config('salon.shared_services.sql_verified', false) === true) throw new ContabilidadException('F1c no comparte capacidad con H03/H04-B/H06.');
        app(UnitInventoryGate::class)->assertAvailable();
        app(CashDemoBoundary::class)->requireContext(DB::connection());
        app(CashRefundAuthorization::class)->assertFor(DB::connection());
    }
}
