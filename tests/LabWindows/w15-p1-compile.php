<?php
declare(strict_types=1);
/** Offline declarations only. Never loads a migration, application, .env or PDO. */
use Illuminate\Database\MySqlConnection;
use Illuminate\Database\Schema\Blueprint;
final class P1Schema {
    public static array $columns=[];
    public static function hasColumn(string $table,string $column):bool{return isset(self::$columns[$table][$column]);}
}
if (PDO::getAvailableDrivers()!==[]) throw new RuntimeException('Use php -n without PDO drivers');
require dirname(__DIR__,2).'/vendor/autoload.php';
final class P1Connection extends MySqlConnection {
    public function isMaria(){return false;}
    public function getServerVersion():string{return '8.4.13';} // compiler dialect, never observed SQL
}
$policy=json_decode(file_get_contents(__DIR__.'/w15-p1-source-policy.json'),true,512,JSON_THROW_ON_ERROR);
$connection=new P1Connection(static fn()=>throw new RuntimeException('No SQL transport in P1'), 'salon_demo_f1c','',['driver'=>'mysql','version'=>'8.4.13']);
$connection->useDefaultSchemaGrammar();
$out=[];$excluded=[];
foreach($policy['sources'] as $file=>$hash){
    $source=file_get_contents(dirname(__DIR__,2).'/'.$file);
    if(!hash_equals($hash,hash('sha256',$source)))throw new RuntimeException('Source changed: '.$file);
    if(str_contains($file,'2026_09_22_000002_')&&P1Schema::hasColumn('detalle_asientos','centro_costo_id')){
        $excluded[]=['source'=>$file,'reason'=>'Original outer hasColumn guard: already in base create'];continue;
    }
    $source=explode('public function down',$source,2)[0];
    $tokens=token_get_all($source);
    for($i=0;$i<count($tokens);$i++){
        if(!is_array($tokens[$i])||$tokens[$i][0]!==T_STRING||!in_array($tokens[$i][1],['Schema','DB'],true))continue;
        $line=$tokens[$i][2];$prefix='';
        for($j=$i;$j<min($i+8,count($tokens));$j++){ $s=is_array($tokens[$j])?$tokens[$j][1]:$tokens[$j];$prefix.=$s;if($s==='(')break; }
        if(!preg_match('/^(Schema::(?:table|create)|DB::statement)\s*\($/',$prefix))continue;
        $call=$prefix;$depth=1;
        for($j++;$j<count($tokens)&&$depth;$j++){$t=$tokens[$j];if(!is_array($t)){if($t==='(')$depth++;if($t===')')$depth--;}$call.=is_array($t)?$t[1]:$t;}
        if($depth)throw new RuntimeException('Unbalanced declaration');$i=$j-1;
        $attrs=[];
        if(str_starts_with($call,'DB::')){
            $literal=substr($call,strlen('DB::statement('),-1);
            $lt=array_values(array_filter(token_get_all('<?php '.$literal),fn($t)=>!is_array($t)||!in_array($t[0],[T_OPEN_TAG,T_WHITESPACE],true)));
            if(count($lt)!==1||!is_array($lt[0])||$lt[0][0]!==T_CONSTANT_ENCAPSED_STRING){$excluded[]=['source'=>$file,'line'=>$line,'reason'=>'Nonliteral SQL; never evaluated'];continue;}
            $sql=eval('return '.$literal.';');
            if(!preg_match('/^ALTER TABLE `?([a-z_]+)`?\s+(ADD|MODIFY)\b/i',$sql,$m)||!in_array($m[1],$policy['tables'],true)){$excluded[]=['source'=>$file,'line'=>$line,'reason'=>'Not an allowlisted additive/folded declaration'];continue;}
            $sqls=[$sql];$table=$m[1];
        }else{
            if(!preg_match('/^Schema::(table|create)\(\s*\'([a-z_]+)\'\s*,(.*)\)$/s',$call,$m))throw new RuntimeException('Unknown declaration syntax');
            $table=$m[2];if(!in_array($table,$policy['tables'],true)){$excluded[]=['source'=>$file,'line'=>$line,'table'=>$table,'reason'=>'Outside product/cash/durable dependency closure'];continue;}
            if(preg_match('/\$this|DB\s*::|\b(?:new|require|include|eval|exec|system)\b/',$m[3]))throw new RuntimeException('Impure callback');
            $callback=eval('use Illuminate\\Database\\Schema\\Blueprint; use P1Schema as Schema; return '.$m[3].';');
            $bp=new Blueprint($connection,$table);if($m[1]==='create')$bp->create();$callback($bp);
            $attrs=array_map(fn($c)=>$c->getAttributes(),$bp->getColumns());
            foreach($attrs as$a)P1Schema::$columns[$table][$a['name']]=true;
            $sqls=$bp->toSql();
        }
        foreach($sqls as$sql)$out[]=['source'=>$file,'source_sha256'=>$hash,'line'=>$line,'declaration_sha256'=>hash('sha256',$call),'table'=>$table,'sql'=>$sql,'columns'=>$attrs];
    }
}
file_put_contents(dirname(__DIR__,2).'/docs/lab-w15-p1/declarations.json',json_encode(['driver_count'=>count(PDO::getAvailableDrivers()),'sql_executed'=>0,'declarations'=>$out,'excluded'=>$excluded],JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo 'Offline declarations compiled: '.count($out).PHP_EOL;
