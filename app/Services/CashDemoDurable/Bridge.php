<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;
use App\Models\SesionCaja;
use App\Support\CashDemoOperation;
use Illuminate\Database\{Connection,Eloquent\Model};

/** Explicit lab injection only. No provider binds this bridge in normal application. */
final class Bridge
{
    public function __construct(private readonly Journal $journal,private readonly ClosedContract $contract){}
    // Injection engages the fence even BETWEEN operations or after context loss.
    // It does not authorize anything: context() still fails closed.
    public function active():bool{return true;}
    public function context(Connection $connection,?CashDemoOperation $operation=null,?int $session=null):Context
    {
        $c=$this->journal->context();Protocol::require($connection===$c->connection&&($operation===null||$c->operation()===$operation)
            &&($session===null||$session===($c->createdSession()??$c->scope->sessionId)),'Durable operation/fund/connection mismatch');return$c;
    }
    public function bindSession(SesionCaja $s):void{$this->journal->bindSession($s);}
    public function query(Connection $c,string $sql,array $bindings):void
    {
        if($this->journal->controlQuery($c,$this->contract,$sql,$bindings))return;
        $this->contract->query($this->context($c),$sql,$bindings,false);
    }
    public function model(Model $m,string $event):void{$this->contract->model($this->context($m->getConnection()),$m,$event);}
}
