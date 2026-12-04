<?php
declare(strict_types=1);
require_once __DIR__.'/W13R1BSupport.php';

final class W13R2
{
    public const RUN='LAB-W13-R2-0001';
    public const ACTOR=13201;
    public static array $checks=[];
    public static function check(bool $ok,string $label):void{self::$checks[]=['name'=>$label,'passed'=>$ok];if(!$ok)throw new RuntimeException('R2 assertion: '.$label);}
    public static function hashes():array{
        $r=W13R1B::hashes();foreach(array_keys($r)as$p)if(str_starts_with($p,LabIdentity::ROOT.'/evidence/w13-r2-'))unset($r[$p]);
        $root=dirname(__DIR__,2);foreach(array_merge(glob($root.'/docs/lab-w13-r1b/*.json'),glob(LabIdentity::ROOT.'/evidence/w13-r1b-*.json'),[$root.'/docs/LAB_W13_R1B_FINALIZACION_ESQUEMA.md',$root.'/docs/H04_F1A_CONTENCION_IMPLEMENTADA.md'])as$p)$r[$p]=hash_file('sha256',$p);ksort($r);return $r;
    }
    public static function snapshot(PDO $db):array{return LabW13::snapshot($db);}
    public static function history(PDO $db,array $baseline):void{
        LabW13::historical($db);
        foreach($baseline as$t=>$rows){if(!$rows)continue;$cols=implode(',',array_map(fn($c)=>"`$c`",array_keys($rows[0])));$ids=array_column($rows,'id');$q=$db->prepare("SELECT $cols FROM `$t` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id');$q->execute($ids);self::check($q->fetchAll(PDO::FETCH_ASSOC)===$rows,'historical_'.$t);}
    }
    public static function load(string $phase):array{
        if(!preg_match('/^[a-z-]+$/D',$phase))throw new RuntimeException('R2 phase name');
        return json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w13-r2-'.$phase.'.json'),true,512,JSON_THROW_ON_ERROR);
    }
    public static function saleRequest(int $item,bool $marked=true):\Illuminate\Http\Request{
        $data=['cart'=>[['id'=>$item,'type'=>'producto','quantity'=>2,'precio_c'=>'100.00']],'discount'=>'0.00','action'=>'pagar','requiere_aprobacion'=>false,'payments'=>[['metodo'=>'efectivo','moneda'=>'nio','monto'=>'200.00','tasa'=>'1.000000']]];
        if($marked)$data['unit_inventory_version']=1;
        return \Illuminate\Http\Request::create('/ventas','POST',$data,[],[],['HTTP_ACCEPT'=>'application/json']);
    }
    public static function annulRequest(int $sale,string $pin,array $extra=[]):\Illuminate\Http\Request{
        return \Illuminate\Http\Request::create('/ventas/'.$sale.'/anular','POST',array_replace(['motivo'=>self::RUN.' restitución física sintética completa','pin_supervisor'=>$pin,'unit_return_version'=>1,'inventory_intent'=>'devolucion_completa','verification_reference'=>self::RUN.'-RECEIPT-'.$sale,'verification_description'=>'Unidades físicamente recibidas según declaración exclusivamente sintética del laboratorio','verified_on'=>'2027-01-09','verification_confirmed'=>true],$extra),[],[],['HTTP_ACCEPT'=>'application/json']);
    }
    public static function position(PDO $db,int $item,array $journalIds):array{
        $q=$db->prepare('SELECT * FROM stock_ledger_entries WHERE item_id=? ORDER BY id');$q->execute([$item]);$ledger=$q->fetchAll(PDO::FETCH_ASSOC);
        $q=$db->prepare('SELECT * FROM lotes WHERE item_id=? ORDER BY fecha_entrada,id');$q->execute([$item]);$lots=$q->fetchAll(PDO::FETCH_ASSOC);
        return ['item'=>LabW11::row($db,'items',$item),'ledger'=>$ledger,'lots'=>$lots,'GL_cents'=>LabW11::inventoryGL($db,$journalIds)];
    }
    public static function purchase(int $provider,int $item,string $label,string $cost,string $date):\App\Models\FacturaCompra{
        return app(\App\Services\CompraService::class)->registrarFactura(['provider_id'=>$provider,'condicion_pago'=>'credito','numero_documento'=>self::RUN.'-'.$label,'fecha_factura'=>$date,'requiere_aprobacion'=>false,'descuento'=>0,'gastos_envio'=>0,'notas'=>self::RUN,'articulos'=>[['id'=>$item,'cantidad'=>5,'costo'=>$cost,'impuesto_porcentaje'=>0,'lote'=>self::RUN.'-'.$label,'fecha_vencimiento'=>'2028-12-31']]],self::ACTOR);
    }
    public static function journalIds(PDO $db,int $sale,array $purchases):array{
        $q=$db->prepare("SELECT id FROM asientos_contables WHERE referencia_id=? AND modulo_origen IN ('ventas','inventario') ORDER BY id");$q->execute([$sale]);return array_merge($purchases,array_map('intval',$q->fetchAll(PDO::FETCH_COLUMN)));
    }
    public static function fixture(PDO $observer,int $supplier,string $label,bool $marked=true):array{
        $code=self::RUN.'-'.$label;
        app(\App\Http\Controllers\InventarioController::class)->store(\Illuminate\Http\Request::create('/inventario','POST',['codigo'=>$code,'producto'=>$code,'type'=>'producto_venta','precio_c'=>'100.00','stock_min'=>0,'is_fractionable'=>false,'unit_measure'=>'unidad','total_volume'=>'0.00','provider_id'=>$supplier]));
        $q=$observer->prepare('SELECT id FROM items WHERE codigo=?');$q->execute([$code]);$item=(int)$q->fetchColumn();self::check($item>0&&(int)LabW11::row($observer,'items',$item)['existencia_actual']===0,'fixture_'.$label.'_empty_real_article');
        $invoice=self::purchase($supplier,$item,$label,'20.000000','2027-01-09');
        $response=app(\App\Http\Controllers\VentaController::class)->store(self::saleRequest($item,$marked));$body=$response->getData(true);self::check($response->getStatusCode()===201&&isset($body['sale_id']),'fixture_'.$label.'_real_paid_sale');
        return ['item'=>$item,'invoice'=>(int)$invoice->id,'sale'=>(int)$body['sale_id']];
    }
}
