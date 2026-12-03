<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w02.php';
require __DIR__.'/W03Support.php';
$stage='preflight';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w03-preflight.json')) { throw new RuntimeException('Preflight required'); }
    if (file_exists(LabIdentity::ROOT.'/evidence/w03-prepared.json')) { throw new RuntimeException('Preparation already completed'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']);
    $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW02::tables());
    if (LabW02::snapshot($observer)!==LabW03::evidence()) { throw new RuntimeException('W02 baseline changed before preparation'); }
    labW02Application($runtime,3001);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-02 14:00:00','America/Managua'));
    $stage='new_fixtures';
    $runtime->exec('INSERT INTO users(id) VALUES (3001),(3002)');
    $provider=\App\Models\Proveedor::create(['name'=>LabW03::RUN.' synthetic supplier','notes'=>LabW03::RUN,'credit_days'=>30,'is_active'=>true]);
    $items=[];
    foreach (['merma','income'] as $kind) {
        $code=LabW03::RUN.'-'.strtoupper($kind);
        (new \App\Http\Controllers\InventarioController)->store(\Illuminate\Http\Request::create('/inventario','POST',[
            'codigo'=>$code,'producto'=>$code.' synthetic resale units','type'=>'producto_venta','precio_c'=>'99.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
        ]));
        $items[$kind]=(int)$observer->query("SELECT id FROM items WHERE codigo='$code'")->fetchColumn();
        if ($items[$kind]<3) { throw new RuntimeException('New item identity rejected'); }
    }
    $purchase=static function(int $item,int $quantity,string $cost,string $label,bool $pending)use($provider):\App\Models\FacturaCompra {
        return (new \App\Services\CompraService)->registrarFactura([
            'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>LabW03::RUN.'-'.$label,'fecha_factura'=>'2026-12-02',
            'requiere_aprobacion'=>$pending,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW03::RUN.' synthetic inventory concurrency',
            'articulos'=>[['id'=>$item,'cantidad'=>$quantity,'costo'=>$cost,'impuesto_porcentaje'=>0,'lote'=>LabW03::RUN.'-'.$label.'-LOT','fecha_vencimiento'=>'2027-12-02']],
        ],3001);
    };
    $stage='documented_initial_stock';
    $initial=$purchase($items['merma'],8,'20.000000','INITIAL',false);
    $a=$purchase($items['income'],5,'10.000000','INCOME-A',true);
    $b=$purchase($items['income'],7,'30.000000','INCOME-B',true);
    $stock=LabW03::row($observer,'items',$items['merma']);
    if ((int)$stock['existencia_actual']!==8||$stock['costo_promedio']!=='20.000000'||(int)LabW03::row($observer,'items',$items['income'])['existencia_actual']!==0) { throw new RuntimeException('Prepared inventory rejected'); }
    if ($runtime->inTransaction()) { throw new RuntimeException('Preparation transaction left open'); }
    LabW03::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW03::RUN,'actor_a'=>3001,'actor_b'=>3002,'provider_id'=>$provider->id,'merma_item'=>$items['merma'],'income_item'=>$items['income'],'initial_purchase'=>$initial->id,'approval_a'=>$a->id,'approval_b'=>$b->id,'snapshot'=>LabW02::snapshot($observer),'historical_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode(),'type'=>get_class($e)]); exit(1); }
