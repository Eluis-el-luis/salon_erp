<?php
declare(strict_types=1);
require_once __DIR__.'/W14Contract.php';require_once __DIR__.'/W14R1Expression.php';require_once __DIR__.'/W13R1BContract.php';

final class W14R1Contract
{
    public static function fixtures():array
    {
        $root=dirname(__DIR__,2);$inspection=json_decode(file_get_contents($root.'/docs/lab-w14/inspection.json'),true,512,JSON_THROW_ON_ERROR);
        $source=W14Contract::build()['columns']['cash_sessions']['f1c_open_owner']['storedAs'];
        if(!preg_match('/^\s*`f1c_open_owner` bigint unsigned GENERATED ALWAYS AS \((.*)\) STORED,?$/m',$inspection['show_create']['cash_sessions'],$m))throw new RuntimeException('Original SHOW CREATE expression missing');
        return ['migration'=>$source,'information_schema'=>$inspection['generated_expression_raw'],'show_create'=>$m[1]];
    }
    public static function build():array
    {
        $original=W14Contract::build();$saved=json_decode(file_get_contents(__DIR__.'/w14-ddl-manifest.json'),true,512,JSON_THROW_ON_ERROR);
        if($original!==$saved)throw new RuntimeException('Immutable W14 manifest changed');
        $path=dirname(__DIR__,2).'/docs/lab-w14/install.json';$installation=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        if(count($installation['completed'])!==3)throw new RuntimeException('Expected three original completed operations');
        $satisfied=[];foreach(array_slice($original['statements'],0,3)as$i=>$s){if($installation['completed'][$i]['sql']!==$s['sql']||$installation['completed'][$i]['SQLSTATE']!=='00000')throw new RuntimeException('Original completion evidence mismatch');$s['execute']=false;$satisfied[]=$s;}
        $remaining=[];
        foreach(array_slice($original['statements'],3)as$i=>$s){$s['original_position']=$s['position'];$s['position']=$i+1;$s['execute']=true;$s['requires_original_prefix']=$s['requires_prefix'];$s['requires_prefix']=$i;$remaining[]=$s;}
        $m=['format'=>'LAB-W14-R1/1','identity'=>$original['identity'],'migration'=>$original['migration'],'migration_sha256'=>$original['migration_sha256'],
            'parent_manifest_sha256'=>$original['manifest_sha256'],'parent_file_sha256'=>hash_file('sha256',__DIR__.'/w14-ddl-manifest.json'),'original_install_evidence_sha256'=>hash_file('sha256',$path),
            'satisfied'=>$satisfied,'remaining'=>$remaining,'columns'=>$original['columns'],'generated_expression_ast'=>W14R1Expression::tree(self::fixtures()['migration']),
            'F1c_capability_enabled'=>false];$m['manifest_sha256']=W14Contract::digest($m);return$m;
    }
    public static function selftest():array
    {
        $count=0;$assert=static function(bool$ok,string$name)use(&$count):void{if(!$ok)throw new RuntimeException('R1 offline test: '.$name);$count++;};
        $reject=static function(Closure$f,string$name)use($assert):void{$failed=false;try{$f();}catch(RuntimeException){$failed=true;}$assert($failed,$name);};
        $f=self::fixtures();$canonical=W14R1Expression::tree($f['migration']);
        $reject(fn()=>W14Contract::tokens(preg_replace('/\b_utf8mb[34](?=\')/i','',$f['information_schema'])),'reproduces_old_lexer_failure');
        foreach(['migration'=>'sql','information_schema'=>'information_schema','show_create'=>'sql']as$k=>$mode)$assert(W14R1Expression::tree($f[$k],$mode)===$canonical,'original_fixture_'.$k);
        $assert(W14R1Expression::tree("(case when (((`cash_refund_version` = 1)) AnD (`estado` = _utf8mb4'abierta')) then (`user_id`) else (null) end)")===$canonical,'case_backticks_charset_parentheses');
        $encode=static function(string$s):string{$out='';for($i=0;$i<strlen($s);$i++){if(in_array($s[$i],["\\","'"],true))$out.="\\";$out.=$s[$i];}return$out;};
        foreach(["'O''Brien'","'O\\'Brien'","'a\\\\b'","'abierta''x'","'a\\nb'"]as$literal){$sql='estado = '.$literal;$assert(W14R1Expression::tree($sql)===W14R1Expression::tree($encode($sql),'information_schema'),'single_representation_layer_preserves_literal');}
        $assert(W14R1Expression::tree("estado = 'O''Brien'")===W14R1Expression::tree("estado = 'O\\'Brien'"),'SQL_doubled_and_escaped_quote');
        $assert(W14R1Expression::tree("estado = 'abierta''x'")!==W14R1Expression::tree("estado = 'abiertax'"),'real_quote_not_removed');
        $reject(fn()=>W14R1Expression::tree($f['information_schema'],'sql'),'encoded_representation_not_raw_SQL');
        foreach([
            str_replace("'abierta'","'cerrada'",$f['migration']),str_replace('= 1','= 2',$f['migration']),str_replace('THEN user_id','THEN cashier_id',$f['migration']),
            str_replace('ELSE NULL','ELSE user_id',$f['migration']),str_replace(' AND ',' OR ',$f['migration']),str_replace("'abierta'","'abierta''x'",$f['migration']),
            'CASE WHEN (cash_refund_version = 1 OR estado = \'abierta\') AND user_id = 2 THEN user_id ELSE NULL END',
        ]as$bad){$different=false;try{$different=W14R1Expression::tree($bad)!==$canonical;}catch(RuntimeException){$different=true;}$assert($different,'altered_contract_rejected');}
        foreach([substr($f['migration'],0,-3),$f['migration'].'; DROP TABLE cash_sessions',$f['migration'].' UNKNOWN_TOKEN',"CASE WHEN estado = 'abierta THEN user_id ELSE NULL END",'CASE WHEN THEN user_id ELSE NULL END','user_id @ 1',"estado = _latin1'abierta'", "estado = \\'abierta",'user_id = 1 /* comment */',"cash_refund_version = 1 'and' estado = 'abierta'",'cash_refund_version = 1 `AND` estado = \'abierta\'','estado IS `NULL`']as$bad)$reject(fn()=>W14R1Expression::tree($bad),'malformed_or_unknown_expression');
        $assert(W14R1Expression::tree('(a = 1 OR b = 2) AND c = 3')!==W14R1Expression::tree('a = 1 OR (b = 2 AND c = 3)'),'precedence_not_discarded');
        $m=self::build();$assert(count($m['remaining'])===27&&count($m['satisfied'])===3,'three_satisfied_twenty_seven_remaining');
        foreach($m['satisfied']as$s)$assert($s['execute']===false,'no_satisfied_replay');
        $parent=W14Contract::build();$parentTests=W14Contract::selftest($parent);
        foreach($m['remaining']as$i=>$s){$assert($s['execute']===true&&$s['position']===$i+1&&$s['original_position']===$i+4&&$s['requires_original_prefix']===$i+3,'remaining_order');$assert(W14Contract::recognize($s['sql'],$s['original_position'],$parent)['sql_sha256']===$s['sql_sha256'],'remaining_exact_closed_SQL');}
        return ['passed'=>true,'assertions_passed'=>$count,'assertions_failed'=>0,'original_DDL_selftest'=>$parentTests,'fixtures'=>$f,'generated_expression_ast'=>$canonical,'SQL_executed'=>0];
    }
}
