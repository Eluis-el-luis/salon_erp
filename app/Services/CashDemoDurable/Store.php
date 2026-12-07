<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;

interface Store
{
    public function connection():\Illuminate\Database\Connection;
    public function serverUuid():string;
    public function insertRun(array $values):array;
    public function insertOperation(array $values):array;
    public function run(int $id,bool $lock=false):array;
    public function operation(int $id,bool $lock=false):array;
    /** Compare ALL supplied previous fields; return affected rows. No internal commit. */
    public function casRun(int $id,array $expected,array $changes):int;
    public function casOperation(int $id,array $expected,array $changes):int;
}
