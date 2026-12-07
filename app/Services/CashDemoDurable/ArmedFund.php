<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;

final readonly class ArmedFund
{
    public function __construct(public int $runId,public string $runIdUuid,public int $ownerId,public int $sessionId,public int $generation)
    {Protocol::require($sessionId>0,'A real committed session is required');}
}
