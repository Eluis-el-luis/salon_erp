<?php

namespace App\Support;

use Illuminate\Database\Connection;

/** Identity of this object is checked against the coordinator's private active context. */
final readonly class CashDemoContext
{
    public function __construct(
        public CashDemoScope $scope, public Connection $connection, public object $pdo,
        public CashDemoOperation $operation, public int $actorId, public string $state,
        public string $transactionOwner,
    ) {}
}
