<?php
declare(strict_types=1);
require_once __DIR__.'/W14Support.php';require_once __DIR__.'/W14R1Contract.php';

final class W14R1
{
    public static function manifest():array
    {
        $path=__DIR__.'/w14-r1-remaining-ddl.json';$m=json_decode(file_get_contents($path),true,512,JSON_THROW_ON_ERROR);
        W14::check($m===W14R1Contract::build()&&$m['manifest_sha256']===W14Contract::digest($m),'R1_recovery_manifest_exact_and_sealed');return$m;
    }
    public static function hashes():array
    {
        $root=dirname(__DIR__,2);$r=W14::hashes();
        foreach(array_keys($r)as$p)if(str_starts_with($p,$root.'/docs/lab-w14-r1/')||$p===$root.'/docs/LAB_W14_R1_RECUPERACION_ESQUEMA.md')unset($r[$p]);
        $paths=array_merge(glob($root.'/docs/lab-w14/*.json'),[$root.'/docs/LAB_W14_REEMBOLSO_F1C_SQL.md'],glob(LabIdentity::ROOT.'/evidence/w14-*.json'),glob(__DIR__.'/W14*.php'),glob(__DIR__.'/w14*.php'),glob(__DIR__.'/*w14*.ps1'),glob(__DIR__.'/w14*ddl*.json'));
        foreach($paths as$p){if(str_starts_with($p,LabIdentity::ROOT.'/evidence/w14-r1-'))continue;$r[$p]=hash_file('sha256',$p);}ksort($r);return$r;
    }
    public static function load(string $phase):array
    {
        if(!in_array($phase,['ready','install','verify'],true))throw new RuntimeException('R1 phase filename');return json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w14-r1-'.$phase.'.json'),true,512,JSON_THROW_ON_ERROR);
    }
    public static function original():array{return json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w14/preflight.json'),true,512,JSON_THROW_ON_ERROR);}
    public static function preserveOriginalArtifacts():void
    {
        foreach(self::original()['artifact_hashes']as$p=>$h)W14::check(hash_file('sha256',$p)===$h,'original_W01_W14_artifact_'.basename($p));
    }
    public static function generatedExpressions(PDO $db):array
    {
        $q=$db->query("SELECT GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='salon_lab_core' AND TABLE_NAME='cash_sessions' AND COLUMN_NAME='f1c_open_owner'");$info=$q->fetchColumn();
        $show=$db->query('SHOW CREATE TABLE cash_sessions')->fetch(PDO::FETCH_NUM)[1];
        if(!is_string($info)||!preg_match('/^\s*`f1c_open_owner` bigint unsigned GENERATED ALWAYS AS \((.*)\) STORED,?$/m',$show,$m))throw new RuntimeException('Effective generated definition not found');
        $source=W14R1Contract::fixtures()['migration'];$ast=W14R1Expression::tree($source);
        W14::check(W14R1Expression::tree($info,'information_schema')===$ast,'effective_INFORMATION_SCHEMA_expression_matches_source');
        W14::check(W14R1Expression::tree($m[1])===$ast,'effective_SHOW_CREATE_expression_matches_source');
        return ['source'=>$source,'information_schema'=>$info,'show_create_expression'=>$m[1],'ast'=>$ast,'equivalent'=>true];
    }
    public static function initial(PDO $db,array $parent):array
    {
        $inspection=json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w14/inspection.json'),true,512,JSON_THROW_ON_ERROR);
        W14::check(LabW13::metadata($db)===$inspection['metadata'],'current_metadata_exactly_matches_W14_partial');
        W14::check(W13R1::show($db)===$inspection['show_create'],'current_SHOW_CREATE_exactly_matches_W14_partial');
        $base=self::original()['metadata'];W14::state($db,$parent,3,$base);self::generatedExpressions($db);
        W14::check((int)$db->query('SELECT COUNT(*) FROM cash_sessions WHERE cash_refund_version IS NOT NULL OR fund_evidence IS NOT NULL OR f1c_open_owner IS NOT NULL')->fetchColumn()===0,'previous_sessions_new_values_all_NULL');return$base;
    }
    public static function noBackfill(PDO $db):void
    {
        foreach(['cash_sessions'=>'cash_refund_version IS NOT NULL OR fund_evidence IS NOT NULL OR f1c_open_owner IS NOT NULL','sales'=>'cash_refund_version IS NOT NULL OR refund_cash_session_id IS NOT NULL','pagos'=>'cash_session_id IS NOT NULL']as$t=>$where)W14::check((int)$db->query("SELECT COUNT(*) FROM `$t` WHERE $where")->fetchColumn()===0,'no_historical_attribution_'.$t);
    }
    public static function counts(PDO $db,array $m):array
    {
        $meta=LabW13::metadata($db);$counts=[];
        foreach(['foreign'=>'FOREIGN KEY','check'=>'CHECK','unique'=>'UNIQUE']as$kind=>$type){
            $steps=array_values(array_filter($m['statements'],fn($s)=>$s['operation']===$kind));$actual=[];$expectedColumns=0;
            foreach($steps as$s){$spec=W14::spec($s,$m);$found=array_values(array_filter($meta['constraints'],fn($r)=>$r['TABLE_NAME']===$s['table']&&$r['CONSTRAINT_NAME']===$s['object']&&$r['CONSTRAINT_TYPE']===$type&&$r['ENFORCED']==='YES'));W14::check(count($found)===1,'full_effective_constraint_'.$s['object']);$actual[]=$found[0];if($kind==='foreign')$expectedColumns+=count($spec['columns']);}
            $counts[$kind]=count($actual);$counts['expected_'.$kind]=count($steps);
            if($kind==='foreign'){$keys=array_filter($meta['keys'],fn($r)=>count(array_filter($actual,fn($c)=>$c['TABLE_NAME']===$r['TABLE_NAME']&&$c['CONSTRAINT_NAME']===$r['CONSTRAINT_NAME']))===1);$counts['referencing_columns']=count($keys);W14::check(count($keys)===$expectedColumns,'foreign_column_count_derived_from_contract');}
        }
        $counts['new_primary_keys']=count(array_filter($meta['constraints'],fn($r)=>in_array($r['TABLE_NAME'],['cash_refunds','cash_refund_payments'],true)&&$r['CONSTRAINT_TYPE']==='PRIMARY KEY'));
        W14::check($counts['new_primary_keys']===2,'both_new_primary_keys_present');return$counts;
    }
    public static function saveProgress(array $value):void
    {
        file_put_contents(LabIdentity::ROOT.'/evidence/w14-r1-progress.json',json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX);
    }
}
