<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;
use Illuminate\Database\Connection;

/** No operational implementation is registered. Identity + actual exclusion + lock proof. */
interface Environment
{
    public function assertFor(Connection $connection,TargetProfile $profile,bool $transaction):void;
    public function assertOwner(int $owner):void;
    public function assertPostconditions(Context $context,array $result):void;
    public function assertWriterTerminated(array $operation):void;
    public function rollbackProven(array $operation):bool;
    public function release(Connection $connection):void;
}
