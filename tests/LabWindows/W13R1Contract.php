<?php
declare(strict_types=1);

// Offline compilation of two pinned Blueprint declarations only. Never calls up().
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;

final class W13R1Contract
{
    public const MIGRATION = 'database/migrations/2026_12_03_000001_create_unit_inventory_trace.php';
    public const SOURCE_HASH = 'ab984aefb50072d3b81fad775e83b0ebcfcfd94d25fefb78187e9aaac323e3d4';
    public const UUID = '9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b';
    public static function digest(array $m): string { unset($m['manifest_sha256']); return hash('sha256', json_encode($m, JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)); }
    public static function normalizedGrants(array $grants):array{
        $r=[];foreach($grants as$grant){
            if(!preg_match('/^GRANT ([A-Z, ]+) ON (.+) TO `lab_w01_provision`@`127\.0\.0\.1`$/D',$grant,$m))throw new RuntimeException('Unrecognized provision grant');
            $privileges=explode(', ',$m[1]);sort($privileges);$r[]=implode(', ',$privileges).' ON '.$m[2];
        }sort($r);return $r;
    }
    public static function build(): array
    {
        $root=dirname(__DIR__,2); $source=file_get_contents($root.'/'.self::MIGRATION);
        if(hash('sha256',$source)!==self::SOURCE_HASH)throw new RuntimeException('Immutable migration hash mismatch');
        $up=explode('    public function down()', $source)[0];
        preg_match_all("/DB::statement\('([^']+)'\);/",$up,$matches);
        if(count($matches[1])!==3)throw new RuntimeException('Three pinned CHECK declarations required');
        $connection=new MySqlConnection(static function():never{throw new RuntimeException('Offline compiler cannot connect');},'salon_lab_core','',['driver'=>'mysql','version'=>'8.4.3']);
        $connection->useDefaultSchemaGrammar();
        $steps=[]; $columns=[];
        $append=static function(string$sql)use(&$steps):void{
            if(preg_match('/\b(drop|truncate)\b|;/i',$sql))throw new RuntimeException('Nonadditive contract rejected');
            if(!preg_match('/^(create table|alter table)\s+`?([a-z_]+)`?\s+/i',$sql,$m)||!in_array($m[2],['sales','stock_unit_movements','stock_unit_lot_allocations'],true))throw new RuntimeException('Target outside F1b');
            $spec=['table'=>$m[2]];
            if(strtolower($m[1])==='create table')$spec['kind']='create';
            elseif(preg_match('/add constraint (\w+) CHECK \((.*)\)$/is',$sql,$x))$spec+=['kind'=>'check','name'=>$x[1],'expression'=>$x[2]];
            elseif(preg_match('/add unique `([^`]+)`\(([^)]+)\)/i',$sql,$x))$spec+=['kind'=>'unique','name'=>$x[1],'columns'=>self::names($x[2])];
            elseif(preg_match('/add constraint `([^`]+)` foreign key \(([^)]+)\) references `([^`]+)` \(([^)]+)\) on delete restrict on update restrict$/i',$sql,$x))$spec+=['kind'=>'foreign','name'=>$x[1],'columns'=>self::names($x[2]),'references'=>$x[3],'reference_columns'=>self::names($x[4]),'delete'=>'RESTRICT','update'=>'RESTRICT'];
            else throw new RuntimeException('Statement not recognized as a pinned additive object: '.$sql);
            $steps[]=['order'=>count($steps)+1,'sql'=>$sql,'sql_sha256'=>hash('sha256',$sql),'expected'=>$spec];
        };
        $append($matches[1][0]);
        foreach(['stock_unit_movements','stock_unit_lot_allocations']as$i=>$table){
            // Fixed, hash-pinned source; evaluate only the declaration, never migration code.
            $start=strpos($up,"Schema::create('$table', function (Blueprint \$t) {");
            if($start===false)throw new RuntimeException('Blueprint declaration missing');
            $begin=strpos($up,'function (Blueprint $t) {',$start); $end=strpos($up,"\n        });",$begin);
            $closure=eval('use Illuminate\\Database\\Schema\\Blueprint; return '.substr($up,$begin,$end-$begin)."\n        };" );
            $b=new Blueprint($connection,$table); $b->create(); $closure($b);
            foreach($b->getColumns()as$c)$columns[$table][]=$c->getAttributes();
            foreach($b->toSql()as$sql)$append($sql);
            $append($matches[1][$i+1]);
        }
        $original=json_decode(file_get_contents($root.'/docs/lab-w13/schema-attempt2.json'),true,512,JSON_THROW_ON_ERROR)['completed_statements'];
        if(count($original)!==5)throw new RuntimeException('Exactly five satisfied statements required');
        $m=['format'=>'LAB-W13-R1/1','identity'=>['host'=>'127.0.0.1','port'=>3317,'schema'=>'salon_lab_core','datadir'=>'E:/salon-lab-w01/data/','uuid'=>self::UUID],
            'migration'=>self::MIGRATION,'migration_sha256'=>self::SOURCE_HASH,'already_satisfied'=>array_map(fn($s)=>['sql'=>$s['sql'],'sql_sha256'=>hash('sha256',$s['sql']),'execute'=>false],$original),
            'required_prior_state'=>'Exact metadata equality with immutable W13 inspection; all historical rows unchanged; no F1b data',
            'columns'=>$columns,'remaining'=>$steps,'capability_enabled'=>false];
        $m['manifest_sha256']=self::digest($m);return $m;
    }
    private static function names(string $s):array{return array_map(fn($v)=>trim($v," `"),explode(',',$s));}
}

/** Small expression parser: compares CHECK meaning/precedence, not formatting. */
final class W13R1Expression
{
    private array $t; private int $p=0;
    public static function tree(string $s):array{
        $x=new self; $s=strtolower(str_replace('`','',$s));
        preg_match_all('/\s*(<=|>=|<>|[a-z_][a-z_0-9]*|[0-9]+|[(),=<>+\-])/A',$s,$m);
        $x->t=$m[1]; if(preg_replace('/\s+/','',$s)!==implode('',$x->t))throw new RuntimeException('Unsupported contract expression');
        $r=$x->expr();if($x->p!==count($x->t))throw new RuntimeException('Expression trailing tokens');return $r;
    }
    private function peek():?string{return $this->t[$this->p]??null;}
    private function take(?string $v=null):string{$r=$this->t[$this->p++]??'';if($v!==null&&$r!==$v)throw new RuntimeException('Expression syntax');return $r;}
    private function expr(int $min=0):array{
        $v=$this->take();
        if($v==='('){$left=$this->expr();$this->take(')');}
        elseif($v==='abs'){$this->take('(');$left=['abs',$this->expr()];$this->take(')');}
        elseif($v==='cast'){$this->take('(');$left=['cast',$this->expr()];$this->take('as');$this->take('signed');if($this->peek()==='integer')$this->take();$this->take(')');}
        elseif($v==='case'){$this->take('when');$when=$this->expr();$this->take('then');$then=$this->expr();$this->take('else');$else=$this->expr();$this->take('end');$left=['case',$when,$then,$else];}
        elseif(preg_match('/^[a-z_0-9]+$/D',$v))$left=['atom',$v];else throw new RuntimeException('Expression atom');
        $prec=['or'=>1,'and'=>2,'is'=>3,'between'=>3,'='=>3,'<'=>3,'>'=>3,'<='=>3,'>='=>3,'+'=>4,'-'=>4];
        while(($op=$this->peek())!==null&&isset($prec[$op])&&$prec[$op]>=$min){
            $this->take();$n=$prec[$op];
            if($op==='is'){$not=$this->peek()==='not';if($not)$this->take();$this->take('null');$left=['isnull',$left,$not];}
            elseif($op==='between'){$lo=$this->expr($n+1);$this->take('and');$hi=$this->expr($n+1);$left=['between',$left,$lo,$hi];}
            else{$right=$this->expr($n+1);if(in_array($op,['and','or'],true))$left=array_merge([$op],$left[0]===$op?array_slice($left,1):[$left],$right[0]===$op?array_slice($right,1):[$right]);else $left=[$op,$left,$right];}
        }return $left;
    }
}
