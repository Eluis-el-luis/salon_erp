<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w02.php';
require __DIR__.'/W04Support.php';
$stage='preflight';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w04-preflight.json')||file_exists(LabIdentity::ROOT.'/evidence/w04-prepared.json')) { throw new RuntimeException('Preparation state rejected'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW02::tables());
    if (LabW02::snapshot($observer)!==LabW04::evidence()) { throw new RuntimeException('W03 baseline changed'); }
    labW02Application($runtime,4001);
    \Carbon\Carbon::setTestNow(\Carbon\Carbon::parse('2026-12-02 15:00:00','America/Managua'));
    $stage='new_fixtures'; $runtime->exec('INSERT INTO users(id) VALUES (4001),(4002)');
    $provider=\App\Models\Proveedor::create(['name'=>LabW04::RUN.' synthetic supplier','notes'=>LabW04::RUN,'credit_days'=>30,'is_active'=>true]);
    $manifest=['run'=>LabW04::RUN,'actor_a'=>4001,'actor_b'=>4002,'provider_id'=>$provider->id,'expectations'=>LabW04::expectations()];
    foreach (['merma_first','purchase_first'] as $scenario) {
        $code=LabW04::RUN.'-'.strtoupper($scenario);
        (new \App\Http\Controllers\InventarioController)->store(\Illuminate\Http\Request::create('/inventario','POST',[
            'codigo'=>$code,'producto'=>$code.' synthetic resale units','type'=>'producto_venta','precio_c'=>'99.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
        ]));
        $q=$observer->prepare('SELECT id FROM items WHERE codigo=?'); $q->execute([$code]); $item=(int)$q->fetchColumn();
        if ($item<5) { throw new RuntimeException('New article identity rejected'); }
        $manifest[$scenario.'_item']=$item;
        foreach ([['INITIAL',8,'20.000000',false,'2026-12-01'],['INCOMING',4,'50.000000',true,'2026-12-02']] as [$label,$quantity,$cost,$pending,$date]) {
            $invoice=(new \App\Services\CompraService)->registrarFactura([
                'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>$code.'-'.$label,'fecha_factura'=>$date,
                'requiere_aprobacion'=>$pending,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW04::RUN.' crossed concurrency',
                'articulos'=>[['id'=>$item,'cantidad'=>$quantity,'costo'=>$cost,'impuesto_porcentaje'=>0,'lote'=>$code.'-'.$label.'-LOT','fecha_vencimiento'=>'2027-12-02']],
            ],4001);
            $manifest[$scenario.($pending?'_purchase':'_initial_purchase')]=$invoice->id;
        }
        $row=LabW04::row($observer,'items',$item);
        if ((int)$row['existencia_actual']!==8||$row['costo_promedio']!=='20.000000') { throw new RuntimeException('Initial documented stock rejected'); }
    }
    if ($runtime->inTransaction()) { throw new RuntimeException('Preparation left a transaction'); }
    LabW04::historical($observer);
    echo json_encode(array_merge(['status'=>'prepared'],$manifest,['snapshot'=>LabW02::snapshot($observer),'historical_unchanged'=>true]),JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) { echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode(),'type'=>get_class($e)]); exit(1); }
