<?php
declare(strict_types=1);
namespace Tests\Support\CashDemo;

use App\Contracts\CashDemoAuthority;
use App\Exceptions\ContabilidadException;
use App\Models\SesionCaja;
use App\Support\{CashDemoContext,CashDemoScope};
use Illuminate\Database\{Connection,MySqlConnection};
use Illuminate\Database\Eloquent\Model;

/** PDO identity only; constructor never invokes a driver. */
final class NoIoPdo extends \PDO
{
    private bool $active=false;
    public function __construct() {}
    public function beginTransaction():bool{$this->active=true;return true;}
    public function commit():bool{$this->active=false;return true;}
    public function rollBack():bool{$this->active=false;return true;}
    public function inTransaction():bool{return$this->active;}
}
/** Real Laravel run()/beforeExecuting path; only final transport is replaced. */
final class ProbeConnection extends MySqlConnection
{
    public array $executed=[];
    public function __construct(){parent::__construct(new NoIoPdo,'lab-memory','',['name'=>'demo','driver'=>'mysql']);}
    protected function runQueryCallback($query,$bindings,\Closure$callback)
    {
        $this->executed[]=[$query,$bindings];
        return str_starts_with($query,'select')?[]:true;
    }
}
/** Explicit memory evidence, NOT real identity/exclusion/GET_LOCK proof and NOT CashRefundAuthorization. */
final class MemoryAuthority implements CashDemoAuthority
{
    public array $events=[];
    public array $allowedQueries=[];
    public array $allowedModels=[];
    public bool $held=false;
    public bool $identityValid=true;
    public bool $failRelease=false;
    public function __construct(private Connection $bound,private int $session=9){}
    public function scope(Connection$c):CashDemoScope{return new CashDemoScope('9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b','salon_lab_core','127.0.0.1',3317,'E:/salon-lab-w01/data/',1,$this->session,7,'ISOLATED-R2AI',1,\App\Services\CashDemoBoundary::contractHash());}
    public function verify(Connection$c,CashDemoScope$s):void{if($c!==$this->bound||!$this->identityValid)throw new ContabilidadException('Memory identity denied');}
    public function acquire(Connection$c,CashDemoScope$s,int$timeout):void{$this->verify($c,$s);if($this->held||$c->transactionLevel()!==0||$timeout!==5)throw new ContabilidadException('Late/duplicate coordinator');$this->held=true;$this->events[]='acquire';}
    public function assertHeld(Connection$c,CashDemoScope$s):void{if(!$this->held||$c!==$this->bound)throw new ContabilidadException('Missing memory coordinator');}
    public function release(Connection$c,CashDemoScope$s):void{if($c->transactionLevel()!==0)throw new ContabilidadException('Release before outer completion');if($this->failRelease)throw new ContabilidadException('Release failure');$this->held=false;$this->events[]='release';}
    public function transition(Connection$c,CashDemoScope$s,string$state):void{$this->assertHeld($c,$s);$this->events[]=$state;}
    public function openedScope(Connection$c,CashDemoScope$s,SesionCaja$session):CashDemoScope{return new CashDemoScope($s->uuid,$s->schema,$s->host,$s->port,$s->datadir,$s->connectionId,(int)$session->id,$s->ownerId,$s->runId,$s->version,$s->contractHash);}
    public function assertQuery(CashDemoContext$c,string$sql,array$bindings):void
    {
        if(!in_array([$c->operation->value,$sql,$bindings],$this->allowedQueries,true))throw new ContabilidadException('SQL/source outside closed memory manifest');
    }
    public function assertModel(CashDemoContext$c,Model$m,string$event):void
    {
        if(!in_array([$c->operation->value,get_class($m),$event,$m->getAttributes()],$this->allowedModels,true))throw new ContabilidadException('Model/source outside closed memory manifest');
    }
}
