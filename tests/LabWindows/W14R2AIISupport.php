<?php
declare(strict_types=1);
require_once __DIR__.'/W14R1BSupport.php';

final class W14R2AII
{
    public const RUN='LAB-W14-R2A-II-0001';
    public static function prior(string $relative):array{return json_decode(file_get_contents(dirname(__DIR__,2).'/'.$relative),true,512,JSON_THROW_ON_ERROR);}
    public static function seals():array
    {
        $root=str_replace('\\','/',dirname(__DIR__,2));$result=[];
        foreach(['app','config','routes','database/migrations','docs','tests']as$part){
            $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$part,FilesystemIterator::SKIP_DOTS));
            foreach($iterator as$f){
                if(!$f->isFile())continue;$path=str_replace('\\','/',$f->getPathname());$relative=substr($path,strlen($root)+1);
                if(str_starts_with($relative,'docs/lab-w14-r2a-ii/')||$relative==='docs/LAB_W14_R2A_II_ADAPTADORES_PERIMETRO.md')continue;
                $result[$path]=hash_file('sha256',$path);
            }
        }
        foreach(glob(LabIdentity::ROOT.'/evidence/*.json')as$p)if(!str_contains(basename($p),'w14-r2aii-'))$result[$p]=hash_file('sha256',$p);
        ksort($result);return$result;
    }
    public static function preservePriorSources():void
    {
        $root=dirname(__DIR__,2);$r=self::prior('docs/lab-w14-r2a-i/review-final.json');
        foreach($r['new_and_modified_artifact_hashes']as$p=>$h)W14::check(hash_file('sha256',$root.'/'.$p)===$h,'R2A_I_source_seal_'.$p);
    }
    public static function inspect(PDO $observer):array
    {
        self::preservePriorSources();$parent=W14Contract::build();$base=W14R1::original();
        $metadata=W14::state($observer,$parent,30,$base['metadata']);
        $last=self::prior('docs/lab-w14-r1b/verify.json');
        W14::check($metadata===$last['metadata'],'full_schema_exact_R1B');
        W14R1::noBackfill($observer);
        $rows=W14::history($observer,$base['baseline_snapshot']);
        W14::check(count($metadata['tables'])===44&&$rows['rows']===742,'44_tables_742_previous_rows');
        $counts=W14R1::counts($observer,$parent);$expressions=W14R1::generatedExpressions($observer);
        $ledger=\App\Support\InventoryDecimal::signed($observer->query('SELECT saldo_valor FROM stock_ledger_entries WHERE item_id=20 ORDER BY id DESC LIMIT 1')->fetchColumn());
        $gl=LabW11::inventoryGL($observer,[66,69,67,68,70,71]);W14::check($ledger===38750&&$gl===35000,'W11_history_3750_preserved');
        return['metadata'=>$metadata,'show_create'=>W13R1::show($observer),'constraint_counts'=>$counts,
            'rows'=>$rows,'expressions'=>$expressions,'W11'=>['ledger_cents'=>$ledger,'GL_cents'=>$gl,'difference_cents'=>$ledger-$gl]];
    }
    public static function load(string $phase):array
    {
        if(!in_array($phase,['preflight','coordinator','final'],true))throw new RuntimeException('R2A-II phase');
        return json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/w14-r2aii-'.$phase.'.json'),true,512,JSON_THROW_ON_ERROR);
    }
    public static function save(string $name,array $data):void
    {
        if(!preg_match('/^[a-z-]+$/D',$name))throw new RuntimeException('Evidence name');
        $p=LabIdentity::ROOT.'/evidence/w14-r2aii-'.$name.'.json';if(file_exists($p))throw new RuntimeException('No evidence overwrite');
        file_put_contents($p,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR),LOCK_EX);
    }
    public static function processList(PDO $db):array
    {
        return$db->query("SELECT ID,USER,HOST,DB,COMMAND,TIME,STATE FROM information_schema.PROCESSLIST WHERE DB='salon_lab_core' ORDER BY ID")->fetchAll(PDO::FETCH_ASSOC);
    }
    public static function os(array $os):void
    {
        W14::check(($os['uuid']??null)===W13R1Contract::UUID&&($os['bind']??null)==='127.0.0.1'&&($os['port']??null)===3317
            &&strtoupper($os['config_sha256']??'')==='999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E'
            &&strtoupper($os['binary_sha256']??'')==='EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E','effective_OS_identity');
    }
}
