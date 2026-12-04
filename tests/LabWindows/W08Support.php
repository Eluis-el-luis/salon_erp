<?php
declare(strict_types=1);
require_once __DIR__.'/W07Support.php';
final class LabW08
{
    public const RUN='LAB-W08-0001';
    public static function evidence():array
    {
        LabW07::evidence();
        $local=dirname(__DIR__,2).'/docs/lab-w07/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W07-0001.json'] as $p) {
            if (strtoupper(hash_file('sha256',$p))!=='B78FFCC4FDC0DAD673D67FF7F5B1E46B6AAD79C0C835D328B96A9FB0F58BD6FE') { throw new RuntimeException('W07 evidence rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function artifactHashes():array
    {
        $root=dirname(__DIR__,2).'/docs/'; $r=[];
        foreach (array_merge(glob($root.'lab-w0[1-7]/*.json'),glob($root.'LAB_W0[1-7]_*.md')) as $p) { $r[substr($p,strlen($root))]=hash_file('sha256',$p); }
        ksort($r); return $r;
    }
    public static function tables():array { $t=array_merge(LabW07::tables(),['advances','adelanto_cuotas']); sort($t); return $t; }
    public static function snapshot(PDO $db):array
    {
        $r=[]; foreach (self::tables() as $t) { $r[$t]=$db->query("SELECT * FROM `$t` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); } return $r;
    }
    public static function historical(PDO $db):bool
    {
        foreach (self::evidence() as $t=>$rows) {
            if (!$rows) { continue; }
            $columns=implode(',',array_map(static fn($c)=>"`$c`",array_keys($rows[0]))); $ids=array_column($rows,'id');
            $q=$db->prepare("SELECT $columns FROM `$t` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id'); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W07 original values changed'); }
        }
        return true;
    }
    public static function row(PDO $db,string $t,int $id):array
    {
        if (!in_array($t,self::tables(),true)) { throw new RuntimeException('Table rejected'); }
        $q=$db->prepare("SELECT * FROM `$t` WHERE id=?"); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Missing row');
    }
    public static function rows(array $s,string $t,string $c,int $id):array { return array_values(array_filter($s[$t],static fn($r)=>(int)$r[$c]===$id)); }
    public static function payroll(int $employee,string $start='2026-12-16',string $end='2026-12-31'):array
    {
        return ['periodo_inicio'=>$start,'periodo_fin'=>$end,'metodo_pago'=>'efectivo','tipo_nomina'=>'ordinaria','empleado_ids'=>[$employee]];
    }
    public static function debt(PDO $db,int $advanceId):array
    {
        $advance=self::row($db,'advances',$advanceId);
        if ($advance['type']!=='debe'||$advance['client_id']!==null) { throw new RuntimeException('Employee advance required'); }
        $q=$db->prepare('SELECT * FROM adelanto_cuotas WHERE adelanto_id=? ORDER BY numero_cuota,id'); $q->execute([$advanceId]); $quotas=$q->fetchAll(PDO::FETCH_ASSOC);
        $principal=\App\Support\InventoryDecimal::scaled($advance['amount']); $scheduled=0; $paid=0;
        foreach ($quotas as $quota) { $scheduled+=\App\Support\InventoryDecimal::scaled($quota['monto']); $paid+=\App\Support\InventoryDecimal::scaled($quota['monto_pagado']); }
        $q=$db->prepare("SELECT sd.id AS detail_id,sd.salary_slip_id,sd.referencia_id AS quota_id,sd.monto,s.asiento_contable_id,s.user_id FROM salary_slip_details sd JOIN adelanto_cuotas q ON q.id=sd.referencia_id JOIN salary_slips s ON s.id=sd.salary_slip_id WHERE q.adelanto_id=? AND sd.codigo='ADELANTOS' AND sd.fuente='adelantos' AND s.estado='pagada' ORDER BY sd.id");
        $q->execute([$advanceId]); $recoveries=$q->fetchAll(PDO::FETCH_ASSOC); $recovered=0; $entryIds=[];
        foreach ($recoveries as $r) {
            if ((int)$r['user_id']!==(int)$advance['user_id']||!$r['asiento_contable_id']) { throw new RuntimeException('Recovery owner/journal mismatch'); }
            $recovered+=\App\Support\InventoryDecimal::scaled($r['monto']); $entryIds[]=(int)$r['asiento_contable_id'];
        }
        $entryIds=array_values(array_unique($entryIds)); $credit=0;
        foreach ($entryIds as $entryId) {
            $q=$db->prepare("SELECT COALESCE(SUM(d.haber-d.debe),0) FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id WHERE d.asiento_id=? AND c.codigo='1.1.6'"); $q->execute([$entryId]);
            $credit+=\App\Support\InventoryDecimal::scaled($q->fetchColumn());
        }
        $q=$db->prepare("SELECT COALESCE(SUM(d.debe-d.haber),0) FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id JOIN asientos_contables a ON a.id=d.asiento_id WHERE a.modulo_origen='adelantos' AND a.referencia_id=? AND c.codigo='1.1.6'"); $q->execute([$advanceId]); $debit=\App\Support\InventoryDecimal::scaled($q->fetchColumn());
        // Each employee in this fixture has one advance: each journal's credit
        // belongs to that advance. This is not a general allocation algorithm.
        if ($scheduled!==$principal||$paid!==$recovered||$recovered!==$credit||$debit!==$principal||$paid>$principal) { throw new RuntimeException('Principal/quota/concept/ledger reconciliation failed'); }
        return ['advance'=>$advance,'quotas'=>$quotas,'recoveries'=>$recoveries,'principal_cents'=>$principal,'scheduled_cents'=>$scheduled,'paid_cents'=>$paid,'recovered_cents'=>$recovered,'asset_debit_cents'=>$debit,'asset_credit_cents'=>$credit,'remaining_cents'=>$principal-$paid,'asset_balance_cents'=>$debit-$credit];
    }
}
