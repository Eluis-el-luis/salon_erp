<?php
declare(strict_types=1);
namespace App\Services\CashDemoDurable;
use Illuminate\Database\Eloquent\Model;

/** Immutable manifest with exact SQL/binding/model/source tuples, not table permissions. */
final readonly class ClosedContract
{
    private function __construct(private array $entries){}
    public static function approvedFile(string $path,string $hash):self
    {
        Protocol::require(is_file($path)&&hash_equals($hash,hash_file('sha256',$path)),'Contract hash');
        $m=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        Protocol::require(($m['protocol']??null)===Protocol::VERSION,'Contract protocol');return new self($m['entries']);
    }
    /** Safe normalization preserves all internal bytes/literals. No broad SQL rewriting. */
    public static function normalized(string $sql):string
    {
        Protocol::require(!preg_match('/;|--|\/\*|#|^\s*(drop|alter|create|truncate|grant|revoke|call|load)\b/i',$sql),'SQL outside contract');return trim($sql);
    }
    private function source(array $e):bool
    {
        if(!is_file($e['source'])||!hash_equals($e['source_hash'],hash_file('sha256',$e['source'])))return false;
        foreach(debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS)as$f){
            if(($f['function']??null)!==$e['source_method']||!isset($f['class']))continue;
            try{$method=new \ReflectionMethod($f['class'],$f['function']);if($method->getFileName()===$e['source'])return true;}catch(\ReflectionException){}
        }
        return false;
    }
    public function query(?Context $ctx,string $sql,array $bindings,bool $control):void
    {
        $normalized=self::normalized($sql);$op=$control?'CONTROL':$ctx?->claim->kind;
        foreach($this->entries as$e){
            if(($e['status']??null)!=='SQL_ACCREDITED'||($e['type']??null)!=='query'||$e['operation']!==$op||$e['sql']!==$sql
                ||$e['normalized']!==$normalized||$e['bindings']!==$bindings||!$this->source($e))continue;
            // Business data requires a private context + actual active writer transaction.
            if(!$control)Protocol::require($ctx!==null&&!$ctx->invalid()&&$ctx->transactionOwner!==''&&$ctx->connection->getRawPdo()===$ctx->pdo
                &&$ctx->pdo->inTransaction()&&$ctx->connection->transactionLevel()>0,'Query context/transaction');return;
        }
        throw new \DomainException('PENDING_SQL_ACREDITATION or unknown SQL/bindings/source');
    }
    public function model(Context $ctx,Model $model,string $event):void
    {
        Protocol::require(!$ctx->invalid()&&$ctx->transactionOwner!==''&&$model->getConnection()===$ctx->connection&&$ctx->connection->getRawPdo()===$ctx->pdo
            &&$ctx->connection->transactionLevel()>0&&$ctx->pdo->inTransaction(),'Model context/transaction');
        foreach($this->entries as$e)if(($e['status']??null)==='SQL_ACCREDITED'&&($e['type']??null)==='model'&&$e['operation']===$ctx->claim->kind
            &&$e['model']===get_class($model)&&$e['event']===$event&&$e['dirty']===$model->getDirty()&&$e['original']===$model->getRawOriginal()&&$this->source($e))return;
        throw new \DomainException('PENDING_SQL_ACREDITATION or unknown model delta/source');
    }
}
