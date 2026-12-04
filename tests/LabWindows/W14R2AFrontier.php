<?php
declare(strict_types=1);
namespace Tests\LabWindows\FundBoundary;

use App\Exceptions\ContabilidadException;
use App\Support\CashRefundMath as M;

/** Proposed evidence interface ONLY. No SQL adapter, application registration or authorization provider. */
interface BoundaryEvidence
{
    /** Must cover public entries AND direct sinks, plus processes/SQL outside those paths. */
    public function requireClosedWriterInventory(array $writers, string $catalogHash): void;
    /** Same actual connection; coordinator acquired before any business lock and retained to outer completion. */
    public function requireCoordinator(object $connection): void;
    public function requireSessionLock(object $connection, int $session): void;
}

enum FundOperation: string { case Open='A01'; case Receive='A02'; case Refund='A03'; case Close='A04'; }

final readonly class FundState
{
    public function __construct(public int $session, public int $owner, public ?int $version,
        public string $state, public array $openingEvidence) {}
}

/** Executable design assertions, deliberately NOT CashRefundAuthorization or an operational gate. */
final class FrontierSpecification
{
    public static function unresolved(array $writers): array
    {
        return array_values(array_column(array_filter($writers,fn($w)=>$w['category']==='C'),'id'));
    }
    public static function requireAdmissible(BoundaryEvidence $proof, object $connection, FundState $fund,
        FundOperation $operation, ?int $sourceSession, int $actor, array $catalog): void
    {
        if($fund->version!==1||$fund->session<=0||$fund->owner<=0)throw new ContabilidadException('No se convierte una caja tradicional.');
        $e=$fund->openingEvidence;
        if(($e['version']??null)!==1||($e['mode']??null)!=='synthetic'||($e['confirmed']??null)!==true
            ||strlen(trim($e['reference']??''))<5||($e['actor']??null)!==$fund->owner)throw new ContabilidadException('Falta evidencia de apertura atribuida.');
        if($sourceSession!==$fund->session||$actor!==$fund->owner)throw new ContabilidadException('Escritor sin fondo o con fondo/propietario diferente.');
        if($fund->state!=='abierta')throw new ContabilidadException('Caja cerrada: no hay nueva salida ni cobro.');
        $row=array_values(array_filter($catalog['writers'],fn($w)=>$w['id']===$operation->value));
        if(count($row)!==1||$row[0]['category']!=='A')throw new ContabilidadException('Escritor no atribuido.');
        // A name, version, cash balance or matching account is insufficient evidence.
        $proof->requireClosedWriterInventory($catalog['writers'],hash('sha256',json_encode($catalog,JSON_THROW_ON_ERROR)));
        $proof->requireCoordinator($connection);
        $proof->requireSessionLock($connection,$fund->session);
    }
    public static function requireNewExit(int $sale,string $uuid,string $fingerprint,array $receipts): void
    {
        foreach($receipts as$r)if($r['sale_id']===$sale||$r['operation_id']===$uuid||$r['fingerprint']===$fingerprint)
            throw new ContabilidadException('No se permite una segunda salida: resolver replay sin nuevo delta o conflicto.');
    }
    public static function requireCloseable(array $receipts,int $theoretical,int $counted): void
    {
        foreach($receipts as$r)if($r['state']!=='recorded')throw new ContabilidadException('Operación preparada sin resolver.');
        if($theoretical!==$counted)throw new ContabilidadException('Demostración con diferencia: no emitir ajuste automático de fondos.');
    }
    public static function projection(int $opening,array $payments,array $refunds): int
    {
        foreach($payments as$v)if(!is_int($v))throw new ContabilidadException('Centavos enteros requeridos.');
        foreach($refunds as$v)if(!is_int($v)||$v>=0)throw new ContabilidadException('Salida registrada negativa requerida.');
        if($opening<0)throw new ContabilidadException('Apertura inválida.');
        return M::available($opening,$payments,$refunds);
    }
}
