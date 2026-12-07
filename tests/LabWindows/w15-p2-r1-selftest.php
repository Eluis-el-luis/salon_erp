<?php
declare(strict_types=1);
require __DIR__.'/W15P2StructuralTarget.php';require __DIR__.'/W15P2Inspector.php';
if(PDO::getAvailableDrivers()!==[])throw new RuntimeException('Offline tests require zero drivers');
$root=dirname(__DIR__,2);$manifest=json_decode(file_get_contents($root.'/docs/lab-w15-p1/ddl-manifest.json'),false,512,JSON_THROW_ON_ERROR);
$hash=$manifest->logical_sha256;unset($manifest->logical_sha256);if(W15P2StructuralTarget::digest($manifest)!==$hash||$hash!==W15P2StructuralTarget::PLAN)throw new RuntimeException('Approved digest');
$plan=json_decode(file_get_contents($root.'/docs/lab-w15-p1/ddl-manifest.json'),true,512,JSON_THROW_ON_ERROR);$n=0;
$yes=static function(bool$v)use(&$n):void{if(!$v)throw new RuntimeException('Selftest assertion '.($n+1));$n++;};
$no=static function(Closure$f)use($yes):void{try{$f();}catch(RuntimeException){$yes(true);return;}throw new RuntimeException('Unsafe fixture accepted');};
function fixture(array$state):array{
    $a=['tables'=>[['TABLE_NAME'=>'w15_technical_probe','ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci','TABLE_TYPE'=>'BASE TABLE']],'columns'=>[],'indexes'=>[],'foreign_keys'=>[],'checks'=>[],'schema'=>[['DEFAULT_CHARACTER_SET_NAME'=>'utf8mb4','DEFAULT_COLLATION_NAME'=>'utf8mb4_unicode_ci']],'objects'=>[]];
    foreach($state as$t=>$s){$a['tables'][]=['TABLE_NAME'=>$t,'ENGINE'=>'InnoDB','TABLE_COLLATION'=>'utf8mb4_unicode_ci','TABLE_TYPE'=>'BASE TABLE'];
        foreach($s['column_order']as$i=>$c){$d=W15P2Inspector::column($s['columns'][$c]);$string=preg_match('/^(?:char|varchar|enum|text)/',$d['type']);$a['columns'][]=['TABLE_NAME'=>$t,'COLUMN_NAME'=>$c,'ORDINAL_POSITION'=>$i+1,'COLUMN_TYPE'=>$d['type'],'IS_NULLABLE'=>$d['nullable']?'YES':'NO','COLUMN_DEFAULT'=>$d['default'],'GENERATION_EXPRESSION'=>$d['generated']??'','EXTRA'=>$d['generated']!==null?'STORED GENERATED':($d['auto_increment']?'auto_increment':($d['default']==='CURRENT_TIMESTAMP'?'DEFAULT_GENERATED':'')),'CHARACTER_SET_NAME'=>$string?'utf8mb4':null,'COLLATION_NAME'=>$string?'utf8mb4_unicode_ci':null];}
        $indices=$s['indexes'];foreach($s['foreign_keys']as$name=>$f){$found=false;foreach($indices as$i)if(array_slice($i['columns'],0,count($f['columns']))===$f['columns'])$found=true;if(!$found)$indices[$name]=['columns'=>$f['columns'],'unique'=>false];
            foreach($f['columns']as$i=>$c)$a['foreign_keys'][]=['TABLE_NAME'=>$t,'CONSTRAINT_NAME'=>$name,'COLUMN_NAME'=>$c,'ORDINAL_POSITION'=>$i+1,'REFERENCED_TABLE_SCHEMA'=>'salon_demo_f1c','REFERENCED_TABLE_NAME'=>$f['parent'],'REFERENCED_COLUMN_NAME'=>$f['references'][$i],'DELETE_RULE'=>$f['delete'],'UPDATE_RULE'=>$f['update']];}
        foreach($indices as$name=>$i)foreach($i['columns']as$pos=>$c)$a['indexes'][]=['TABLE_NAME'=>$t,'INDEX_NAME'=>$name,'NON_UNIQUE'=>$i['unique']?0:1,'SEQ_IN_INDEX'=>$pos+1,'COLUMN_NAME'=>$c,'SUB_PART'=>null,'COLLATION'=>'A','INDEX_TYPE'=>'BTREE','IS_VISIBLE'=>'YES','EXPRESSION'=>null];
        foreach($s['checks']as$name=>$c)$a['checks'][]=['TABLE_NAME'=>$t,'CONSTRAINT_NAME'=>$name,'ENFORCED'=>'YES','CHECK_CLAUSE'=>$c['expression']];
    }return $a;
}
$state=[];$total=0;
foreach($plan['statements']as$i=>$s){$yes(hash('sha256',$s['sql'])===$s['sql_sha256']);$yes($s['position']===$i+1&&$s['requires_prefix']===$i);$yes($s['verb']==='CREATE TABLE'||$s['verb']==='ALTER TABLE');$yes(!preg_match('/\b(drop|truncate|delete|insert|update)\s+(?:table|from|into|[a-z_]+\s+set)\b/i',$s['sql']));$state[$s['table']]=$s['expected_target_after'];$f=fixture($state);$result=W15P2Inspector::compare($state,$f);$yes($result['passed']);$total+=$result['assertions'];}
$final=fixture($state);$bad=$final;$bad['columns'][0]['IS_NULLABLE']='YES';$no(fn()=>W15P2Inspector::compare($state,$bad));
$bad=$final;$bad['columns'][0]['COLUMN_TYPE']='int unsigned';$no(fn()=>W15P2Inspector::compare($state,$bad));
$bad=$final;$bad['tables'][]=['TABLE_NAME'=>'alien'];$no(fn()=>W15P2Inspector::compare($state,$bad));
$bad=$final;$bad['checks'][0]['ENFORCED']='NO';$no(fn()=>W15P2Inspector::compare($state,$bad));
$bad=$final;$bad['checks'][0]['CHECK_CLAUSE']='inventory_representation_version = 999';$no(fn()=>W15P2Inspector::compare($state,$bad));
$expr="CASE WHEN cash_refund_version = 1 AND estado = 'abierta' THEN user_id ELSE NULL END";$tree=W15P2Expression::tree($expr);
$yes($tree===W15P2Expression::tree("(case when ((`cash_refund_version`=1) AND (`estado`=_utf8mb4'abierta')) then `user_id` else NULL end)"));
$old=json_decode(file_get_contents($root.'/docs/lab-w14/inspection.json'),true,512,JSON_THROW_ON_ERROR);$yes($tree===W15P2Expression::tree($old['generated_expression_raw'],'metadata'));
foreach([str_replace('abierta','cerrada',$expr),str_replace(' AND ',' OR ',$expr),str_replace('THEN user_id','THEN cashier_id',$expr),str_replace('= 1','= 2',$expr)]as$bad)$yes(W15P2Expression::tree($bad)!==$tree);
foreach([$expr.'; DROP TABLE sales',substr($expr,0,-3),$expr.' unknown','a /* comment */ = 1',"estado = _latin1'abierta'"]as$bad)$no(fn()=>W15P2Expression::tree($bad));
$g=['GRANT ALTER, INDEX ON `salon_demo_f1c`.`users` TO `w15_structural`@`127.0.0.1`'];$h=['GRANT INDEX, ALTER ON `salon_demo_f1c`.`users` TO `w15_structural`@`127.0.0.1`'];$yes(W15P2StructuralTarget::grants($g,'w15_structural')===W15P2StructuralTarget::grants($h,'w15_structural'));
foreach(['GRANT ALTER ON *.* TO `w15_structural`@`127.0.0.1`','GRANT ALTER ON `salon_lab_core`.* TO `w15_structural`@`127.0.0.1`','GRANT ALTER ON `salon_demo_f1c`.`users` TO `other`@`127.0.0.1`']as$g)$no(fn()=>W15P2StructuralTarget::grants([$g],'w15_structural'));
$result=['passed'=>true,'test_assertions'=>$n,'metadata_assertions_on_synthetic_fixtures'=>$total,'ddl_positions_tested'=>178,'SQL_executed'=>0,'PDO_drivers'=>0,'warning'=>'Metadata doubles and retained 8.4.3 expression fixture, not SQL acceptance on 8.4.13'];
file_put_contents($root.'/docs/lab-w15-p2-r1/offline-selftest.json',json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));echo json_encode($result).PHP_EOL;
