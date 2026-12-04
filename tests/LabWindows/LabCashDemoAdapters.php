<?php
declare(strict_types=1);

use App\Contracts\{CashDemoAuthority, CashRefundAuthorization};
use App\Models\SesionCaja;
use App\Support\{CashDemoContext, CashDemoScope};
use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Model;

/** Lab only. Never registered in the application. No credentials retained here. */
final class LabCashDemoIdentity
{
    public readonly PDO $pdo;
    public readonly int $connectionId;
    public readonly array $identity;
    private readonly Closure $schemaProof;
    private readonly array $sourceHashes;

    public function __construct(public readonly Connection $connection, array $sourceHashes, Closure $schemaProof)
    {
        $pdo=$connection->getRawPdo();
        if(!$pdo instanceof PDO)throw new DomainException('Effective PDO required');
        $this->pdo=$pdo;$this->sourceHashes=$sourceHashes;$this->schemaProof=$schemaProof;
        $this->identity=LabIdentity::verify($pdo,'lab_w01_runtime');
        $this->connectionId=(int)$pdo->query('SELECT CONNECTION_ID()')->fetchColumn();
        $this->assertFor($connection);
        $connection->setReconnector(static function(){throw new DomainException('Lab reconnection prohibited');});
    }

    public function assertFor(Connection $connection):void
    {
        if($connection!==$this->connection||$connection->getRawPdo()!==$this->pdo
            ||($connection->getRawReadPdo()!==null&&$connection->getRawReadPdo()!==$this->pdo))
            throw new DomainException('Connection/transport substitution rejected');
        if((int)$this->pdo->query('SELECT CONNECTION_ID()')->fetchColumn()!==$this->connectionId
            ||LabIdentity::verify($this->pdo,'lab_w01_runtime')!==$this->identity)
            throw new DomainException('Effective SQL identity changed');
        foreach($this->sourceHashes as$p=>$h)if(!is_file($p)||hash_file('sha256',$p)!==$h)
            throw new DomainException('Pinned source/contract changed');
        ($this->schemaProof)($this->pdo);
    }
}

/** Session-scoped MySQL mutex. This is coordination, NOT proof of writer exclusion. */
final class LabCashDemoCoordinator
{
    public const NAME='f1c-demo:9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b:core:v1';
    private bool $held=false;
    public function __construct(private readonly LabCashDemoIdentity $identity){}
    public function acquire(Connection $connection,int $timeout):void
    {
        $this->identity->assertFor($connection);
        if($timeout<0||$timeout>5||$this->held||$connection->transactionLevel()!==0||$this->identity->pdo->inTransaction())
            throw new DomainException('Coordinator must precede business transaction; no recursive acquisition');
        $q=$this->identity->pdo->prepare('SELECT GET_LOCK(?, ?)');$q->execute([self::NAME,$timeout]);
        if((string)$q->fetchColumn()!=='1')throw new DomainException('Coordinator timeout or acquisition failure');
        $this->held=true;$this->assertHeld($connection);
    }
    public function assertHeld(Connection $connection):void
    {
        $this->identity->assertFor($connection);
        $q=$this->identity->pdo->prepare('SELECT IS_USED_LOCK(?)');$q->execute([self::NAME]);
        if(!$this->held||(int)$q->fetchColumn()!==$this->identity->connectionId)throw new DomainException('Coordinator not owned by bound PDO');
    }
    public function release(Connection $connection):void
    {
        $this->assertHeld($connection);
        if($connection->transactionLevel()!==0||$this->identity->pdo->inTransaction())throw new DomainException('Release only after outer transaction');
        $q=$this->identity->pdo->prepare('SELECT RELEASE_LOCK(?)');$q->execute([self::NAME]);
        if((string)$q->fetchColumn()!=='1')throw new DomainException('Coordinator release failed');
        $this->held=false;
    }
}

/** Exact read-only evaluation contract. Commercial DML is deliberately unimplemented. */
final class LabCashDemoQueryContract
{
    private array $reads=[];
    public function registerRead(string $sql,array $bindings,string $source,string $sourceHash):void
    {
        if(!preg_match('/^select /D',$sql)||preg_match('/;|--|\/\*|\b(for update|lock in share mode|into)\b/i',$sql)
            ||!is_file($source)||hash_file('sha256',$source)!==$sourceHash)throw new DomainException('Read/source outside closed contract');
        $this->reads[]=['sql'=>$sql,'bindings'=>$bindings,'source'=>$source,'sha256'=>$sourceHash];
    }
    public function describe():array{return$this->reads;}
    public function assertRead(string $sql,array $bindings,string $source):void
    {
        foreach($this->reads as$r)if($sql===$r['sql']&&$bindings===$r['bindings']&&$source===$r['source']
            &&hash_file('sha256',$source)===$r['sha256'])return;
        throw new DomainException('Unrecognized SQL/bindings/source; no commercial DML contract authorized');
    }
    public function assertContext(CashDemoContext $context,Connection $connection,PDO $pdo):void
    {
        if($context->connection!==$connection||$context->pdo!==$pdo||$context->transactionOwner===''||$context->state!=='armed'
            ||$context->actorId!==$context->scope->ownerId||$context->scope->sessionId<=0||$context->scope->ownerId<=0
            ||$connection->transactionLevel()<1||!$pdo->inTransaction())throw new DomainException('Context/fund/transaction owner not accredited');
    }
}

/** Partial accreditation only. No durable fund or exclusion proof exists in this phase. */
final class LabCashDemoAuthority implements CashDemoAuthority
{
    public function __construct(private readonly LabCashDemoIdentity $identity,private readonly LabCashDemoCoordinator $coordinator){}
    public function diagnostics():array
    {
        $this->identity->assertFor($this->identity->connection);
        $q=$this->identity->pdo->query('SELECT id,user_id,cash_refund_version,fund_evidence FROM cash_sessions WHERE cash_refund_version IS NOT NULL OR fund_evidence IS NOT NULL');
        $rows=$q->fetchAll(PDO::FETCH_ASSOC);
        if($rows)throw new DomainException('Unexpected attributed fund: stop, inspect before any activation');
        return['technical_identity'=>true,'fund_candidates'=>0,'armed'=>false,'operational'=>false,
            'blockers'=>['no accredited session/owner/fund','no durable armed/draining/closed state',
                'commercial query/model contract not accredited','runtime schema DML usable through direct PDO',
                'external/admin/provision writers not effectively excluded']];
    }
    private function closed(Connection $connection):never
    {
        $this->identity->assertFor($connection);
        throw new DomainException('F1c closed: durable fund, closed write contract and external writer exclusion absent');
    }
    public function scope(Connection $connection):CashDemoScope{$this->closed($connection);}
    public function verify(Connection $connection,CashDemoScope $scope):void{$this->closed($connection);}
    public function acquire(Connection $connection,CashDemoScope $scope,int $timeout):void{$this->closed($connection);}
    public function assertHeld(Connection $connection,CashDemoScope $scope):void{$this->closed($connection);}
    public function release(Connection $connection,CashDemoScope $scope):void{$this->closed($connection);}
    public function transition(Connection $connection,CashDemoScope $scope,string $state):void{$this->closed($connection);}
    public function openedScope(Connection $connection,CashDemoScope $scope,SesionCaja $session):CashDemoScope{$this->closed($connection);}
    public function assertQuery(CashDemoContext $context,string $sql,array $bindings):void{$this->closed($context->connection);}
    public function assertModel(CashDemoContext $context,Model $model,string $event):void{$this->closed($context->connection);}
}

/** Explicitly non-operational: does not substitute a synthetic declaration for proof. */
final class LabCashRefundAuthorization implements CashRefundAuthorization
{
    public function __construct(private readonly LabCashDemoAuthority $authority){}
    public function assertFor(Connection $connection):void{$this->authority->scope($connection);}
    public function assertFund(Connection $connection,SesionCaja $session):void{$this->authority->scope($connection);}
}
