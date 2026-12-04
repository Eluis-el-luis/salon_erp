<?php
declare(strict_types=1);
require_once __DIR__.'/W13R2Support.php';require_once __DIR__.'/W14Contract.php';
require_once __DIR__.'/W14R1Expression.php';

final class W14
{
    public static array $checks=[];
    public static function check(bool$b,string$n):void{if(!$b)throw new RuntimeException($n);self::$checks[]=$n;}
    public static function hashes():array{
        $root=dirname(__DIR__,2);$paths=[];
        foreach(glob($root.'/docs/lab-w*',GLOB_ONLYDIR)as$d)if(basename($d)!=='lab-w14')$paths=array_merge($paths,glob($d.'/*.json'));
        foreach(glob($root.'/docs/LAB_W*.md')as$p)if(basename($p)!=='LAB_W14_REEMBOLSO_F1C_SQL.md')$paths[]=$p;
        foreach(glob(LabIdentity::ROOT.'/evidence/*.json')as$p)if(!str_starts_with(basename($p),'w14-'))$paths[]=$p;
        foreach(['app/Services/CashRefundService.php','app/Services/CashRefundFunds.php','app/Services/CashRefundGate.php','app/Contracts/CashRefundAuthorization.php','app/Services/UnitInventoryService.php','app/Services/ContabilidadService.php','app/Services/LibroPagosService.php','app/Services/FondosService.php','app/Services/PagoProveedorService.php','app/Http/Controllers/RetiroController.php','app/Http/Controllers/CajaController.php','app/Http/Controllers/VentaController.php','app/Providers/AppServiceProvider.php','config/salon.php',W14Contract::MIGRATION,'docs/H04_F1C_REEMBOLSO_DOCUMENTADO_IMPLEMENTADO.md','docs/DECISIONES_PROVISIONALES_PROTOTIPO.md','docs/MATRIZ_DECISIONES_IMPLEMENTACION.md']as$p)$paths[]=$root.'/'.$p;
        $r=[];foreach($paths as$p)$r[$p]=hash_file('sha256',$p);ksort($r);return$r;
    }
    public static function history(PDO $db,array $baseline):array{
        foreach($baseline as$t=>$rows){$q=$db->query("SELECT COUNT(*) FROM `$t`");self::check((int)$q->fetchColumn()===count($rows),'row_count_'.$t);if(!$rows)continue;$cols=implode(',',array_map(fn($c)=>"`$c`",array_keys($rows[0])));$ids=array_column($rows,'id');$q=$db->prepare("SELECT $cols FROM `$t` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id');$q->execute($ids);self::check($q->fetchAll(PDO::FETCH_ASSOC)===$rows,'historical_values_'.$t);}
        return ['preserved'=>true,'tables'=>count($baseline),'rows'=>array_sum(array_map('count',$baseline))];
    }
    public static function save(string $name,array $value):void{$p=LabIdentity::ROOT.'/evidence/w14-'.$name.'.json';if(!preg_match('/^[a-z-]+$/D',$name)||file_exists($p))throw new RuntimeException('W14 evidence replay');file_put_contents($p,json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX);}
    public static function spec(array $step,array $manifest):array{
        $sql=$step['sql'];$s=['table'=>$step['table'],'kind'=>$step['operation'],'name'=>$step['object']];
        if($s['kind']==='column')$s['column']=$manifest['columns'][$s['table']][$s['name']];
        if(preg_match('/add unique `([^`]+)`\(([^)]+)\)/i',$sql,$m))$s['columns']=self::names($m[2]);
        if(preg_match('/add constraint `([^`]+)` foreign key \(([^)]+)\) references `([^`]+)` \(([^)]+)\) on delete restrict on update restrict$/i',$sql,$m))$s+=['columns'=>self::names($m[2]),'target'=>$m[3],'target_columns'=>self::names($m[4])];
        if($s['kind']==='check'){if(!preg_match('/CHECK \((.*)\)$/s',$sql,$m))throw new RuntimeException('Check declaration');$s['expression']=$m[1];}return$s;
    }
    private static function names(string$s):array{return array_map(fn($v)=>trim($v,' `'),explode(',',$s));}
    private static function column(array$a,array$c,string$t):void{
        $type=match($c['type']){'tinyInteger'=>'tinyint','bigInteger'=>'bigint','json'=>'json','uuid'=>'char(36)','char'=>'char('.$c['length'].')','string'=>'varchar('.$c['length'].')','decimal'=>'decimal('.$c['total'].','.$c['places'].')','timestamp'=>'timestamp',default=>throw new RuntimeException('Unexpected type '.$c['type'])};if($c['unsigned']??false)$type.=' unsigned';
        self::check($a['COLUMN_NAME']===$c['name']&&$a['COLUMN_TYPE']===$type&&$a['IS_NULLABLE']===(($c['nullable']??false)?'YES':'NO')&&$a['COLUMN_DEFAULT']===null,'exact_column_'.$t.'.'.$c['name']);
        self::check($a['EXTRA']===(isset($c['storedAs'])?'STORED GENERATED':(($c['autoIncrement']??false)?'auto_increment':'')),'column_extra_'.$t.'.'.$c['name']);
        if(isset($c['storedAs']))self::check(W14R1Expression::tree($a['GENERATION_EXPRESSION'],'information_schema')===W14R1Expression::tree($c['storedAs']),'generated_expression_'.$t);else self::check($a['GENERATION_EXPRESSION']==='','plain_column_'.$t.'.'.$c['name']);
    }
    public static function state(PDO$db,array$m,int$done,array$base):array{
        $meta=LabW13::metadata($db);$created=[];$addedCols=[];$names=[];$indices=[];
        foreach(array_slice($m['statements'],0,$done)as$step){$s=self::spec($step,$m);$t=$s['table'];$kind=$s['kind'];if($kind==='create'){$created[]=$t;$names[$t][]='PRIMARY';$indices[$t]['PRIMARY']=['cols'=>['id'],'unique'=>true];}
            elseif($kind==='column')$addedCols[$t][]=$s['name'];else{$names[$t][]=$s['name'];if(in_array($kind,['unique','foreign'],true))$indices[$t][$s['name']]=['cols'=>$s['columns'],'unique'=>$kind==='unique'];}
        }
        $old=$meta;foreach($old as$key=>&$rows)$rows=array_values(array_filter($rows,static function($r)use($key,$created,$addedCols,$names,$indices):bool{$t=$r['TABLE_NAME']??null;$n=$r['CONSTRAINT_NAME']??null;if(in_array($t,$created,true))return false;if($key==='columns'&&in_array($r['COLUMN_NAME'],$addedCols[$t]??[],true))return false;if($key==='indexes'&&isset($indices[$t][$r['INDEX_NAME']]))return false;if($key==='checks'){foreach($names as$list)if(in_array($n,$list,true))return false;}elseif($n!==null&&in_array($n,$names[$t]??[],true))return false;return true;}));unset($rows);
        self::check($old===$base,'unchanged_prior_schema_exact_delta_'.$done);
        foreach($m['statements']as$i=>$step){$s=self::spec($step,$m);$t=$s['table'];$kind=$s['kind'];$present=$i<$done;
            if($kind==='create'){$rows=array_values(array_filter($meta['tables'],fn($r)=>$r['TABLE_NAME']===$t));self::check(count($rows)===($present?1:0),'table_presence_'.$t);if(!$present)continue;self::check($rows[0]['ENGINE']==='InnoDB','engine_'.$t);$actual=array_values(array_filter($meta['columns'],fn($r)=>$r['TABLE_NAME']===$t));$cols=array_values($m['columns'][$t]);self::check(count($actual)===count($cols),'column_count_'.$t);foreach($cols as$j=>$c)self::column($actual[$j],$c,$t);self::check((int)$db->query("SELECT COUNT(*) FROM `$t`")->fetchColumn()===0,'empty_'.$t);continue;}
            if($kind==='column'){$rows=array_values(array_filter($meta['columns'],fn($r)=>$r['TABLE_NAME']===$t&&$r['COLUMN_NAME']===$s['name']));self::check(count($rows)===($present?1:0),'column_presence_'.$t.'.'.$s['name']);if($present)self::column($rows[0],$s['column'],$t);continue;}
            $rows=array_values(array_filter($meta['constraints'],fn($r)=>$r['TABLE_NAME']===$t&&$r['CONSTRAINT_NAME']===$s['name']));self::check(count($rows)===($present?1:0),'constraint_presence_'.$s['name']);if(!$present)continue;
            self::check($rows[0]['CONSTRAINT_TYPE']===match($kind){'unique'=>'UNIQUE','foreign'=>'FOREIGN KEY','check'=>'CHECK'}&&$rows[0]['ENFORCED']==='YES','constraint_type_enforced_'.$s['name']);
            if($kind==='check'){$row=array_values(array_filter($meta['checks'],fn($r)=>$r['CONSTRAINT_NAME']===$s['name']))[0];self::check(W14R1Expression::tree($row['CHECK_CLAUSE'],'information_schema')===W14R1Expression::tree($s['expression']),'check_expression_'.$s['name']);}
            else{$keys=array_values(array_filter($meta['keys'],fn($r)=>$r['TABLE_NAME']===$t&&$r['CONSTRAINT_NAME']===$s['name']));self::check(array_column($keys,'COLUMN_NAME')===$s['columns']&&array_column($keys,'ORDINAL_POSITION')===range(1,count($keys)),'ordered_keys_'.$s['name']);if($kind==='foreign'){
                self::check(array_column($keys,'REFERENCED_TABLE_NAME')===array_fill(0,count($keys),$s['target'])&&array_column($keys,'REFERENCED_COLUMN_NAME')===$s['target_columns'],'foreign_target_'.$s['name']);$q=$db->prepare("SELECT UPDATE_RULE,DELETE_RULE,UNIQUE_CONSTRAINT_SCHEMA FROM information_schema.REFERENTIAL_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='salon_lab_core' AND CONSTRAINT_NAME=?");$q->execute([$s['name']]);self::check($q->fetch(PDO::FETCH_ASSOC)===['UPDATE_RULE'=>'RESTRICT','DELETE_RULE'=>'RESTRICT','UNIQUE_CONSTRAINT_SCHEMA'=>'salon_lab_core'],'foreign_rules_'.$s['name']);
            }}
        }
        foreach($created as$t){$actual=array_column(array_values(array_filter($meta['constraints'],fn($r)=>$r['TABLE_NAME']===$t)),'CONSTRAINT_NAME');sort($actual);$expected=$names[$t];sort($expected);self::check($actual===$expected,'no_extra_constraints_'.$t);foreach($meta['indexes']as$idx)if($idx['TABLE_NAME']===$t)self::check(isset($indices[$t][$idx['INDEX_NAME']]),'no_unexpected_index_'.$t.'.'.$idx['INDEX_NAME']);}
        foreach($indices as$t=>$list){$groups=[];foreach($meta['indexes']as$r)if($r['TABLE_NAME']===$t&&isset($list[$r['INDEX_NAME']]))$groups[$r['INDEX_NAME']][]=$r;foreach($list as$n=>$def){if(!isset($groups[$n])){self::check(!$def['unique'],'optional_FK_index_shared_'.$n);continue;}self::check(array_column($groups[$n],'COLUMN_NAME')===$def['cols']&&array_unique(array_column($groups[$n],'NON_UNIQUE'))===[$def['unique']?0:1],'index_definition_'.$n);}}
        return$meta;
    }
}

/** CHECK/CASE AST, including string literals; retains grouping and operator precedence. */
final class W14Expression
{
    private array$t;private int$p=0;
    public static function tree(string$s):array{
        $x=new self;$s=preg_replace('/\b_utf8mb[34](?=\')/i','',$s);$x->t=W14Contract::tokens($s);$r=$x->expr();if($x->p!==count($x->t))throw new RuntimeException('Expression tail');return$r;
    }
    private function peek():?string{return$this->t[$this->p]??null;}
    private function take(?string$v=null):string{$r=$this->t[$this->p++]??'';if($v!==null&&$r!==$v)throw new RuntimeException('Expression syntax');return$r;}
    private function expr(int$min=0):array{
        $v=$this->take();if($v==='('){$l=$this->expr();$this->take(')');}elseif($v==='-')$l=['neg',$this->expr(5)];elseif($v==='case'){$this->take('when');$w=$this->expr();$this->take('then');$a=$this->expr();$this->take('else');$b=$this->expr();$this->take('end');$l=['case',$w,$a,$b];}elseif($v!=='')$l=['atom',$v];else throw new RuntimeException('Empty expression');
        $prec=['or'=>1,'and'=>2,'is'=>3,'='=>3,'<>' =>3,'<'=>3,'>'=>3,'<='=>3,'>='=>3,'+'=>4,'-'=>4];
        while(($op=$this->peek())!==null&&isset($prec[$op])&&$prec[$op]>=$min){$this->take();$n=$prec[$op];if($op==='is'){$not=$this->peek()==='not';if($not)$this->take();$this->take('null');$l=['isnull',$l,$not];}else{$r=$this->expr($n+1);$l=in_array($op,['and','or'],true)?array_merge([$op],$l[0]===$op?array_slice($l,1):[$l],$r[0]===$op?array_slice($r,1):[$r]):[$op,$l,$r];}}return$l;
    }
}
