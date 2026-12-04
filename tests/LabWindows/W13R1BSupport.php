<?php
declare(strict_types=1);
require_once __DIR__.'/W13R1Support.php';
require_once __DIR__.'/W13R1BContract.php';

final class W13R1B
{
    public static function manifest():array{
        $p=__DIR__.'/w13-r1b-remaining-ddl.json';$m=json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
        W13R1::assert($m===W13R1BContract::build()&&$m['manifest_sha256']===W13R1Contract::digest($m),'R1B_manifest_seal_and_original_migration');return $m;
    }
    public static function hashes():array{
        $root=dirname(__DIR__,2);$r=W13R1::hashes();
        // The older helper enumerates w13-*; new R1B progress must not enter its own seal.
        foreach(array_keys($r)as$p)if(str_starts_with($p,LabIdentity::ROOT.'/evidence/w13-r1b-'))unset($r[$p]);
        $paths=array_merge(glob($root.'/docs/lab-w13-r1/*.json'),[$root.'/docs/LAB_W13_R1_RECUPERACION_ESQUEMA.md'],glob(LabIdentity::ROOT.'/evidence/w13-r1-*.json'),glob(__DIR__.'/*R1*.php'),glob(__DIR__.'/w13-r1*.php'),glob(__DIR__.'/run-w13-r1*.ps1'),glob(__DIR__.'/w13-r1*-remaining-ddl.json'));
        foreach(['common.ps1','Identity.php','W13Support.php','W11Support.php']as$p)$paths[]=__DIR__.'/'.$p;
        foreach($paths as$p)$r[$p]=hash_file('sha256',$p);ksort($r);return $r;
    }
    public static function initial(PDO $db,array $m):array{
        $prior=json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w13-r1/inspect.json'),true,512,JSON_THROW_ON_ERROR);
        W13R1::assert(LabW13::metadata($db)===$prior['metadata'],'exact_all_metadata_matches_R1_final_inspection');
        W13R1::assert(W13R1::show($db)===$prior['show_create'],'exact_SHOW_CREATE_matches_R1_all_41_tables');
        $r1=W13R1Contract::build();$initial=json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w13/inspection.json'),true,512,JSON_THROW_ON_ERROR)['metadata'];
        W13R1::state($db,$r1,2,$initial);
        W13R1::assert(count($m['already_satisfied'])===7&&count($m['remaining'])===18,'seven_satisfied_eighteen_absent');return $initial;
    }
    public static function bound(PDO $db,array $initial,int $id):array{
        $r=$db->query('SELECT VERSION() version,@@port port,@@datadir datadir,@@server_uuid uuid,DATABASE() db,CURRENT_USER() account,@@default_storage_engine engine,@@sql_mode sql_mode,CURRENT_ROLE() active_role,@@bind_address bind_address,CONNECTION_ID() connection_id')->fetch(PDO::FETCH_ASSOC);
        foreach($r as$k=>$v)if($k!=='connection_id')W13R1::assert($v===$initial[$k],'bound_provision_identity_'.$k);
        W13R1::assert((int)$r['connection_id']===$id&&!$db->inTransaction(),'same_provision_PDO_no_transaction');return $r;
    }
    public static function save(string $name,array $data,bool $progress=false):void{
        if(!preg_match('/^w13-r1b-[a-z-]+\.json$/D',$name))throw new RuntimeException('R1B artifact path rejected');
        $p=LabIdentity::ROOT.'/evidence/'.$name;if(file_exists($p)&&!$progress)throw new RuntimeException('R1B evidence overwrite forbidden');
        file_put_contents($p,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX);
    }
    public static function showTable(PDO $db,string $t):string{
        if(!in_array($t,['stock_unit_movements','stock_unit_lot_allocations'],true))throw new RuntimeException('F1b table target only');
        return $db->query("SHOW CREATE TABLE `$t`")->fetch(PDO::FETCH_NUM)[1];
    }
}
