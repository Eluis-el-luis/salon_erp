<?php

namespace App\Contracts;

use Illuminate\Database\Connection;
use App\Models\SesionCaja;

/** No business provider: identity, installed schema and exclusive fund writers must be proven. */
interface CashRefundAuthorization
{
    public function assertFor(Connection $connection): void;
    /** Must prove this actual fund's identity and exclusion of untracked writers. */
    public function assertFund(Connection $connection, SesionCaja $session): void;
}
