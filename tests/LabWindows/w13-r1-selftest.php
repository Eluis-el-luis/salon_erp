<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W13R1Contract.php';
$n=0;$assert=static function(bool$ok)use(&$n):void{if(!$ok)throw new RuntimeException('Offline assertion '.($n+1));$n++;};
$m=W13R1Contract::build();$stored=json_decode(file_get_contents(__DIR__.'/w13-r1-remaining-ddl.json'),true,512,JSON_THROW_ON_ERROR);
$assert($m===$stored);$assert(count($m['remaining'])===20);$assert(count($m['already_satisfied'])===5);
foreach($m['already_satisfied']as$s)$assert($s['execute']===false&&!in_array($s['sql'],array_column($m['remaining'],'sql'),true));
$bad=$m;$bad['remaining'][0]['sql']='DROP TABLE sales';$assert(W13R1Contract::digest($bad)!==$m['manifest_sha256']);
$bad=$m;$bad['remaining']=array_reverse($bad['remaining']);$assert(W13R1Contract::digest($bad)!==$m['manifest_sha256']);
$assert(W13R1Expression::tree('a=1 AND (b=2 AND c=3)')===W13R1Expression::tree('((`a` = 1) and (`b`=2)) AND (`c`=3)'));
$assert(W13R1Expression::tree('(a=1 OR b=2) AND c=3')!==W13R1Expression::tree('a=1 OR (b=2 AND c=3)'));
$assert(W13R1Expression::tree('CAST(units_after AS SIGNED) - CAST(units_before AS SIGNED)')===W13R1Expression::tree('(cast(`units_after` as signed)) - (cast(`units_before` as signed))'));
$assert(W13R1Expression::tree('CASE WHEN reverses_movement_id IS NULL THEN sale_detail_id ELSE NULL END')===W13R1Expression::tree('(case when (`reverses_movement_id` is null) then `sale_detail_id` else NULL end)'));
foreach($m['remaining']as$s){$assert(hash('sha256',$s['sql'])===$s['sql_sha256']);if($s['expected']['kind']==='check')$assert(count(W13R1Expression::tree($s['expected']['expression']))>0);}
$assert(count(array_filter($m['remaining'],fn($s)=>$s['expected']['kind']==='foreign'))===8);
$assert(count(array_filter($m['remaining'],fn($s)=>$s['expected']['kind']==='check'))===3);
$a=['GRANT ALTER, INDEX ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`'];
$b=['GRANT INDEX, ALTER ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`'];
$assert(W13R1Contract::normalizedGrants($a)===W13R1Contract::normalizedGrants($b));
$b=['GRANT ALTER ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`'];
$assert(W13R1Contract::normalizedGrants($a)!==W13R1Contract::normalizedGrants($b));
$b=['GRANT ALTER, INDEX ON `salon_lab_core`.* TO `lab_w01_provision`@`127.0.0.1`'];
$assert(W13R1Contract::normalizedGrants($a)!==W13R1Contract::normalizedGrants($b));
echo json_encode(['status'=>'passed','assertions'=>$n,'SQL_executed'=>0,'PDO_drivers'=>PDO::getAvailableDrivers()]);
