<?php
declare(strict_types=1);
require_once __DIR__.'/W14R1BContract.php';

final class W14R1B
{
    public static function load(string $phase): array
    {
        if(!in_array($phase,['preflight','grants','validation','install','verify'],true))throw new RuntimeException('R1B phase');
        return W14R1BContract::read(LabIdentity::ROOT.'/evidence/w14-r1b-'.$phase.'.json');
    }
    public static function hashes(): array
    {
        $root=dirname(__DIR__,2);$r=W14::hashes();
        foreach(array_keys($r)as$p)if(str_contains(str_replace('\\','/',$p),'/docs/lab-w14-r1b/')||str_ends_with($p,'/LAB_W14_R1B_FINALIZACION_ESQUEMA.md'))unset($r[$p]);
        foreach(array_merge(glob($root.'/docs/lab-w14/*.json'),glob($root.'/docs/lab-w14-r1/*.json'),
            glob(LabIdentity::ROOT.'/evidence/w14-*.json'),glob(__DIR__.'/W14*.php'),glob(__DIR__.'/w14*.php'),
            glob(__DIR__.'/*w14*.ps1'),glob(__DIR__.'/w14*ddl*.json'),
            [$root.'/docs/LAB_W14_REEMBOLSO_F1C_SQL.md',$root.'/docs/LAB_W14_R1_RECUPERACION_ESQUEMA.md',__DIR__.'/common.ps1',__DIR__.'/Identity.php'])as$p){
            if(str_contains($p,'/evidence/w14-r1b-'))continue;
            $r[$p]=hash_file('sha256',$p);
        }
        // Seal all functional sources, migrations and existing gate implementations, read-only.
        foreach(['app','database/migrations','config']as$d){
            $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$d,FilesystemIterator::SKIP_DOTS));
            foreach($it as$f)if($f->isFile())$r[str_replace('\\','/',$f->getPathname())]=hash_file('sha256',$f->getPathname());
        }
        ksort($r);return$r;
    }
    public static function initial(PDO $db,array $parent): void
    {
        $old=W14R1BContract::read(dirname(__DIR__,2).'/docs/lab-w14-r1/inspection.json');
        W14::check(LabW13::metadata($db)===$old['metadata'],'R1B_initial_metadata_exact_R1_inspection');
        W14::check(W13R1::show($db)===$old['show_create'],'R1B_initial_SHOW_CREATE_exact_R1');
        W14::state($db,$parent,11,W14R1::original()['metadata']);
        W14R1::generatedExpressions($db);W14R1::noBackfill($db);
    }
    public static function bound(PDO $db,int $cid,array $original,array $temporary): array
    {
        $r=$db->query('SELECT VERSION() version,@@server_uuid uuid,@@datadir datadir,@@port port,DATABASE() db,CURRENT_USER() account,CURRENT_ROLE() role,CONNECTION_ID() cid,@@sql_mode mode,@@default_storage_engine engine')->fetch(PDO::FETCH_ASSOC);
        W14::check($r['version']==='8.4.3'&&$r['uuid']===W13R1Contract::UUID&&str_replace('\\','/',$r['datadir'])==='E:/salon-lab-w01/data/'
            &&(int)$r['port']===3317&&$r['db']==='salon_lab_core'&&$r['account']===W14R1BContract::ACCOUNT&&$r['role']==='NONE'
            &&(int)$r['cid']===$cid&&$r['mode']===$original['sql_mode']&&$r['engine']==='InnoDB'&&!$db->inTransaction(),'R1B_bound_provision_identity');
        $expected=$original['grants'];
        foreach($temporary as$t=>$priv)if($priv)$expected[]='GRANT '.implode(', ',$priv).' ON `salon_lab_core`.`'.$t.'` TO `lab_w01_provision`@`127.0.0.1`';
        $compare=W13R1BContract::compare($db->query('SHOW GRANTS FOR CURRENT_USER()')->fetchAll(PDO::FETCH_COLUMN),$expected);
        W14::check($compare['equal'],'R1B_no_missing_excess_roles_or_global_privileges');return['identity'=>$r,'grants'=>$compare];
    }
    public static function requirePrivileges(array $step,array $tuples): void
    {
        foreach($step['classification']['requirements']as$r)W14::check(W14R1BContract::covered($tuples,$r['table'],$r['privilege']),
            'R1B_required_'.$r['privilege'].'_on_'.$r['table'].'_pos_'.$step['original_position']);
    }
    public static function existingTable(PDO $observer,string $table): void
    {
        if(!in_array($table,['asientos_contables','cash_sessions','sales','cash_refunds','cash_refund_payments'],true))throw new RuntimeException('R1B grant table outside contract');
        $q=$observer->prepare("SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_lab_core' AND TABLE_NAME=?");$q->execute([$table]);
        W14::check($q->fetchColumn()==='InnoDB','R1B_grant_only_existing_InnoDB_'.$table);
    }
    public static function matrix(array $manifest,array $actualGrants): array
    {
        $actual=W13R1BContract::grants($actualGrants);$matrix=[];
        foreach($manifest['remaining']as$s){
            $row=$s;$existing=[];$missing=[];
            foreach($s['classification']['requirements']as$r){
                if(W14R1BContract::covered($actual,$r['table'],$r['privilege']))$existing[]=$r;else$missing[]=$r;
            }
            W14::check($existing===$s['existing_privileges']&&$missing===$s['temporary_required'],'R1B_live_privilege_plan_pos_'.$s['original_position']);
            $row['actual_grants_original']=$actualGrants;$row['actual_grants_normalized']=$actual;
            $row['live_validation']='original exact grants verified; only table ALTER/INDEX require temporary grants';$matrix[]=$row;
        }
        W14::check(count($matrix)===19,'R1B_complete_privilege_matrix');return$matrix;
    }
    public static function progress(array $value): void
    {
        file_put_contents(LabIdentity::ROOT.'/evidence/w14-r1b-progress.json',json_encode($value,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX);
    }
    public static function preserved(PDO $observer): array
    {
        W14R1::preserveOriginalArtifacts();
        $r=W14::history($observer,W14R1::original()['baseline_snapshot']);
        W14::check($r['rows']===742&&$r['tables']===42,'R1B_742_historical_rows');
        W14R1::noBackfill($observer);
        $ledger=\App\Support\InventoryDecimal::signed($observer->query('SELECT saldo_valor FROM stock_ledger_entries WHERE item_id=20 ORDER BY id DESC LIMIT 1')->fetchColumn());
        $gl=LabW11::inventoryGL($observer,[66,69,67,68,70,71]);
        W14::check($ledger===38750&&$gl===35000,'R1B_W11_3750_difference_unchanged');
        return$r+['W11'=>['ledger_cents'=>$ledger,'GL_cents'=>$gl,'difference_cents'=>$ledger-$gl]];
    }
}
