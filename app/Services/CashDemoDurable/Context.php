<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;
use Illuminate\Database\Connection;

final class Context
{
    public readonly \App\Support\CashDemoOperation $operation;
    public readonly int $actorId;
    private ?int $createdSession=null;
    private ?array $result=null;
    private bool $invalid=false;
    private bool $finalized=false;
    public function __construct(public readonly Claim $claim,public readonly BootstrapOpen|ArmedFund $scope,
        public readonly Connection $connection,public readonly object $pdo,public readonly string $transactionOwner,private readonly object $key)
    {$this->operation=$this->operation();$this->actorId=$claim->ownerId;}
    public function operation():\App\Support\CashDemoOperation{return \App\Support\CashDemoOperation::from(strtolower($this->claim->kind));}
    public function createdSession():?int{return$this->createdSession;}
    public function result():?array{return$this->result;}
    public function invalid():bool{return$this->invalid;}
    public function finalized():bool{return$this->finalized;}
    public function setSession(int $id,object $key):void{Protocol::require($key===$this->key,'Private context key');$this->createdSession=$id;}
    public function setResult(array $r,object $key):void{Protocol::require($key===$this->key,'Private context key');$this->result=$r;}
    public function invalidate(object $key):void{Protocol::require($key===$this->key,'Private context key');$this->invalid=true;}
    public function confirm(object $key):void{Protocol::require($key===$this->key,'Private context key');$this->finalized=true;}
}
