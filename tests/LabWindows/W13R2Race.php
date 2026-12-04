<?php
declare(strict_types=1);
final class W13R2Race
{
    public static function path(string$name):string{if(!preg_match('/^[ABa-z.-]+\.json$/D',$name))throw new RuntimeException('Race IPC name');return LabIdentity::ROOT.'/run/LAB-W13-R2-race/'.$name;}
    public static function put(string$name,array$data):void{$p=self::path($name);if(file_exists($p))throw new RuntimeException('Race IPC replay');$tmp=$p.'.tmp-'.getmypid();file_put_contents($tmp,json_encode($data,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);if(!rename($tmp,$p))throw new RuntimeException('Race IPC publish');}
    public static function exists(string$name):bool{clearstatcache();return file_exists(self::path($name));}
    public static function read(string$name):array{return json_decode(file_get_contents(self::path($name)),true,512,JSON_THROW_ON_ERROR);}
    public static function wait(string$name):array{$end=microtime(true)+15;do{if(self::exists('abort.json'))throw new RuntimeException('Race aborted');if(self::exists($name))return self::read($name);usleep(10000);}while(microtime(true)<$end);throw new RuntimeException('Race barrier timeout '.$name);}
}
