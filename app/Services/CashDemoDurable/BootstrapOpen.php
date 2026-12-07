<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;

final readonly class BootstrapOpen
{
    public ?int $sessionId;
    public function __construct(public int $runId,public string $runIdUuid,public int $ownerId){$this->sessionId=null;}
}
