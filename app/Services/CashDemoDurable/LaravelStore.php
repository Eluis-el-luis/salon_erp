<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;
use Illuminate\Database\Connection;

/** Every statement needs a separately accredited closed control SQL contract.
 * No default authorizer. No commits. No query is issued during class loading.
 */
final class LaravelStore implements Store
{
    private readonly \PDO $pdo;
    public function __construct(private readonly Connection $connection,private readonly \Closure $authorize)
    {Protocol::require($connection->getRawPdo() instanceof \PDO,'Store requires effective PDO');$this->pdo=$connection->getRawPdo();}
    public function connection():Connection{return$this->connection;}
    private function allow(string $verb,string $table,array $values=[],array $where=[]):void
    {
        Protocol::require($this->connection->getRawPdo()===$this->pdo&&($this->connection->getRawReadPdo()===null||$this->connection->getRawReadPdo()===$this->pdo),'Store PDO substitution');
        if(in_array($verb,['INSERT','CAS','SELECT_FOR_UPDATE'],true))Protocol::require($this->connection->transactionLevel()>0&&$this->pdo->inTransaction(),'Store requires same active transaction');
        ($this->authorize)($this->connection,$verb,$table,$values,$where);
    }
    public function serverUuid():string{$this->allow('SERVER_UUID','control');return(string)$this->connection->selectOne('SELECT UUID() AS issued')->issued;}
    private function encode(array $values):array{foreach(['result','postconditions','close_result']as$k)if(isset($values[$k]))$values[$k]=json_encode($values[$k],JSON_THROW_ON_ERROR);return$values;}
    private function decode(object $row):array{$r=(array)$row;foreach(['result','postconditions','close_result']as$k)if(isset($r[$k]))$r[$k]=json_decode($r[$k],true,512,JSON_THROW_ON_ERROR);return$r;}
    private function insert(string $table,array $values):array
    {
        $values+=['created_at'=>gmdate('Y-m-d H:i:s'),'updated_at'=>gmdate('Y-m-d H:i:s')];
        $this->allow('INSERT',$table,$values);$id=$this->connection->table($table)->insertGetId($this->encode($values));return$this->read($table,(int)$id,false);
    }
    private function read(string $table,int $id,bool $lock):array
    {
        $this->allow($lock?'SELECT_FOR_UPDATE':'SELECT',$table,[],['id'=>$id]);$q=$this->connection->table($table)->where('id',$id);$row=($lock?$q->lockForUpdate():$q)->first();
        Protocol::require($row!==null,'Missing durable row');return$this->decode($row);
    }
    private function cas(string $table,int $id,array $expected,array $changes):int
    {
        $changes['updated_at']=gmdate('Y-m-d H:i:s');$this->allow('CAS',$table,$changes,['id'=>$id]+$expected);$q=$this->connection->table($table)->where('id',$id);
        foreach($expected as$k=>$v)$v===null?$q->whereNull($k):$q->where($k,$v);
        return$q->update($this->encode($changes));
    }
    public function insertRun(array $v):array{return$this->insert('cash_demo_runs',$v);}
    public function insertOperation(array $v):array{return$this->insert('cash_demo_operations',$v);}
    public function run(int $id,bool $lock=false):array{return$this->read('cash_demo_runs',$id,$lock);}
    public function operation(int $id,bool $lock=false):array{return$this->read('cash_demo_operations',$id,$lock);}
    public function casRun(int $id,array $e,array $v):int{return$this->cas('cash_demo_runs',$id,$e,$v);}
    public function casOperation(int $id,array $e,array $v):int{return$this->cas('cash_demo_operations',$id,$e,$v);}
}
