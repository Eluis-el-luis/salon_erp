<?php
declare(strict_types=1);
require_once __DIR__.'/W04Support.php';
final class LabW05
{
    public const RUN='LAB-W05-0001';
    public const W04_HASH='8FDAE9579F6940D46DF407ABF2387A458BDF9F67BB506775C2E3013C9BA6EC4A';
    public static function directory():string { return LabIdentity::ROOT.'/run/'.self::RUN; }
    public static function evidence():array
    {
        LabW04::evidence();
        $local=dirname(__DIR__,2).'/docs/lab-w04/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W04-0001.json'] as $path) {
            if (strtoupper(hash_file('sha256',$path))!==self::W04_HASH) { throw new RuntimeException('W04 evidence hash rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function tables():array { $tables=array_merge(LabW02::tables(),['pagos_proveedor']); sort($tables); return $tables; }
    public static function snapshot(PDO $db):array
    {
        $result=[];
        foreach (self::tables() as $table) { $result[$table]=$db->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); }
        return $result;
    }
    public static function historical(PDO $db):bool
    {
        foreach (self::evidence() as $table=>$rows) {
            if (!$rows) { continue; }
            $ids=array_column($rows,'id'); $q=$db->prepare("SELECT * FROM `$table` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id'); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W04 rows changed'); }
        }
        return true;
    }
    public static function row(PDO $db,string $table,int $id):array
    {
        if (!in_array($table,self::tables(),true)) { throw new RuntimeException('Table rejected'); }
        $q=$db->prepare("SELECT * FROM `$table` WHERE id=?"); $q->execute([$id]); $r=$q->fetch(PDO::FETCH_ASSOC);
        if (!$r) { throw new RuntimeException('Expected row absent'); } return $r;
    }
    public static function status(PDO $db):array { return LabW03::status($db); }
    public static function clock():string { return LabW03::clock(); }
    public static function put(string $name,array $data):void
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)) { throw new RuntimeException('IPC name rejected'); }
        $path=self::directory().'/'.$name;
        if (file_exists($path)) { throw new RuntimeException('IPC overwrite refused'); }
        $tmp=$path.'.tmp-'.getmypid(); file_put_contents($tmp,json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
        if (!rename($tmp,$path)) { throw new RuntimeException('IPC publish failed'); }
    }
    public static function exists(string $name):bool { return file_exists(self::directory().'/'.$name); }
    public static function read(string $name):array { return json_decode(file_get_contents(self::directory().'/'.$name),true,512,JSON_THROW_ON_ERROR); }
    public static function wait(string $name,float $seconds=20):array
    {
        $deadline=microtime(true)+$seconds;
        do { clearstatcache(); if (self::exists('abort.json')) { throw new RuntimeException('Harness abort'); } if (self::exists($name)) { return self::read($name); } usleep(10000); } while (microtime(true)<$deadline);
        throw new RuntimeException('Barrier timeout: '.$name);
    }
    public static function physical(array $snapshot):array
    {
        return array_intersect_key($snapshot,array_fill_keys(['items','lotes','stock_ledger_entries','purchase_invoices','purchase_invoice_lines','mermas'],true));
    }
    public static function rows(array $snapshot,string $table,string $column,int $id):array { return array_values(array_filter($snapshot[$table],static fn($r)=>(int)$r[$column]===$id)); }
    public static function journal(PDO $db,int $entry):array
    {
        $q=$db->prepare('SELECT c.codigo,d.debe,d.haber FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id WHERE d.asiento_id=? ORDER BY c.codigo'); $q->execute([$entry]); return $q->fetchAll(PDO::FETCH_ASSOC);
    }
    public static function paymentCheck(PDO $db,array $snapshot,int $ap,string $balance,int $count,string $total):array
    {
        $debt=self::row($db,'cuentas_por_pagar',$ap); $receipts=self::rows($snapshot,'pagos_proveedor','cuenta_por_pagar_id',$ap);
        if ($debt['saldo_pendiente']!==$balance||$debt['estado']!=='parcial'||count($receipts)!==$count) { throw new RuntimeException('Payment balance/count rejected'); }
        $paidCents=0; $detail=[];
        foreach ($receipts as $receipt) {
            $paidCents+=(int)round((float)$receipt['monto']*100);
            $entries=array_values(array_filter($snapshot['asientos_contables'],static fn($e)=>$e['modulo_origen']==='pagos_proveedor'&&(int)$e['referencia_id']===(int)$receipt['id']));
            if (count($entries)!==1||$entries[0]['numero_asiento']!=='PXP-PAGO-'.$receipt['id']||$receipt['origen_pago_id']!==null||(int)$entries[0]['usuario_id']!==(int)$receipt['usuario_id']) { throw new RuntimeException('Receipt/journal origin rejected'); }
            $lines=self::journal($db,(int)$entries[0]['id']); $cash=$receipt['forma_pago']==='banco'?'1.1.2.1':'1.1.1';
            if ($lines!==[['codigo'=>$cash,'debe'=>'0.00','haber'=>$receipt['monto']],['codigo'=>'2.1.1','debe'=>$receipt['monto'],'haber'=>'0.00']]) { throw new RuntimeException('Payment journal rejected'); }
            $detail[]=['receipt'=>$receipt,'entry'=>$entries[0],'lines'=>$lines];
        }
        if ($paidCents!==(int)round((float)$total*100)||$paidCents+(int)round((float)$balance*100)!==(int)round((float)$debt['monto_original']*100)) { throw new RuntimeException('Original-paid-balance reconciliation rejected'); }
        return ['debt'=>$debt,'paid'=>$total,'receipts'=>$detail];
    }
}
