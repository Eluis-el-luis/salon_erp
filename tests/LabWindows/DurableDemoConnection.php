<?php
declare(strict_types=1);
use App\Services\CashDemoDurable\{Journal,Protocol,ClosedContract};
use Illuminate\Database\MySqlConnection;

/** Only constructed by the future isolated launcher, NEVER registered globally. */
final class DurableDemoConnection extends MySqlConnection
{
    private ?Journal $journal=null;
    private bool $control=false;
    private bool $uncertain=false;
    private ?PDO $boundPdo=null;
    public function isUncertain():bool{return$this->uncertain;}
    public function inControlTransaction():bool{return$this->control;}
    public function installJournal(Journal $journal,?ClosedContract $contract=null):void
    {
        Protocol::require($this->journal===null&&$journal->connection===$this&&$this->transactionLevel()===0,'Journal binding');$this->journal=$journal;
        Protocol::require($this->getRawPdo() instanceof PDO,'Actual bound PDO required');$this->boundPdo=$this->getRawPdo();
        $this->setReconnector(static function(){throw new DomainException('Durable demo reconnection prohibited');});
        $this->beforeExecuting(function($sql,$bindings)use($contract){
            Protocol::require($contract!==null&&!$this->uncertain,'Closed SQL contract absent');
            $this->control?$this->journal->assertControl($this->transactionLevel()>0):$this->journal->assertContextProof();
            $contract->query($this->control?null:$this->journal->context(),$sql,$bindings,$this->control);
        });
    }
    public function controlTransaction(Closure $work)
    {
        Protocol::require($this->journal!==null&&!$this->control&&!$this->uncertain&&$this->transactionLevel()===0,'Control transaction entry');
        $this->journal->assertControl(false);
        $this->control=true;try{return$this->transaction($work,1);}finally{$this->control=false;}
    }
    public function beginTransaction()
    {
        Protocol::require($this->journal!==null&&!$this->uncertain,'No bound journal or uncertain connection');$outer=$this->transactionLevel()===0;
        Protocol::require($this->getRawPdo()===$this->boundPdo&&($this->getRawReadPdo()===null||$this->getRawReadPdo()===$this->boundPdo),'Transaction transport replaced');
        if(!$this->control)$this->journal->context();
        parent::beginTransaction();
        if($outer){try{$this->control?$this->journal->assertControl(true):$this->journal->onBegin();}catch(Throwable$e){$this->rollBack(0);throw$e;}}
    }
    public function commit()
    {
        if($this->getRawPdo()!==$this->boundPdo||($this->getRawReadPdo()!==null&&$this->getRawReadPdo()!==$this->boundPdo)){$this->abortOwnTransaction();throw new DomainException('Transaction transport replaced');}
        Protocol::require(!$this->uncertain&&$this->transactionLevel()>0,'Invalid commit');
        if($this->transactionLevel()>1){parent::commit();return;}
        if($this->control){
            $this->journal->assertControl(true);
            try{parent::commit();}catch(Throwable$e){$this->uncertain=true;$this->journal->uncertain();$this->transactions=0;throw$e;}
            return;
        }
        try{$this->journal->beforeCommit();}catch(Throwable$e){$this->rollBack(0);throw$e;}
        try{parent::commit();}catch(Throwable$e){$this->uncertain=true;$this->journal->uncertain();$this->transactions=0;throw$e;}
        try{$this->journal->afterCommit();}catch(Throwable$e){$this->uncertain=true;$this->journal->uncertain();throw$e;}
    }
    public function rollBack($toLevel=null)
    {
        if($this->uncertain)throw new DomainException('Commit uncertain: fresh recovery required');
        if($this->getRawPdo()!==$this->boundPdo){if($this->boundPdo?->inTransaction())$this->boundPdo->rollBack();$this->transactions=0;$this->journal?->rollback();$this->uncertain=true;return;}
        parent::rollBack($toLevel);if(!$this->control)$this->journal?->rollback();
    }
    /** setPdo() resets Laravel's level: clean the captured writer, never the replacement. */
    public function abortOwnTransaction():void
    {
        if($this->uncertain)return;
        if($this->boundPdo?->inTransaction())$this->boundPdo->rollBack();
        $this->transactions=0;$this->journal?->rollback();
        if($this->getRawPdo()!==$this->boundPdo)$this->uncertain=true;
    }
    public function transaction(Closure $callback,$attempts=1)
    {
        Protocol::require($attempts===1,'No automatic business retries');$initial=$this->transactionLevel();$this->beginTransaction();
        try{$value=$callback($this);$this->commit();return$value;}
        catch(Throwable$e){if(!$this->uncertain&&$this->transactionLevel()>$initial)$this->rollBack($initial);throw$e;}
    }
}
