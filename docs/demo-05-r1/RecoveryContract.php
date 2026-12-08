<?php
declare(strict_types=1);
namespace SalonDemo;
use RuntimeException;
use Illuminate\Database\Connection;

final class RecoveryContract
{
 public const ROOT='E:/laragon/www/salon-demo-202612';
 public static function manifest(string $dir): array
 {
  $m=json_decode(file_get_contents($dir.'/recovery-manifest.json'),true,flags:JSON_THROW_ON_ERROR);
  $hash=$m['logical_sha256'];unset($m['logical_sha256']);
  if(hash('sha256',json_encode($m,JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR))!==$hash)throw new RuntimeException('Recovery manifest changed.');
  foreach($m['files']as$name=>$expected){
   if(str_contains($name,'..')||!preg_match('~^[a-zA-Z0-9_./-]+$~D',$name)||hash_file('sha256',$dir.'/'.$name)!==$expected)throw new RuntimeException('Recovery file changed.');
  }
  $m['logical_sha256']=$hash;return $m;
 }
 public static function approved(string $dir): array
 {
  if(str_replace('\\','/',realpath($dir))!==self::ROOT.'/docs/demo-05-r1')throw new RuntimeException('Execute only the staged demo recovery bundle.');
  $m=self::manifest($dir);
  $path=$dir.'/recovery-approval.json';if(!is_file($path))throw new RuntimeException('Explicit new-package approval absent.');
  $a=json_decode(file_get_contents($path),true,flags:JSON_THROW_ON_ERROR);
  if(($a['approved']??false)!==true||($a['package_sha256']??'')!==$m['logical_sha256'])throw new RuntimeException('Recovery package not independently approved.');
  return $m;
 }
 public static function snapshot(Connection $c): array
 {
  $result=[];
  foreach($c->select("SELECT TABLE_NAME,TABLE_TYPE,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_202612' ORDER BY TABLE_NAME")as$t){
   $name=$t->TABLE_NAME;
   if(!preg_match('/^[a-zA-Z0-9_]+$/D',$name)||$t->TABLE_TYPE!=='BASE TABLE'||$t->ENGINE!=='InnoDB')throw new RuntimeException('Unexpected table/view/engine.');
   if($c->table($name)->exists())throw new RuntimeException('Unexpected data: recovery is schema-only.');
   $result[$name]=(array)$c->selectOne('SHOW CREATE TABLE `'.$name.'`');
  }
  return $result;
 }
 public static function fingerprints(array $snapshot): array
 {
  $result=[];foreach($snapshot as$name=>$ddl)$result[$name]=hash('sha256',$ddl['Create Table']);ksort($result);return $result;
 }
 public static function assertPrefix(array $actual,array $expected): void
 {
  if(self::fingerprints($actual)!==$expected)throw new RuntimeException('Installed prefix differs; preserve and stop.');
 }
}
