<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;

/** A claim is a durable lookup key, NOT a bearer capability. Journal always rereads it. */
final readonly class Claim
{
    public function __construct(public int $runId,public int $operationId,public string $operationUuid,public string $kind,
        public int $generation,public int $ownerId,public string $intentHash){}
}
