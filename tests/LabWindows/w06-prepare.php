<?php
declare(strict_types=1);
require __DIR__.'/bootstrap-w06.php';
$stage='preparation_identity';
try {
    if (!file_exists(LabIdentity::ROOT.'/evidence/w06-schema.json')||file_exists(LabIdentity::ROOT.'/evidence/w06-prepared.json')) { throw new RuntimeException('Preparation state rejected'); }
    $input=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);
    $runtime=LabIdentity::connect('lab_w01_runtime',$input['runtime']); $observer=LabIdentity::connect('lab_w01_observer',$input['observer']); unset($input);
    LabIdentity::tables($observer,LabW06::tables()); LabW06::historical($observer);
    foreach (array_diff(LabW06::tables(),LabW05::tables()) as $t) { if ((int)$observer->query("SELECT COUNT(*) FROM `$t`")->fetchColumn()!==0) { throw new RuntimeException('New tables not empty'); } }
    $stage='new_actors';
    $runtime->exec("INSERT INTO users(id,role,is_active) VALUES (6001,'recepcion',1),(6002,'alvaro',1)");
    [$connection]=labW06Application($runtime,6002,'prepare');
    foreach ([6001,6002] as $id) { \App\Models\SesionCaja::create(['user_id'=>$id,'fecha_apertura'=>'2026-12-02 15:00:00','monto_apertura'=>'0.00','estado'=>'abierta']); }
    $stage='technical_accounts'; $accounts=[];
    foreach ([['4','INGRESOS','ingreso','acreedora',null,false],['4.4','Venta de Productos','ingreso','acreedora','4',true],['4.5','Descuentos sobre Ventas','ingreso','deudora','4',true],['5','COSTOS','costo','deudora',null,false],['5.1','Costo de Productos Vendidos','costo','deudora','5',true]] as [$code,$name,$type,$nature,$parent,$post]) {
        $a=\App\Models\CuentaContable::create(['codigo'=>$code,'nombre'=>$name,'tipo'=>$type,'naturaleza'=>$nature,'cuenta_padre_id'=>$parent?$accounts[$parent]:null,'nivel'=>$parent?2:1,'permite_movimiento'=>$post,'activa'=>true,'is_system_account'=>true]); $accounts[$code]=$a->id;
    }
    $stage='empty_article';
    $provider=\App\Models\Proveedor::create(['name'=>LabW06::RUN.' synthetic supplier','notes'=>LabW06::RUN,'credit_days'=>30,'is_active'=>true]);
    (new \App\Http\Controllers\InventarioController)->store(\Illuminate\Http\Request::create('/inventario','POST',[
        'codigo'=>LabW06::RUN,'producto'=>LabW06::RUN.' synthetic resale','type'=>'producto_venta','precio_c'=>'100.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$provider->id,
    ]));
    $q=$observer->prepare('SELECT * FROM items WHERE codigo=?'); $q->execute([LabW06::RUN]); $empty=$q->fetch(PDO::FETCH_ASSOC);
    if (!$empty||(float)$empty['existencia_actual']!==0.0||(float)$empty['current_volume']!==0.0) { throw new RuntimeException('Article not initially empty'); }
    $item=(int)$empty['id']; $stage='real_credit_purchase';
    $invoice=(new \App\Services\CompraService)->registrarFactura([
        'provider_id'=>$provider->id,'condicion_pago'=>'credito','numero_documento'=>LabW06::RUN.'-PURCHASE','fecha_factura'=>'2026-12-02','requiere_aprobacion'=>false,'descuento'=>0,'gastos_envio'=>0,'notas'=>LabW06::RUN.' documented opening stock',
        'articulos'=>[['id'=>$item,'cantidad'=>20,'costo'=>'20.000000','impuesto_porcentaje'=>0,'lote'=>LabW06::RUN.'-LOT','fecha_vencimiento'=>'2027-12-02']],
    ],6002);
    $stock=LabW06::row($observer,'items',$item);
    if ((float)$stock['existencia_actual']!==20.0||$connection->transactionLevel()!==0||$runtime->inTransaction()) { throw new RuntimeException('Purchase stock/transaction rejected'); }
    LabW06::historical($observer);
    echo json_encode(['status'=>'prepared','run'=>LabW06::RUN,'item'=>$item,'empty_article'=>$empty,'stock_after_purchase'=>$stock,'invoice'=>$invoice->id,'ap'=>$invoice->cuenta_por_pagar_id,'provider'=>$provider->id,'account_fixtures'=>$accounts,'cashier'=>6001,'supervisor'=>6002,'snapshot'=>LabW06::snapshot($observer),'historical_unchanged'=>true],JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR);
} catch (Throwable $e) {
    $safe=['stage'=>$stage,'code'=>(string)$e->getCode(),'type'=>get_class($e),'source'=>basename($e->getFile()),'line'=>$e->getLine()];
    if (get_class($e)===RuntimeException::class) { $safe['reason']=$e->getMessage(); }
    file_put_contents(LabIdentity::ROOT.'/evidence/w06-prepare-failure.json',json_encode($safe,JSON_PRETTY_PRINT));
    echo json_encode(['stage'=>$stage,'code'=>(int)$e->getCode()]); exit(1);
}
