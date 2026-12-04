<?php
declare(strict_types=1);
require_once __DIR__.'/W06Support.php';
final class LabW07
{
    public const RUN='LAB-W07-0001';
    public static function evidence():array
    {
        LabW06::evidence();
        $local=dirname(__DIR__,2).'/docs/lab-w06/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W06-0001.json'] as $p) {
            if (strtoupper(hash_file('sha256',$p))!=='90EFDB4811CC9CD3FC5B45BD098D13B76287B874840D867EF7C6E59EE0C52317') { throw new RuntimeException('W06 evidence rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function artifactHashes():array
    {
        $root=dirname(__DIR__,2).'/docs/'; $r=[];
        foreach (array_merge(glob($root.'lab-w0[1-6]/*.json'),glob($root.'LAB_W0[1-6]_*.md')) as $p) { $r[substr($p,strlen($root))]=hash_file('sha256',$p); }
        ksort($r); return $r;
    }
    public static function tables():array
    {
        $t=array_merge(LabW06::tables(),['salary_structures','salary_structure_details','employees','shifts','attendances','leave_types','leave_applications','payrolls','payroll_runs','salary_slips','salary_slip_details']); sort($t); return $t;
    }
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
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W06 original rows changed'); }
        }
        return true;
    }
    public static function row(PDO $db,string $t,int $id):array
    {
        if (!in_array($t,self::tables(),true)) { throw new RuntimeException('Table rejected'); }
        $q=$db->prepare("SELECT * FROM `$t` WHERE id=?"); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Missing row');
    }
    public static function rows(array $s,string $t,string $c,int $id):array { return array_values(array_filter($s[$t],static fn($r)=>(int)$r[$c]===$id)); }
}
