<?php
declare(strict_types=1);
require_once __DIR__.'/W10Support.php';
final class LabW11
{
    public const RUN='LAB-W11-0001';
    public static function evidence():array
    {
        LabW10::evidence(); $local=dirname(__DIR__,2).'/docs/lab-w10/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W10-0001.json'] as $p) {
            if (strtoupper(hash_file('sha256',$p))!=='881A77E414136FA5D2638DFF711361FFE95447CC40F771A41129F2012E381965') { throw new RuntimeException('W10 evidence rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function artifactHashes():array
    {
        $root=dirname(__DIR__,2).'/docs/'; $r=[];
        foreach (array_merge(glob($root.'lab-w0[1-9]/*.json'),glob($root.'lab-w10/*.json'),glob($root.'LAB_W0[1-9]_*.md'),glob($root.'LAB_W10_*.md')) as $p) { $r[substr($p,strlen($root))]=hash_file('sha256',$p); } ksort($r); return $r;
    }
    public static function tables():array { return LabW10::tables(); }
    public static function snapshot(PDO $db):array { return LabW10::snapshot($db); }
    public static function row(PDO $db,string $t,int $id):array { return LabW10::row($db,$t,$id); }
    public static function rows(array $s,string $t,string $c,int $id):array { return LabW10::rows($s,$t,$c,$id); }
    public static function historical(PDO $db):bool
    {
        foreach (self::evidence() as $t=>$rows) {
            if (!$rows) { continue; } $columns=implode(',',array_map(static fn($c)=>"`$c`",array_keys($rows[0]))); $ids=array_column($rows,'id'); $where='id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
            $q=$db->prepare("SELECT $columns FROM `$t` WHERE $where ORDER BY id"); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W10 original values changed'); }
            if ($t==='users') { $q=$db->prepare("SELECT COUNT(*) FROM users WHERE $where AND pin_seguridad IS NOT NULL"); $q->execute($ids); if ((int)$q->fetchColumn()!==0) { throw new RuntimeException('Historical user acquired PIN'); } }
        } return true;
    }
    public static function inventoryGL(PDO $db,?array $entryIds=null):int
    {
        $sql="SELECT COALESCE(SUM(d.debe-d.haber),0) FROM detalle_asientos d JOIN cuentas_contables c ON c.id=d.cuenta_id WHERE c.codigo='1.1.4'"; $params=[];
        if ($entryIds!==null) {
            if (!$entryIds) { return 0; } $sql.=' AND d.asiento_id IN ('.implode(',',array_fill(0,count($entryIds),'?')).')'; $params=$entryIds;
        }
        $q=$db->prepare($sql); $q->execute($params); return \App\Support\InventoryDecimal::signed($q->fetchColumn());
    }
}
