<?php
declare(strict_types=1);
require_once __DIR__.'/W13Support.php';
require_once __DIR__.'/W13R1Contract.php';

final class W13R1
{
    public static array $checks=[];
    public static function assert(bool $ok,string $name):void{if(!$ok)throw new RuntimeException($name);self::$checks[]=$name;}
    public static function manifest():array{
        $m=json_decode(file_get_contents(__DIR__.'/w13-r1-remaining-ddl.json'),true,512,JSON_THROW_ON_ERROR);
        self::assert($m===W13R1Contract::build()&&$m['manifest_sha256']===W13R1Contract::digest($m),'sealed_manifest_matches_pinned_migration');return $m;
    }
    public static function hashes():array{
        $r=LabW13::hashes(); $root=dirname(__DIR__,2);
        foreach(array_merge(glob($root.'/docs/lab-w13/*.json'),[$root.'/docs/LAB_W13_RESTITUCION_F1B_SQL.md'],glob(LabIdentity::ROOT.'/evidence/w13-*.json'))as$p){
            if(str_contains(basename($p),'w13-r1-'))continue;$r[$p]=hash_file('sha256',$p);
        }ksort($r);return $r;
    }
    public static function initial(PDO $db):array{
        $old=json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w13/inspection.json'),true,512,JSON_THROW_ON_ERROR)['metadata'];
        self::assert(LabW13::metadata($db)===$old,'exact_partial_metadata_matches_W13_inspection');
        $cols=array_values(array_filter($old['columns'],fn($c)=>$c['TABLE_NAME']==='sales'&&str_starts_with($c['COLUMN_NAME'],'unit_')));
        self::assert(count($cols)===2&&array_column($cols,'COLUMN_TYPE')===['tinyint unsigned','json']&&array_column($cols,'IS_NULLABLE')===['YES','YES']&&array_column($cols,'COLUMN_DEFAULT')===[null,null],'two_exact_nullable_sale_columns');
        foreach(['sale_details'=>['f1b_detail_identity',['id','sale_id','item_id']],'lotes'=>['f1b_lot_identity',['id','item_id']],'stock_ledger_entries'=>['f1b_ledger_identity',['id','item_id','referencia_id']]]as$t=>[$name,$cols]){
            $i=array_values(array_filter($old['indexes'],fn($r)=>$r['TABLE_NAME']===$t&&$r['INDEX_NAME']===$name));
            self::assert(array_column($i,'COLUMN_NAME')===$cols&&array_unique(array_column($i,'NON_UNIQUE'))===[0],'exact_parent_unique_'.$name);
        }return $old;
    }
    public static function history(PDO $db):array{
        $baseline=LabW13::baseline();$counts=[];
        self::assert(LabW13::historical($db),'all_historical_original_values_preserved');
        foreach($baseline as$t=>$rows){$counts[$t]=(int)$db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn();self::assert($counts[$t]===count($rows),'unchanged_row_count_'.$t);}
        self::assert((int)$db->query('SELECT COUNT(*) FROM sales WHERE unit_inventory_version IS NOT NULL OR unit_return_evidence IS NOT NULL')->fetchColumn()===0,'all_sales_version_and_evidence_NULL');
        return $counts;
    }
    public static function show(PDO $db):array{
        $r=[];foreach(LabW13::metadata($db)['tables']as$t){$name=$t['TABLE_NAME'];$r[$name]=$db->query("SHOW CREATE TABLE `$name`")->fetch(PDO::FETCH_NUM)[1];}return $r;
    }
    public static function state(PDO $db,array $m,int $done,array $initial):array{
        $meta=LabW13::metadata($db);$old=$meta;
        foreach($old as$key=>&$rows)$rows=array_values(array_filter($rows,fn($r)=>!in_array($r['TABLE_NAME']??'',array_keys($m['columns']),true)&&!in_array($r['CONSTRAINT_NAME']??'',['f1b_sale_version','f1b_movement_sign','f1b_allocation_sign'],true)));unset($rows);
        self::assert($old===$initial,'prior_schema_unchanged_except_authorized_objects');
        $present=[];$names=[];$allowedIndices=[];
        foreach($m['remaining']as$i=>$step){$s=$step['expected'];$t=$s['table'];$kind=$s['kind'];$installed=$i<$done;
            if($kind==='create'){
                $found=array_values(array_filter($meta['tables'],fn($r)=>$r['TABLE_NAME']===$t));
                self::assert(count($found)===($installed?1:0),'table_presence_'.$t.'_'.$done);
                if(!$installed)continue;
                self::assert($found[0]['ENGINE']==='InnoDB','InnoDB_'.$t);$present[]=$t;$names[$t]=['PRIMARY'];$allowedIndices[$t]=['PRIMARY'=>['id']];
                $actual=array_values(array_filter($meta['columns'],fn($r)=>$r['TABLE_NAME']===$t));$expected=$m['columns'][$t];
                self::assert(count($actual)===count($expected),'exact_column_count_'.$t);
                foreach($expected as$j=>$c){$a=$actual[$j];$type=match($c['type']){'bigInteger'=>'bigint','integer'=>'int','decimal'=>'decimal('.$c['total'].','.$c['places'].')','timestamp'=>'timestamp',default=>throw new RuntimeException('Column type unsupported')};if($c['unsigned']??false)$type.=' unsigned';
                    self::assert($a['COLUMN_NAME']===$c['name']&&$a['COLUMN_TYPE']===$type&&$a['IS_NULLABLE']===(($c['nullable']??false)?'YES':'NO')&&$a['COLUMN_DEFAULT']===null,'exact_column_'.$t.'.'.$c['name']);
                    $extra=isset($c['storedAs'])?'STORED GENERATED':(($c['autoIncrement']??false)?'auto_increment':'');
                    self::assert($a['EXTRA']===$extra,'column_extra_'.$t.'.'.$c['name']);
                    if(isset($c['storedAs']))self::assert(W13R1Expression::tree($a['GENERATION_EXPRESSION'])===W13R1Expression::tree($c['storedAs']),'generated_source_guard_expression');
                    else self::assert($a['GENERATION_EXPRESSION']==='','no_unexpected_generated_expression');
                }
                continue;
            }
            $found=array_values(array_filter($meta['constraints'],fn($r)=>$r['TABLE_NAME']===$t&&$r['CONSTRAINT_NAME']===$s['name']));
            self::assert(count($found)===($installed?1:0),'constraint_presence_'.$s['name'].'_'.$done);
            if(!$installed)continue;
            if($t!=='sales')$names[$t][]=$s['name'];
            self::assert($found[0]['CONSTRAINT_TYPE']===match($kind){'check'=>'CHECK','unique'=>'UNIQUE','foreign'=>'FOREIGN KEY'},'constraint_type_'.$s['name']);
            if($kind==='check'){
                $c=array_values(array_filter($meta['checks'],fn($r)=>$r['CONSTRAINT_NAME']===$s['name']));
                self::assert(count($c)===1&&$found[0]['ENFORCED']==='YES'&&W13R1Expression::tree($c[0]['CHECK_CLAUSE'])===W13R1Expression::tree($s['expression']),'enforced_CHECK_definition_'.$s['name']);
            }else{
                $keys=array_values(array_filter($meta['keys'],fn($r)=>$r['TABLE_NAME']===$t&&$r['CONSTRAINT_NAME']===$s['name']));
                self::assert(array_column($keys,'COLUMN_NAME')===$s['columns']&&array_column($keys,'ORDINAL_POSITION')===range(1,count($s['columns'])),'ordered_constraint_columns_'.$s['name']);
                if($kind==='unique'){$allowedIndices[$t][$s['name']]=$s['columns'];self::assert(array_column($keys,'REFERENCED_TABLE_NAME')===array_fill(0,count($keys),null),'unique_not_foreign_'.$s['name']);}
                else{
                    self::assert(array_column($keys,'REFERENCED_TABLE_NAME')===array_fill(0,count($keys),$s['references'])&&array_column($keys,'REFERENCED_COLUMN_NAME')===$s['reference_columns'],'exact_FK_reference_'.$s['name']);
                    $q=$db->prepare("SELECT UPDATE_RULE,DELETE_RULE,REFERENCED_TABLE_NAME,UNIQUE_CONSTRAINT_SCHEMA FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='salon_lab_core' AND TABLE_NAME=? AND CONSTRAINT_NAME=?");$q->execute([$t,$s['name']]);$r=$q->fetch(PDO::FETCH_ASSOC);
                    self::assert($r===['UPDATE_RULE'=>'RESTRICT','DELETE_RULE'=>'RESTRICT','REFERENCED_TABLE_NAME'=>$s['references'],'UNIQUE_CONSTRAINT_SCHEMA'=>'salon_lab_core'],'FK_restrict_rules_'.$s['name']);
                    $allowedIndices[$t][$s['name']]=$s['columns'];
                }
            }
        }
        foreach($present as$t){
            self::assert((int)$db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn()===0,'empty_new_table_'.$t);
            $actual=array_column(array_values(array_filter($meta['constraints'],fn($r)=>$r['TABLE_NAME']===$t)),'CONSTRAINT_NAME');sort($actual);sort($names[$t]);self::assert($actual===$names[$t],'no_extra_constraints_'.$t);
            $indices=[];foreach($meta['indexes']as$r)if($r['TABLE_NAME']===$t)$indices[$r['INDEX_NAME']][]=$r;
            foreach($indices as$name=>$rows){self::assert(isset($allowedIndices[$t][$name])&&array_column($rows,'COLUMN_NAME')===$allowedIndices[$t][$name],'exact_index_columns_'.$name);$isUnique=$name==='PRIMARY'||count(array_filter(array_slice($m['remaining'],0,$done),fn($s)=>$s['expected']['kind']==='unique'&&($s['expected']['name']??'')===$name))>0;self::assert(array_unique(array_column($rows,'NON_UNIQUE'))===[$isUnique?0:1],'index_uniqueness_'.$name);}
            self::assert(isset($indices['PRIMARY'])&&array_column($indices['PRIMARY'],'COLUMN_NAME')===['id'],'primary_key_'.$t);
        }
        return $meta;
    }
    public static function save(string$name,array$r,bool$progress=false):void{
        if(!preg_match('/^w13-r1-[a-z-]+\.json$/D',$name))throw new RuntimeException('R1 evidence name');
        $p=LabIdentity::ROOT.'/evidence/'.$name;if(!$progress&&file_exists($p))throw new RuntimeException('R1 overwrite rejected');
        file_put_contents($p,json_encode($r,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX);
    }
}
