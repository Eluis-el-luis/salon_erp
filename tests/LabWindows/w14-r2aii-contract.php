<?php
declare(strict_types=1);
// Offline compiler only: a real Laravel grammar/resolver, deliberately no PDO.
require dirname(__DIR__,2).'/vendor/autoload.php';
use Illuminate\Database\{MySqlConnection,ConnectionResolver};
use Illuminate\Database\Eloquent\Model;
use App\Models\{Pago,CashRefund,SesionCaja,Venta};
$connection=new MySqlConnection(static function(){throw new LogicException('Offline contract cannot connect');},'salon_lab_core','',['name'=>'contract']);
$resolver=new ConnectionResolver(['contract'=>$connection]);$resolver->setDefaultConnection('contract');
$previous=Model::getConnectionResolver();Model::setConnectionResolver($resolver);
try{
    // IDs are symbolic fixture values only. None authorizes a real session/sale.
    $queries=[
        ['fund_lock','lock',SesionCaja::whereKey(901)->lockForUpdate(),'app/Services/CashRefundFunds.php','lock','session_id'],
        ['owner_open_sessions','open',SesionCaja::where('user_id',701)->where('estado','abierta')->lockForUpdate(),'app/Services/CashRefundFunds.php','open','actor_id'],
        ['payment_sources','position',Pago::where('cash_session_id',901)->orderBy('id')->sharedLock(),'app/Services/CashRefundFunds.php','position','session_id'],
        ['refund_sources','position',CashRefund::where('cash_session_id',901)->orderBy('id')->sharedLock(),'app/Services/CashRefundFunds.php','position','session_id'],
        ['source_sale','position',Venta::whereKey(801)->sharedLock()->limit(1),'app/Services/CashRefundFunds.php','position','sale_id_from_payment_source'],
    ];
    $entries=[];
    foreach($queries as[$id,$operation,$builder,$source,$method,$bindingIdentity]){
        $entries[]=['id'=>$id,'operation'=>$operation,'table'=>$builder->getModel()->getTable(),'columns'=>['*'],
            'SQL'=>$builder->toSql(),'symbolic_bindings'=>$builder->getBindings(),'binding_identity'=>$bindingIdentity,
            'PHP_source'=>$source,'method'=>$method,'source_sha256'=>hash_file('sha256',dirname(__DIR__,2).'/'.$source),
            'execute'=>false,'status'=>'PENDING_ACREDITATION','requires'=>['registered source callsite','private active context','actor/session/sale source proof',
                'nonempty transaction owner','Laravel transaction and effective PDO transaction','bound Connection/PDO/connection_id','coordinator owned','durable armed state']];
    }
    $document=['version'=>1,'phase'=>'LAB-W14-R2A-II','commercial_permissions'=>[],
        'reads_compiled_not_executed'=>$entries,'DML'=>'DENY ALL in assertQuery/assertModel',
        'pending_model_graph'=>['SesionCaja:open/close and durable transitions','Venta:store/cancel/evidence','Pago:original/change',
            'CashRefund:prepared/recorded','CashRefundPayment:links','F1b item/lot/ledger/movement/allocation writes','original/reverse accounting lines and periods'],
        'reason'=>'Actual document identities, allowed attribute deltas, source callsites and entire business query graph are not accredited in this read-only phase. No table-wide allowlist.'
    ];
    $document['logical_sha256']=hash('sha256',json_encode($document,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    $target=dirname(__DIR__,2).'/docs/lab-w14-r2a-ii/query-contract.json';
    if(file_exists($target))throw new RuntimeException('No contract overwrite');
    file_put_contents($target,json_encode($document,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    echo json_encode(['compiled'=>count($entries),'executed'=>0,'operational'=>false]);
}finally{if($previous)Model::setConnectionResolver($previous);else Model::unsetConnectionResolver();}
