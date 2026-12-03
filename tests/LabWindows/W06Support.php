<?php
declare(strict_types=1);
require_once __DIR__.'/W05Support.php';
final class LabW06
{
    public const RUN='LAB-W06-0001';
    public static function evidence():array
    {
        LabW05::evidence();
        $local=dirname(__DIR__,2).'/docs/lab-w05/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W05-0001.json'] as $path) {
            if (strtoupper(hash_file('sha256',$path))!=='F0C27A69548EFC12EEE6B3E8A5A09A0FF7A76D8EE26702D74DEFB606A6ACC6D9') { throw new RuntimeException('W05 evidence rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function tables():array { $t=array_merge(LabW05::tables(),['clients','services','service_variants','appointments','sales','sale_details','cash_sessions','pagos','notifications']); sort($t); return $t; }
    public static function snapshot(PDO $db):array
    {
        $r=[]; foreach (self::tables() as $t) { $r[$t]=$db->query("SELECT * FROM `$t` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); } return $r;
    }
    public static function historical(PDO $db,bool $extended=true):bool
    {
        foreach (self::evidence() as $t=>$rows) {
            if (!$rows) { continue; }
            $columns=implode(',',array_map(static fn($c)=>"`$c`",array_keys($rows[0])));
            $ids=array_column($rows,'id'); $where='id IN ('.implode(',',array_fill(0,count($ids),'?')).')';
            $q=$db->prepare("SELECT $columns FROM `$t` WHERE $where ORDER BY id"); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W05 original values changed'); }
            if ($extended&&$t==='users') {
                $q=$db->prepare("SELECT COUNT(*) FROM users WHERE $where AND (role IS NOT NULL OR is_active IS NOT NULL)"); $q->execute($ids);
                if ((int)$q->fetchColumn()!==0) { throw new RuntimeException('Historical users acquired lab roles'); }
            }
        }
        return true;
    }
    public static function rows(array $s,string $t,string $c,int $id):array { return array_values(array_filter($s[$t],static fn($r)=>(int)$r[$c]===$id)); }
    public static function row(PDO $db,string $table,int $id):array
    {
        if (!in_array($table,self::tables(),true)) { throw new RuntimeException('Table rejected'); }
        $q=$db->prepare("SELECT * FROM `$table` WHERE id=?"); $q->execute([$id]); return $q->fetch(PDO::FETCH_ASSOC)?:throw new RuntimeException('Missing row');
    }
}
