<?php
declare(strict_types=1);
require_once __DIR__.'/W09Support.php';
final class LabW10
{
    public const RUN='LAB-W10-0001';
    public static function evidence():array
    {
        LabW09::evidence(); $local=dirname(__DIR__,2).'/docs/lab-w09/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W09-0001.json'] as $p) {
            if (strtoupper(hash_file('sha256',$p))!=='182C43122E35C4D53517900F72FC6969198481F19817C635174572703770A045') { throw new RuntimeException('W09 evidence rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function artifactHashes():array
    {
        $root=dirname(__DIR__,2).'/docs/'; $r=[];
        foreach (array_merge(glob($root.'lab-w0[1-9]/*.json'),glob($root.'LAB_W0[1-9]_*.md')) as $p) { $r[substr($p,strlen($root))]=hash_file('sha256',$p); } ksort($r); return $r;
    }
    public static function tables():array { $t=array_merge(LabW09::tables(),['comisiones_generadas']); sort($t); return $t; }
    public static function snapshot(PDO $db):array
    {
        $r=[];
        foreach (self::tables() as $t) {
            // Authentication secrets, including hashes, never enter evidence.
            $columns=$t==='users'?'id,role,is_active':'*'; $r[$t]=$db->query("SELECT $columns FROM `$t` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        } return $r;
    }
    public static function historical(PDO $db):bool
    {
        foreach (self::evidence() as $t=>$rows) {
            if (!$rows) { continue; } $columns=implode(',',array_map(static fn($c)=>"`$c`",array_keys($rows[0]))); $ids=array_column($rows,'id'); $where='id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
            $q=$db->prepare("SELECT $columns FROM `$t` WHERE $where ORDER BY id"); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W09 original values changed'); }
            if ($t==='users') { $q=$db->prepare("SELECT COUNT(*) FROM users WHERE $where AND pin_seguridad IS NOT NULL"); $q->execute($ids); if ((int)$q->fetchColumn()!==0) { throw new RuntimeException('Historical user acquired a PIN'); } }
        } return true;
    }
    public static function row(PDO $db,string $t,int $id):array
    {
        if (!in_array($t,self::tables(),true)) { throw new RuntimeException('Table rejected'); }
        $columns=$t==='users'?'id,role,is_active':'*'; $q=$db->prepare("SELECT $columns FROM `$t` WHERE id=?"); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Missing row');
    }
    public static function rows(array $s,string $t,string $c,int $id):array { return LabW09::rows($s,$t,$c,$id); }
}
