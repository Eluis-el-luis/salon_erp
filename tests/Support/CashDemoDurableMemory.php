<?php
declare(strict_types=1);
namespace Tests\Support\CashDemoIV;
use App\Services\CashDemoDurable\{Context,Environment,Protocol,Store,TargetProfile};
use Illuminate\Database\Connection;

final class Database
{
    public array $rows=['runs'=>[],'operations'=>[],'sessions'=>[],'business'=>[]];
    public array $committed=[],$trace=[];
    public int $sequence=0;
}
/** PDO transport and persistence are EXPLICIT DOUBLES; no PDO driver constructor. */
final class MemoryPdo extends \PDO
{
    private bool $active=false;
    private array $before=[],$savepoints=[];
    public bool $loseAck=false;
    public function __construct(public readonly Database $db){$db->committed=$db->rows;}
    public function inTransaction():bool{return$this->active;}
    public function beginTransaction():bool{$this->before=$this->db->rows;$this->active=true;$this->db->trace[]='BEGIN';return true;}
    public function commit():bool{$this->db->committed=$this->db->rows;$this->active=false;$this->db->trace[]='PHYSICAL_COMMIT';if($this->loseAck)throw new \RuntimeException('synthetic lost commit acknowledgement');return true;}
    public function rollBack():bool{$this->db->rows=$this->before;$this->active=false;$this->db->trace[]='PHYSICAL_ROLLBACK';return true;}
    public function exec(string $statement):int|false
    {
        if(preg_match('/^SAVEPOINT (trans\d+)$/D',$statement,$m))$this->savepoints[$m[1]]=$this->db->rows;
        elseif(preg_match('/^ROLLBACK TO SAVEPOINT (trans\d+)$/D',$statement,$m))$this->db->rows=$this->savepoints[$m[1]];
        else throw new \LogicException('No SQL in memory PDO except savepoint simulation');return 0;
    }
}
final class MemoryStore implements Store
{
    public bool $failRunCas=false,$failOperationCas=false;
    public function __construct(public readonly Database $db,private readonly MemoryPdo $pdo,private readonly Connection $connection){}
    public function connection():Connection{return$this->connection;}
    public function serverUuid():string{return sprintf('00000000-0000-4000-8000-%012d',++$this->db->sequence);}
    private function write():void{Protocol::require($this->pdo->inTransaction(),'Store write outside transaction');}
    public function insertRun(array $v):array
    {
        $this->write();foreach($this->db->rows['runs']as$r)Protocol::require(in_array($r['state'],['CLOSED','FAILED'],true),'Unique active slot');
        $v['id']=++$this->db->sequence;$this->db->rows['runs'][$v['id']]=$v;return$v;
    }
    public function insertOperation(array $v):array
    {
        $this->write();foreach($this->db->rows['operations']as$o){Protocol::require($o['operation_uuid']!==$v['operation_uuid'],'Unique UUID');Protocol::require($o['run_id']!==$v['run_id']||$o['claim_generation']!==$v['claim_generation'],'Unique run/generation');}
        $v['id']=++$this->db->sequence;$this->db->rows['operations'][$v['id']]=$v;return$v;
    }
    public function run(int $id,bool $lock=false):array{return$this->db->rows['runs'][$id];}
    public function operation(int $id,bool $lock=false):array{return$this->db->rows['operations'][$id];}
    private function cas(string $table,int $id,array $expected,array $changes):int
    {
        $this->write();$r=$this->db->rows[$table][$id];foreach($expected as$k=>$v)if(($r[$k]??null)!==$v)return 0;
        $this->db->rows[$table][$id]=array_replace($r,$changes);$this->db->trace[]='CAS_'.$table;return 1;
    }
    public function casRun(int $id,array $e,array $v):int{return$this->failRunCas?0:$this->cas('runs',$id,$e,$v);}
    public function casOperation(int $id,array $e,array $v):int{return$this->failOperationCas?0:$this->cas('operations',$id,$e,$v);}
}
final class MemoryEnvironment implements Environment
{
    public bool $held=true,$excluded=true,$postconditions=true,$terminated=true,$rollback=true,$failRelease=false;
    public function __construct(private readonly Connection $connection,private readonly MemoryPdo $pdo,private readonly Database $db){}
    public function assertFor(Connection $c,TargetProfile $profile,bool $transaction):void
    {
        Protocol::require($c===$this->connection&&$c->getRawPdo()===$this->pdo&&$this->held&&$this->excluded,'Memory environment denied');
        Protocol::require($transaction?($c->transactionLevel()>0&&$this->pdo->inTransaction()):($c->transactionLevel()===0&&!$this->pdo->inTransaction()),'Transaction identity');
    }
    public function assertOwner(int $owner):void{Protocol::require($owner===7,'Owner not accredited');}
    public function assertPostconditions(Context $context,array $result):void
    {
        Protocol::require($this->postconditions,'Postconditions denied');$this->db->trace[]='POSTCONDITIONS';
        if($context->claim->kind==='OPEN')Protocol::require(($this->db->rows['sessions'][$result['session_id']]['owner']??null)===7,'Missing inserted session');
    }
    public function assertWriterTerminated(array $op):void{Protocol::require($this->terminated,'Writer may still commit');}
    public function rollbackProven(array $op):bool{return$this->rollback;}
    public function release(Connection $c):void{$this->held=false;if($this->failRelease)throw new \RuntimeException('Synthetic release failure');}
}
