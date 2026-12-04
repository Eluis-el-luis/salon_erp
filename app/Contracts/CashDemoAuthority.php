<?php

namespace App\Contracts;

use App\Support\{CashDemoContext, CashDemoScope};
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;
use App\Models\SesionCaja;

/** No operational implementation is registered. A future lab adapter must prove these facts. */
interface CashDemoAuthority
{
    public function scope(Connection $connection): CashDemoScope;
    public function verify(Connection $connection, CashDemoScope $scope): void;
    public function acquire(Connection $connection, CashDemoScope $scope, int $timeout): void;
    public function assertHeld(Connection $connection, CashDemoScope $scope): void;
    public function release(Connection $connection, CashDemoScope $scope): void;
    public function transition(Connection $connection, CashDemoScope $scope, string $state): void;
    public function openedScope(Connection $connection, CashDemoScope $scope, SesionCaja $session): CashDemoScope;
    /** Closed SQL/binding/source contract, including lock-bearing reads, not a table-name allowlist. */
    public function assertQuery(CashDemoContext $context, string $sql, array $bindings): void;
    public function assertModel(CashDemoContext $context, Model $model, string $event): void;
}
