<?php
declare(strict_types=1);
/** Installation authority only. Not CashRefundAuthorization/TargetProfile, never bound to app. */
final class W15P2StructuralTarget
{
    public const PROFILE='7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91';
    public const PLAN='f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3';
    public const UUID='cc899a60-f0a3-11f1-9888-73d7ddcd6aad';
    public static function canonical(mixed $v):mixed
    {
        if(is_object($v)){$a=get_object_vars($v);ksort($a);$o=new stdClass;foreach($a as$k=>$x)$o->$k=self::canonical($x);return $o;}
        if(is_array($v))return array_map(self::canonical(...),$v);return $v;
    }
    public static function digest(mixed $v):string{return hash('sha256',json_encode(self::canonical($v),JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR));}
    public static function identity(PDO $pdo,string $account):array
    {
        $v=$pdo->query('SELECT VERSION() version,@@server_uuid uuid,@@port port,@@datadir datadir,@@socket socket,@@bind_address bind_address,DATABASE() db,CURRENT_USER() account,CURRENT_ROLE() roles,@@default_storage_engine engine,@@sql_mode sql_mode,CONNECTION_ID() cid,@@foreign_key_checks fk_checks')->fetch(PDO::FETCH_ASSOC);
        foreach(['version'=>'8.4.13','uuid'=>self::UUID,'port'=>'3317','datadir'=>'/var/lib/w15-mysql/','socket'=>'/run/w15-mysql/mysql.sock','bind_address'=>'127.0.0.1','db'=>'salon_demo_f1c','account'=>$account,'roles'=>'NONE','engine'=>'InnoDB','sql_mode'=>'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION','fk_checks'=>'1']as$k=>$expected)
            if((string)$v[$k]!==$expected)throw new RuntimeException('Structural target mismatch: '.$k);
        if($pdo->inTransaction())throw new RuntimeException('DDL transaction not allowed');return $v;
    }
    public static function grants(array $lines,string $account):array
    {
        if(!in_array($account,['w15_structural','w15_writer','w15_observer'],true))throw new RuntimeException('Grant account');$tuples=[];
        foreach($lines as$line){
            if(!preg_match('/^GRANT ([A-Z, ]+) ON (\*\.\*|`salon_demo_f1c`\.(?:\*|`[a-z_]+`)) TO `'.preg_quote($account,'/').'`@`127\.0\.0\.1`$/D',$line,$m))throw new RuntimeException('Unknown grant/role/scope');
            foreach(explode(', ',$m[1])as$p){if(!in_array($p,['USAGE','SELECT','INSERT','UPDATE','CREATE','ALTER','INDEX','REFERENCES'],true)||($m[2]==='*.*'&&$p!=='USAGE'))throw new RuntimeException('Excess/global privilege');$tuples[]=$account.'@127.0.0.1|'.$m[2].'|'.$p;}
        }sort($tuples);if(count($tuples)!==count(array_unique($tuples)))throw new RuntimeException('Duplicate grant');return $tuples;
    }
}
