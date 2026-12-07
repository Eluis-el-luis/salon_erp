<?php
declare(strict_types=1);
require_once __DIR__.'/W15P2Expression.php';
final class W15P2Inspector
{
    public static function column(string $definition):array
    {
        if(!preg_match('/^((?:enum\((?:[^\']|\'(?:[^\']|\'\')*\')*\)|[a-z]+(?:\(\d+(?:,\s*\d+)?\))?)(?: unsigned)?)(.*)$/isD',$definition,$m))throw new RuntimeException('Unknown column contract '.$definition);
        $type=strtolower(preg_replace('/\s+/','',$m[1]));$type=str_replace('unsigned',' unsigned',$type);
        $tail=$m[2];$gen=null;
        if(preg_match('/^\s+as \((.*)\) stored$/isD',$tail,$g))$gen=$g[1];
        elseif(str_contains(strtolower($tail),' as '))throw new RuntimeException('Unknown generated declaration');
        $default=null;
        if(preg_match('/\bdefault\s+(\'(?:[^\']|\'\')*\'|CURRENT_TIMESTAMP(?:\(\))?)/i',$tail,$d))$default=strtoupper($d[1])==='CURRENT_TIMESTAMP'||strtoupper($d[1])==='CURRENT_TIMESTAMP()'?'CURRENT_TIMESTAMP':str_replace("''","'",substr($d[1],1,-1));
        return ['type'=>$type,'nullable'=>!str_contains(strtolower($tail),'not null'),'default'=>$default,'generated'=>$gen,'auto_increment'=>str_contains(strtolower($tail),'auto_increment')];
    }
    public static function snapshot(PDO $db):array
    {
        $queries=[
            'tables'=>"SELECT TABLE_NAME,ENGINE,TABLE_COLLATION,TABLE_TYPE FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_demo_f1c' ORDER BY TABLE_NAME",
            'columns'=>"SELECT TABLE_NAME,COLUMN_NAME,ORDINAL_POSITION,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION,CHARACTER_SET_NAME,COLLATION_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='salon_demo_f1c' ORDER BY TABLE_NAME,ORDINAL_POSITION",
            'indexes'=>"SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME,SUB_PART,COLLATION,INDEX_TYPE,IS_VISIBLE,EXPRESSION FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='salon_demo_f1c' ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX",
            'foreign_keys'=>"SELECT k.TABLE_NAME,k.CONSTRAINT_NAME,k.COLUMN_NAME,k.ORDINAL_POSITION,k.REFERENCED_TABLE_SCHEMA,k.REFERENCED_TABLE_NAME,k.REFERENCED_COLUMN_NAME,r.DELETE_RULE,r.UPDATE_RULE FROM information_schema.KEY_COLUMN_USAGE k JOIN information_schema.REFERENTIAL_CONSTRAINTS r ON r.CONSTRAINT_SCHEMA=k.CONSTRAINT_SCHEMA AND r.TABLE_NAME=k.TABLE_NAME AND r.CONSTRAINT_NAME=k.CONSTRAINT_NAME WHERE k.CONSTRAINT_SCHEMA='salon_demo_f1c' ORDER BY k.TABLE_NAME,k.CONSTRAINT_NAME,k.ORDINAL_POSITION",
            'checks'=>"SELECT t.TABLE_NAME,t.CONSTRAINT_NAME,t.ENFORCED,c.CHECK_CLAUSE FROM information_schema.TABLE_CONSTRAINTS t JOIN information_schema.CHECK_CONSTRAINTS c ON c.CONSTRAINT_SCHEMA=t.CONSTRAINT_SCHEMA AND c.CONSTRAINT_NAME=t.CONSTRAINT_NAME WHERE t.CONSTRAINT_SCHEMA='salon_demo_f1c' AND t.CONSTRAINT_TYPE='CHECK' ORDER BY t.TABLE_NAME,t.CONSTRAINT_NAME",
            'schema'=>"SELECT DEFAULT_CHARACTER_SET_NAME,DEFAULT_COLLATION_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME='salon_demo_f1c'",
            'objects'=>"SELECT 'trigger' kind,TRIGGER_NAME name FROM information_schema.TRIGGERS WHERE TRIGGER_SCHEMA='salon_demo_f1c' UNION ALL SELECT 'routine',ROUTINE_NAME FROM information_schema.ROUTINES WHERE ROUTINE_SCHEMA='salon_demo_f1c' UNION ALL SELECT 'event',EVENT_NAME FROM information_schema.EVENTS WHERE EVENT_SCHEMA='salon_demo_f1c'",
        ];$result=[];foreach($queries as$k=>$q)$result[$k]=$db->query($q)->fetchAll(PDO::FETCH_ASSOC);return $result;
    }
    public static function compare(array $expected,array $actual):array
    {
        $n=0;$check=static function(bool $ok,string $name)use(&$n):void{if(!$ok)throw new RuntimeException('Metadata mismatch: '.$name);$n++;};
        $check($actual['schema']===[['DEFAULT_CHARACTER_SET_NAME'=>'utf8mb4','DEFAULT_COLLATION_NAME'=>'utf8mb4_unicode_ci']],'schema defaults');
        $check($actual['objects']===[],'unknown trigger/routine/event');
        $names=array_keys($expected);$names[]='w15_technical_probe';sort($names);$observed=array_column($actual['tables'],'TABLE_NAME');sort($observed);$check($names===$observed,'complete table set');
        foreach($expected as$table=>$spec){
            $rows=array_values(array_filter($actual['tables'],fn($r)=>$r['TABLE_NAME']===$table));
            $check(count($rows)===1&&$rows[0]['ENGINE']==='InnoDB'&&$rows[0]['TABLE_TYPE']==='BASE TABLE'&&$rows[0]['TABLE_COLLATION']==='utf8mb4_unicode_ci',$table.' engine/collation');
            $cols=array_values(array_filter($actual['columns'],fn($r)=>$r['TABLE_NAME']===$table));
            $check(array_column($cols,'COLUMN_NAME')===$spec['column_order'],$table.' column order');
            foreach($cols as$i=>$c){$name=$c['COLUMN_NAME'];$d=self::column($spec['columns'][$name]);
                $actualType=strtolower(preg_replace('/\s+/','',$c['COLUMN_TYPE']));$actualType=str_replace('unsigned',' unsigned',$actualType);
                $check($actualType===$d['type'],$table.'.'.$name.' type');$check((int)$c['ORDINAL_POSITION']===$i+1,$table.'.'.$name.' ordinal');
                $check(($c['IS_NULLABLE']==='YES')===$d['nullable'],$table.'.'.$name.' nullable');
                $default=$c['COLUMN_DEFAULT'];if($default!==null&&preg_match('/^current_timestamp(?:\(\))?$/iD',$default))$default='CURRENT_TIMESTAMP';
                $want=$d['default'];if(preg_match('/^(?:bigint|int|tinyint|decimal)/i',$d['type'])&&$default!==null&&$want!==null){$default=W15P2Expression::number($default);$want=W15P2Expression::number($want);}
                $check($default===$want,$table.'.'.$name.' default');$extra=strtolower($c['EXTRA']);
                if($d['generated']!==null){$check($extra==='stored generated',$table.'.'.$name.' STORED');$check(W15P2Expression::tree($d['generated'])===W15P2Expression::tree($c['GENERATION_EXPRESSION'],'metadata'),$table.'.'.$name.' generated AST');}
                else{$check($c['GENERATION_EXPRESSION']==='',$table.'.'.$name.' nongenerated');$allowed=$d['auto_increment']?'auto_increment':($want==='CURRENT_TIMESTAMP'?'default_generated':'');$check($extra===$allowed,$table.'.'.$name.' EXTRA');}
                if(preg_match('/^(?:varchar|char|text|enum)/',$d['type']))$check($c['CHARACTER_SET_NAME']==='utf8mb4'&&$c['COLLATION_NAME']==='utf8mb4_unicode_ci',$table.'.'.$name.' charset');
            }
            $idx=[];foreach($actual['indexes']as$r){if($r['TABLE_NAME']!==$table)continue;$name=$r['INDEX_NAME'];$check($r['SUB_PART']===null&&$r['EXPRESSION']===null&&$r['INDEX_TYPE']==='BTREE'&&$r['IS_VISIBLE']==='YES'&&$r['COLLATION']==='A',$table.'.'.$name.' index definition');$idx[$name]['columns'][]=$r['COLUMN_NAME'];$idx[$name]['unique']=(int)$r['NON_UNIQUE']===0;}
            foreach($spec['indexes']as$name=>$i){$check(isset($idx[$name])&&$idx[$name]['columns']===$i['columns']&&$idx[$name]['unique']===$i['unique'],$table.'.'.$name.' explicit index');unset($idx[$name]);}
            foreach($idx as$name=>$i){$f=$spec['foreign_keys'][$name]??null;$check($f!==null&&!$i['unique']&&$i['columns']===$f['columns'],$table.'.'.$name.' exact implicit FK index');}
            foreach($spec['foreign_keys']as$name=>$f){$support=false;foreach($actual['indexes']as$r){if($r['TABLE_NAME']!==$table)continue;$all=array_values(array_filter($actual['indexes'],fn($j)=>$j['TABLE_NAME']===$table&&$j['INDEX_NAME']===$r['INDEX_NAME']));if(array_slice(array_column($all,'COLUMN_NAME'),0,count($f['columns']))===$f['columns']){$support=true;break;}}$check($support,$table.'.'.$name.' child index');}
            $foreign=[];foreach($actual['foreign_keys']as$r){if($r['TABLE_NAME']!==$table)continue;$check($r['REFERENCED_TABLE_SCHEMA']==='salon_demo_f1c',$table.' parent schema');$name=$r['CONSTRAINT_NAME'];$foreign[$name]['columns'][]=$r['COLUMN_NAME'];$foreign[$name]['references'][]=$r['REFERENCED_COLUMN_NAME'];$foreign[$name]['parent']=$r['REFERENCED_TABLE_NAME'];$foreign[$name]['delete']=$r['DELETE_RULE'];$foreign[$name]['update']=$r['UPDATE_RULE'];}
            $a=array_keys($foreign);$b=array_keys($spec['foreign_keys']);sort($a);sort($b);$check($a===$b,$table.' FK set');
            foreach($spec['foreign_keys']as$name=>$f)foreach(['columns','references','parent','delete','update']as$k){$want=$f[$k];$seen=$foreign[$name][$k];if(in_array($k,['delete','update'],true)){$want=$want==='NO ACTION'?'RESTRICT':$want;$seen=$seen==='NO ACTION'?'RESTRICT':$seen;}$check($want===$seen,$table.'.'.$name.' FK '.$k);}
            $cks=array_values(array_filter($actual['checks'],fn($r)=>$r['TABLE_NAME']===$table));$a=array_column($cks,'CONSTRAINT_NAME');$b=array_keys($spec['checks']);sort($a);sort($b);$check($a===$b,$table.' CHECK set');
            foreach($cks as$c){$check($c['ENFORCED']==='YES',$table.'.'.$c['CONSTRAINT_NAME'].' enforced');$check(W15P2Expression::tree($spec['checks'][$c['CONSTRAINT_NAME']]['expression'])===W15P2Expression::tree($c['CHECK_CLAUSE'],'metadata'),$table.'.'.$c['CONSTRAINT_NAME'].' CHECK AST');}
        }
        return ['passed'=>true,'assertions'=>$n,'tables_verified'=>count($expected)];
    }
}
