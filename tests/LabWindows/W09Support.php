<?php
declare(strict_types=1);
require_once __DIR__.'/W08Support.php';
final class LabW09
{
    public const RUN='LAB-W09-0001';
    public static function evidence():array
    {
        LabW08::evidence(); $local=dirname(__DIR__,2).'/docs/lab-w08/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W08-0001.json'] as $p) {
            if (strtoupper(hash_file('sha256',$p))!=='DAF89CE1744B99E85A5BD25D4B0D224181027E2D23BBCF8F42B5D32853FEF0D8') { throw new RuntimeException('W08 evidence rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function artifactHashes():array
    {
        $root=dirname(__DIR__,2).'/docs/'; $r=[];
        foreach (array_merge(glob($root.'lab-w0[1-8]/*.json'),glob($root.'LAB_W0[1-8]_*.md')) as $p) { $r[substr($p,strlen($root))]=hash_file('sha256',$p); } ksort($r); return $r;
    }
    public static function tables():array { return LabW08::tables(); }
    public static function snapshot(PDO $db):array { return LabW08::snapshot($db); }
    public static function historical(PDO $db):bool
    {
        foreach (self::evidence() as $t=>$rows) {
            if (!$rows) { continue; } $columns=implode(',',array_map(static fn($c)=>"`$c`",array_keys($rows[0]))); $ids=array_column($rows,'id');
            $q=$db->prepare("SELECT $columns FROM `$t` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id'); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01-W08 rows changed'); }
        } return true;
    }
    public static function row(PDO $db,string $t,int $id):array { return LabW08::row($db,$t,$id); }
    public static function rows(array $s,string $t,string $c,int $id):array { return LabW08::rows($s,$t,$c,$id); }
    public static function directory():string { return LabIdentity::ROOT.'/run/'.self::RUN; }
    public static function clock():string { return LabW03::clock(); }
    public static function status(PDO $db):array { return LabW03::status($db); }
    public static function put(string $name,array $data):void
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)) { throw new RuntimeException('IPC name rejected'); }
        $path=self::directory().'/'.$name; if (file_exists($path)) { throw new RuntimeException('IPC overwrite refused'); }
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
}
