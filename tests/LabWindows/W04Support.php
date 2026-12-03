<?php
declare(strict_types=1);
require_once __DIR__.'/W03Support.php';
final class LabW04
{
    public const RUN='LAB-W04-0001';
    public const W03_HASH='3871C2846C06E839D69D07A13770384CC904842E005B76C6794985BF02D0F057';
    public static function directory():string { return LabIdentity::ROOT.'/run/'.self::RUN; }
    public static function evidence():array
    {
        LabW03::evidence();
        $local=dirname(__DIR__,2).'/docs/lab-w03/result.json';
        foreach ([$local,LabIdentity::ROOT.'/evidence/LAB-W03-0001.json'] as $path) {
            if (strtoupper(hash_file('sha256',$path))!==self::W03_HASH) { throw new RuntimeException('W03 evidence hash rejected'); }
        }
        return json_decode(file_get_contents($local),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function historical(PDO $db):bool
    {
        foreach (self::evidence() as $table=>$rows) {
            if (!$rows) { continue; }
            $ids=array_column($rows,'id');
            $q=$db->prepare("SELECT * FROM `$table` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id'); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) { throw new RuntimeException('W01/W02/W03 rows changed'); }
        }
        return true;
    }
    public static function status(PDO $db):array { return LabW03::status($db); }
    public static function clock():string { return LabW03::clock(); }
    public static function row(PDO $db,string $table,int $id):array { return LabW03::row($db,$table,$id); }
    public static function put(string $name,array $data):void
    {
        if (!preg_match('/^[a-zA-Z0-9_.-]+$/D',$name)) { throw new RuntimeException('IPC name rejected'); }
        $path=self::directory().'/'.$name;
        if (file_exists($path)) { throw new RuntimeException('IPC overwrite refused'); }
        $temporary=$path.'.tmp-'.getmypid();
        file_put_contents($temporary,json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
        if (!rename($temporary,$path)) { throw new RuntimeException('IPC publication failed'); }
    }
    public static function exists(string $name):bool { return file_exists(self::directory().'/'.$name); }
    public static function read(string $name):array { return json_decode(file_get_contents(self::directory().'/'.$name),true,512,JSON_THROW_ON_ERROR); }
    public static function wait(string $name,float $seconds=20):array
    {
        $deadline=microtime(true)+$seconds;
        do {
            clearstatcache();
            if (self::exists('abort.json')) { throw new RuntimeException('Harness abort'); }
            if (self::exists($name)) { return self::read($name); }
            usleep(10000);
        } while (microtime(true)<$deadline);
        throw new RuntimeException('Barrier timeout: '.$name);
    }
    /** Expectations fixed before the run: FIFO physical; moving average monetary. */
    public static function expectations():array
    {
        return [
            'basis'=>['initial_quantity'=>8,'initial_cost'=>'20.000000','initial_value'=>'160.00','incoming_quantity'=>4,'incoming_cost'=>'50.000000','incoming_value'=>'200.00','merma_quantity'=>5,'historical_fifo_cost'=>'100.00'],
            'merma_first'=>['after_first_quantity'=>3,'after_first_value'=>'60.00','merma_cost'=>'20.000000','merma_value'=>'100.00','final_quantity'=>7,'final_value'=>'260.00','final_average'=>'37.142857'],
            'purchase_first'=>['after_first_quantity'=>12,'after_first_value'=>'360.00','merma_cost'=>'30.000000','merma_value'=>'150.00','final_quantity'=>7,'final_value'=>'210.00','final_average'=>'30.000000'],
        ];
    }
}
