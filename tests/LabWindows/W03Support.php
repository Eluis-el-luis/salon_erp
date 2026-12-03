<?php
declare(strict_types=1);
require_once __DIR__.'/W02Support.php';
final class LabW03
{
    public const RUN='LAB-W03-0001';
    public const UUID='9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b';
    public const W01_HASH='181C45037636C888AA528675AD43F06F3DD8DB928C4624FD5E86643119B8429E';
    public const W02_HASH='FEA8B3DD5DF2F8EDA9CFD8A93997B1D76B8F10B73C2E702B14D15C182ED1EE15';
    public static function directory(): string { return LabIdentity::ROOT.'/run/'.self::RUN; }
    public static function evidence(): array
    {
        $repo=dirname(__DIR__,2);
        foreach ([[$repo.'/docs/lab-w01/h01-result.json',self::W01_HASH],[LabIdentity::ROOT.'/evidence/LAB-W01-0001.json',self::W01_HASH],[$repo.'/docs/lab-w02/result.json',self::W02_HASH],[LabIdentity::ROOT.'/evidence/LAB-W02-0001.json',self::W02_HASH]] as [$path,$hash]) {
            if (strtoupper(hash_file('sha256',$path))!==$hash) { throw new RuntimeException('Historical evidence hash rejected'); }
        }
        if (LabIdentity::manifest()['uuid']!==self::UUID) { throw new RuntimeException('W01 UUID changed'); }
        return json_decode(file_get_contents($repo.'/docs/lab-w02/result.json'),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function historical(PDO $db): bool
    {
        foreach (self::evidence() as $table=>$rows) {
            if (!$rows) { continue; }
            $ids=array_column($rows,'id');
            $q=$db->prepare("SELECT * FROM `$table` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id');
            $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01/W02 rows modified'); }
        }
        return true;
    }
    public static function status(PDO $db): array
    {
        $result=[];
        foreach ($db->query("SHOW GLOBAL STATUS LIKE 'Innodb_row_lock%'")->fetchAll(PDO::FETCH_NUM) as [$name,$value]) { $result[$name]=(int)$value; }
        if (!array_key_exists('Innodb_row_lock_current_waits',$result)) { throw new RuntimeException('Wait counter unavailable'); }
        return $result;
    }
    public static function put(string $name,array $data): void
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)) { throw new RuntimeException('IPC name rejected'); }
        $path=self::directory().'/'.$name;
        if (file_exists($path)) { throw new RuntimeException('IPC overwrite refused'); }
        $temporary=$path.'.tmp-'.getmypid();
        file_put_contents($temporary,json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
        if (!rename($temporary,$path)) { throw new RuntimeException('IPC publish failed'); }
    }
    public static function read(string $name): array { return json_decode(file_get_contents(self::directory().'/'.$name),true,512,JSON_THROW_ON_ERROR); }
    public static function exists(string $name): bool { return file_exists(self::directory().'/'.$name); }
    public static function wait(string $name,float $seconds=20): array
    {
        $deadline=microtime(true)+$seconds;
        do {
            clearstatcache();
            if (self::exists('abort.json')) { throw new RuntimeException('Harness abort'); }
            if (self::exists($name)) { return self::read($name); }
            usleep(10000); // Polling cadence only; SQL counters/active query prove overlap.
        } while (microtime(true)<$deadline);
        throw new RuntimeException('Barrier timeout: '.$name);
    }
    public static function clock(): string { return (new DateTimeImmutable('now',new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.u\Z'); }
    public static function row(PDO $db,string $table,int $id): array
    {
        if (!in_array($table,LabW02::tables(),true)) { throw new RuntimeException('Table rejected'); }
        $q=$db->prepare("SELECT * FROM `$table` WHERE id=?"); $q->execute([$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC); if (!$row) { throw new RuntimeException('Expected row absent'); } return $row;
    }
}
