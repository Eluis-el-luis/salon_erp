<?php
declare(strict_types=1);
require_once __DIR__.'/W13R1Contract.php';

final class W13R1BContract
{
    public static function build(): array
    {
        $root=dirname(__DIR__,2);$r1=W13R1Contract::build();
        $saved=json_decode(file_get_contents(__DIR__.'/w13-r1-remaining-ddl.json'),true,512,JSON_THROW_ON_ERROR);
        if($saved!==$r1)throw new RuntimeException('R1 manifest no longer matches immutable migration');
        $failure=json_decode(file_get_contents($root.'/docs/lab-w13-r1/install.json'),true,512,JSON_THROW_ON_ERROR);
        if(count($failure['completed'])!==2)throw new RuntimeException('R1 prefix changed');
        $satisfied=$r1['already_satisfied'];
        foreach(array_slice($r1['remaining'],0,2)as$i=>$s){if($failure['completed'][$i]['sql']!==$s['sql'])throw new RuntimeException('R1 evidence/source mismatch');$satisfied[]=['sql'=>$s['sql'],'sql_sha256'=>$s['sql_sha256'],'execute'=>false];}
        $remaining=[];
        foreach(array_slice($r1['remaining'],2)as$i=>$s){
            $spec=$s['expected'];$kind=$spec['kind'];$t=$spec['table'];
            $priv=match($kind){'create'=>['CREATE'],'unique'=>['INDEX'],'check'=>['ALTER'],'foreign'=>['ALTER','REFERENCES']};
            $remaining[]=['position'=>$i+1,'R1_position'=>$s['order'],'sql'=>$s['sql'],'sql_sha256'=>$s['sql_sha256'],'operation'=>$kind,'table'=>$t,
                'object'=>$spec['name']??$t,'required_privileges'=>$priv,'dependency_prefix'=>7+$i,
                'before'=>['R1_prefix'=>$s['order']-1,'object_absent'=>true,'prior_definitions_exact'=>true],
                'after'=>['R1_prefix'=>$s['order'],'expected'=>$spec,'enforced'=>true]];
        }
        $m=['format'=>'LAB-W13-R1B/1','identity'=>$r1['identity'],'migration'=>$r1['migration'],'migration_sha256'=>$r1['migration_sha256'],
            'parent_manifest_sha256'=>$r1['manifest_sha256'],'parent_manifest_file_sha256'=>hash_file('sha256',__DIR__.'/w13-r1-remaining-ddl.json'),
            'R1_install_evidence_sha256'=>hash_file('sha256',$root.'/docs/lab-w13-r1/install.json'),
            'already_satisfied'=>$satisfied,'remaining'=>$remaining,'columns'=>$r1['columns'],'capability_enabled'=>false];
        $m['manifest_sha256']=W13R1Contract::digest($m);return $m;
    }
    /** Finite vocabulary: only a token-identical statement at its authorized position. */
    public static function recognize(string $sql,int $position,array $m):array
    {
        $s=$m['remaining'][$position-1]??throw new RuntimeException('DDL position outside manifest');
        if(self::tokens($sql)!==self::tokens($s['sql']))throw new RuntimeException('DDL not in closed manifest at this position');
        if(!preg_match('/^\s*(?:alter|create)\s+table\s+`?([a-z_]+)`?\s+/i',$sql,$match)||$match[1]!==$s['table'])throw new RuntimeException('DDL target mismatch');
        return $s;
    }
    private static function tokens(string $sql):array
    {
        if(str_contains($sql,';')||preg_match('/\b(drop|truncate)\b/i',$sql))throw new RuntimeException('Destructive or multiple SQL rejected');
        preg_match_all('/\s*(`?[a-z_][a-z_0-9]*`?|[0-9]+|<=|>=|[(),=<>+\-])/Ai',$sql,$m);
        if(preg_replace('/\s+/','',trim($sql))!==implode('',$m[1]))throw new RuntimeException('Unexpected SQL token');
        return array_map(fn($x)=>strtolower(trim($x,'`')),$m[1]);
    }
    /** Structured grant tuples retain identity, exact scope and each privilege. */
    public static function grants(array $lines):array
    {
        $result=[];
        foreach($lines as$line){
            if(!preg_match('/^GRANT ([A-Z, ]+) ON (\*\.\*|`salon_lab_core`\.(?:\*|`[a-z_]+`)) TO `(lab_w01_provision)`@`(127\.0\.0\.1)`$/D',$line,$m))throw new RuntimeException('Unexpected grant representation/role/identity');
            $priv=explode(', ',$m[1]);if(count(array_unique($priv))!==count($priv))throw new RuntimeException('Duplicate grant privilege');
            foreach($priv as$p){if(!in_array($p,['USAGE','SELECT','INSERT','CREATE','REFERENCES','ALTER','INDEX'],true)||($m[2]==='*.*'&&$p!=='USAGE'))throw new RuntimeException('Unexpected/global privilege');
                $result[]=['user'=>$m[3],'host'=>$m[4],'scope'=>$m[2],'privilege'=>$p];}
        }
        usort($result,fn($a,$b)=>strcmp(json_encode($a),json_encode($b)));
        if(count(array_unique(array_map('json_encode',$result)))!==count($result))throw new RuntimeException('Repeated grant tuple');return $result;
    }
    public static function compare(array $actual,array $expected):array
    {
        $a=self::grants($actual);$e=self::grants($expected);$as=array_map('json_encode',$a);$es=array_map('json_encode',$e);
        return ['actual_original'=>$actual,'expected_original'=>$expected,'actual_normalized'=>$a,'expected_normalized'=>$e,
            'missing'=>array_values(array_diff($es,$as)),'excess'=>array_values(array_diff($as,$es)),'equal'=>$a===$e];
    }
    public static function selftest(array $m):array
    {
        $n=0;$check=static function(bool$ok)use(&$n):void{if(!$ok)throw new RuntimeException('R1B offline check '.($n+1));$n++;};
        $reject=static function(Closure$f)use($check):void{$thrown=false;try{$f();}catch(RuntimeException){$thrown=true;}$check($thrown);};
        $check(count($m['already_satisfied'])===7);$check(count($m['remaining'])===18);$check(W13R1Contract::digest($m)===$m['manifest_sha256']);
        foreach($m['already_satisfied']as$s)$check($s['execute']===false&&!in_array($s['sql'],array_column($m['remaining'],'sql'),true));
        foreach($m['remaining']as$i=>$s){
            $check(self::recognize($s['sql'],$i+1,$m)===$s);$check(self::recognize(str_replace('`','',$s['sql']),$i+1,$m)===$s);
            $check(hash('sha256',$s['sql'])===$s['sql_sha256']);$check($s['R1_position']===$i+3&&$s['dependency_prefix']===$i+7);
            $check($s['required_privileges']===match($s['operation']){'create'=>['CREATE'],'unique'=>['INDEX'],'check'=>['ALTER'],'foreign'=>['ALTER','REFERENCES']});
            $reject(fn()=>self::recognize($s['sql'].'; DROP TABLE sales',$i+1,$m));
            $reject(fn()=>self::recognize(str_replace($s['table'],'unauthorized_table',$s['sql']),$i+1,$m));
            if($i>0)$reject(fn()=>self::recognize($s['sql'],$i,$m));
        }
        foreach(['DROP TABLE sales','TRUNCATE stock_unit_movements','SELECT 1','ALTER TABLE sales ADD COLUMN unapproved INT','CREATE TABLE unexpected (id INT)']as$sql)$reject(fn()=>self::recognize($sql,1,$m));
        $grant=['GRANT ALTER, INDEX ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`'];
        $other=['GRANT INDEX, ALTER ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`'];
        $check(self::compare($grant,$other)['equal']);
        $check(!self::compare(['GRANT ALTER ON `salon_lab_core`.`stock_unit_movements` TO `lab_w01_provision`@`127.0.0.1`'],$grant)['equal']);
        $check(!self::compare(['GRANT ALTER, INDEX ON `salon_lab_core`.* TO `lab_w01_provision`@`127.0.0.1`'],$grant)['equal']);
        foreach([str_replace('lab_w01_provision','root',$grant[0]),str_replace('127.0.0.1','localhost',$grant[0]),'GRANT ALTER ON *.* TO `lab_w01_provision`@`127.0.0.1`','GRANT `some_role`@`%` TO `lab_w01_provision`@`127.0.0.1`']as$g)$reject(fn()=>self::grants([$g]));
        return ['passed'=>true,'assertions_passed'=>$n,'assertions_failed'=>0,'SQL_executed'=>0];
    }
}
