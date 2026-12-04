<?php
declare(strict_types=1);

use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;

/** Closed offline declaration compiler. No migration up(), PDO or SQL execution. */
final class W14Contract
{
    public const MIGRATION='database/migrations/2026_12_04_000001_create_cash_refund_trace.php';
    public const HASH='284a039c92616136619735eb8e57431794166ccec361673a7eba2182562c531d';
    public static function digest(array $m):string{unset($m['manifest_sha256']);return hash('sha256',json_encode($m,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));}
    public static function tokens(string $sql):array{
        $offset=0;$tokens=[];$length=strlen($sql);
        while($offset<$length){if(trim(substr($sql,$offset))==='')break;if(!preg_match('/\G\s*(`[a-z_][a-z_0-9]*`|\'(?:[^\']|\'\')*\'|[a-z_][a-z_0-9]*|[0-9]+|<>|<=|>=|[(),=<>+*\-])/Ai',$sql,$m,0,$offset))throw new RuntimeException('Unrecognized DDL token');$offset+=strlen($m[0]);$token=$m[1];$tokens[]=str_starts_with($token,"'")?$token:strtolower(trim($token,'`'));}
        return $tokens;
    }
    public static function recognize(string $sql,int $position,array $m):array{
        $expected=$m['statements'][$position-1]??throw new RuntimeException('Position outside manifest');
        if(self::tokens($sql)!==self::tokens($expected['sql']))throw new RuntimeException('SQL outside the closed declaration at this position');return$expected;
    }
    public static function build():array{
        $source=file_get_contents(dirname(__DIR__,2).'/'.self::MIGRATION);if(hash('sha256',$source)!==self::HASH)throw new RuntimeException('Immutable F1c migration changed');
        $connection=new MySqlConnection(static function():never{throw new RuntimeException('Offline compiler cannot open PDO');},'salon_lab_core','',['driver'=>'mysql','version'=>'8.4.3']);$connection->useDefaultSchemaGrammar();
        $tokens=token_get_all($source);$statements=[];$columns=[];$tables=['cash_sessions','sales','pagos','asientos_contables','cash_refunds','cash_refund_payments'];
        for($i=0;$i<count($tokens);$i++){
            if(!is_array($tokens[$i])||$tokens[$i][0]!==T_STRING||!in_array($tokens[$i][1],['Schema','DB'],true))continue;
            $prefix='';for($j=$i;$j<min($i+8,count($tokens));$j++){$part=is_array($tokens[$j])?$tokens[$j][1]:$tokens[$j];$prefix.=$part;if($part==='(')break;}
            if(!preg_match('/^(Schema::(?:table|create)|DB::statement)\s*\($/',$prefix))continue;
            $call=$prefix;$depth=1;
            for($j++;$j<count($tokens)&&$depth>0;$j++){$t=$tokens[$j];if(!is_array($t)){if($t==='(')$depth++;if($t===')')$depth--;}$call.=is_array($t)?$t[1]:$t;}
            if($depth!==0)throw new RuntimeException('Unbalanced pinned declaration');$i=$j-1;
            if(str_starts_with($call,'DB::statement')){
                $literal=substr($call,strlen('DB::statement('),-1);$literalTokens=array_values(array_filter(token_get_all('<?php '.$literal),fn($t)=>!is_array($t)||!in_array($t[0],[T_OPEN_TAG,T_WHITESPACE],true)));
                if(count($literalTokens)!==1||!is_array($literalTokens[0])||$literalTokens[0][0]!==T_CONSTANT_ENCAPSED_STRING)throw new RuntimeException('Only pinned SQL string literal');
                $sqls=[eval('return '.$literal.';')];$attrs=[];
            }else{
                if(!preg_match('/^Schema::(table|create)\(\s*\'([a-z_]+)\'\s*,(.*)\)$/s',$call,$m))throw new RuntimeException('Pinned Blueprint syntax');
                $table=$m[2];if(!in_array($table,$tables,true))throw new RuntimeException('Unapproved target');
                $callback=eval('use Illuminate\\Database\\Schema\\Blueprint; return '.$m[3].';');
                $blueprint=new Blueprint($connection,$table);if($m[1]==='create')$blueprint->create();$callback($blueprint);
                $attrs=array_map(fn($c)=>$c->getAttributes(),$blueprint->getColumns());foreach($attrs as$a)$columns[$table][$a['name']]=$a;
                $sqls=$blueprint->toSql();
            }
            foreach($sqls as$sql){
                $lex=self::tokens($sql);if(!in_array($lex[0],['alter','create'],true)||$lex[1]!=='table'||!in_array($lex[2],$tables,true))throw new RuntimeException('Nonadditive SQL target');
                $table=$lex[2];$kind=$lex[0]==='create'?'create':(in_array('foreign',$lex,true)?'foreign':(in_array('unique',$lex,true)?'unique':(in_array('check',$lex,true)?'check':'column')));
                $object=$table;if($kind==='column')$object=$lex[4];elseif(in_array($kind,['foreign','check'],true))$object=$lex[5];elseif($kind==='unique')$object=$lex[5];
                $priv=match($kind){'create'=>['CREATE'],'foreign'=>['ALTER','REFERENCES'],'unique'=>['INDEX'],default=>['ALTER']};
                $statements[]=['position'=>count($statements)+1,'sql'=>$sql,'sql_sha256'=>hash('sha256',$sql),'operation'=>$kind,'table'=>$table,'object'=>$object,'privileges'=>$priv,'requires_prefix'=>count($statements),'expected_before'=>'Object absent; exact previous prefix present','expected_after'=>'Exact pinned SQL definition; InnoDB; enforced CHECK/UNIQUE/FK where applicable'];
            }
        }
        if(count($columns['cash_sessions'])!==3||count($columns['sales'])!==2||count($columns['pagos'])!==1||count($statements)<25)throw new RuntimeException('Incomplete migration capture');
        $m=['format'=>'LAB-W14-DDL/1','identity'=>['host'=>'127.0.0.1','port'=>3317,'database'=>'salon_lab_core','uuid'=>'9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b','datadir'=>'E:/salon-lab-w01/data/'],'migration'=>self::MIGRATION,'migration_sha256'=>self::HASH,'columns'=>$columns,'statements'=>$statements,'capability_enabled'=>false];$m['manifest_sha256']=self::digest($m);return$m;
    }
    public static function selftest(array $m):array{
        $n=0;$assert=static function(bool$b)use(&$n):void{if(!$b)throw new RuntimeException('Offline W14 assertion '.($n+1));$n++;};
        $reject=static function(Closure$f)use($assert):void{$rejected=false;try{$f();}catch(RuntimeException){$rejected=true;}$assert($rejected);};
        $assert($m['manifest_sha256']===self::digest($m));$known=['cash_sessions','sales','pagos','asientos_contables'];
        foreach($m['statements']as$i=>$s){$assert(self::recognize($s['sql'],$i+1,$m)===$s);$assert(self::recognize(str_replace('`','',$s['sql']),$i+1,$m)===$s);$assert($s['requires_prefix']===$i&&hash('sha256',$s['sql'])===$s['sql_sha256']);
            if($s['operation']==='create'){$assert(!in_array($s['table'],$known,true));$known[]=$s['table'];}else $assert(in_array($s['table'],$known,true));
            $reject(fn()=>self::recognize($s['sql'].'; DROP TABLE sales',$i+1,$m));$reject(fn()=>self::recognize(str_replace($s['table'],'unexpected_table',$s['sql']),$i+1,$m));if($i)$reject(fn()=>self::recognize($s['sql'],$i,$m));
            $assert($s['privileges']===match($s['operation']){'create'=>['CREATE'],'foreign'=>['ALTER','REFERENCES'],'unique'=>['INDEX'],default=>['ALTER']});
        }
        foreach(['DROP TABLE sales','TRUNCATE cash_sessions','UPDATE sales SET total=0','ALTER TABLE sales ADD COLUMN not_allowed INT']as$sql)$reject(fn()=>self::recognize($sql,1,$m));
        $assert(count(array_filter($m['statements'],fn($s)=>$s['operation']==='create'))===2);$assert(count(array_filter($m['statements'],fn($s)=>$s['operation']==='check'))===4);
        $actual=['GRANT INDEX, ALTER ON `salon_lab_core`.`cash_sessions` TO `lab_w01_provision`@`127.0.0.1`'];$expected=['GRANT ALTER, INDEX ON `salon_lab_core`.`cash_sessions` TO `lab_w01_provision`@`127.0.0.1`'];
        $assert(W13R1BContract::compare($actual,$expected)['equal']);$assert(!W13R1BContract::compare(['GRANT ALTER ON `salon_lab_core`.`cash_sessions` TO `lab_w01_provision`@`127.0.0.1`'],$expected)['equal']);$assert(!W13R1BContract::compare(['GRANT ALTER, INDEX ON `salon_lab_core`.* TO `lab_w01_provision`@`127.0.0.1`'],$expected)['equal']);
        return ['passed'=>true,'assertions_passed'=>$n,'assertions_failed'=>0,'SQL_executed'=>0,'statements_recognized'=>count($m['statements'])];
    }
}
