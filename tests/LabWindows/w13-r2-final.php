<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';require __DIR__.'/W13R2Support.php';
try{
    $in=json_decode(stream_get_contents(STDIN),true,512,JSON_THROW_ON_ERROR);$runtime=LabIdentity::connect('lab_w01_runtime',$in['runtime']);$observer=LabIdentity::connect('lab_w01_observer',$in['observer']);$os=$in['os'];unset($in);
    $pre=W13R2::load('preflight');$phases=[];foreach(['principal','negatives','rollback','concurrency']as$p){$phases[$p]=W13R2::load($p);W13R2::check($phases[$p]['status']==='passed','stage_passed_'.$p);}
    W13R2::check(W13R2::snapshot($observer)===$phases['concurrency']['final_snapshot'],'final_matches_last_commit_snapshot');
    foreach(['preflight'=>'baseline_snapshot','principal'=>'final_snapshot','negatives'=>'final_snapshot','rollback'=>'final_snapshot']as$p=>$field){$saved=$p==='preflight'?$pre:$phases[$p];W13R2::history($observer,$saved[$field]);}
    W13R2::check(LabW13::metadata($observer)===$pre['metadata'],'schema_unchanged_no_DDL');W13R2::check(W13R2::hashes()===$pre['artifact_hashes'],'all_protected_evidence_and_functional_hashes_unchanged');
    W13R2::check(LabIdentity::verify($runtime,'lab_w01_runtime')===$pre['identities']['runtime']&&LabIdentity::verify($observer,'lab_w01_observer')===$pre['identities']['observer'],'exact_grants_roles_identity_preserved');
    W13R2::check((int)$observer->query('SELECT COUNT(*) FROM users WHERE pin_seguridad IS NOT NULL')->fetchColumn()===0,'no_ephemeral_PIN_remaining');
    $snapshot=W13R2::snapshot($observer);$journals=[];
    foreach($snapshot['sales']as$sale){if((int)($sale['unit_inventory_version']??0)!==1||$sale['status']!=='anulada')continue;$receipt=json_decode($sale['unit_return_evidence'],true,512,JSON_THROW_ON_ERROR);W13R2::check($receipt['refund_disbursed']===false,'no_effective_refund_declared_'.$sale['id']);
        $sources=[];$mirrors=[];foreach($snapshot['asientos_contables']as$h){if(in_array($h['id'],$receipt['original_journal_ids'],true))$sources[]=$h;if(in_array($h['id'],$receipt['inverse_journal_ids'],true))$mirrors[]=$h;}
        W13R2::check(count($sources)===2&&count($mirrors)===2,'two_originals_and_two_reversals_'.$sale['id']);
        foreach($sources as$h){$rev=array_values(array_filter($mirrors,fn($r)=>$r['numero_asiento']==='REV-'.$h['numero_asiento']));W13R2::check(count($rev)===1,'unique_mirror_'.$h['id']);$lines=array_values(array_filter($snapshot['detalle_asientos'],fn($r)=>$r['asiento_id']===$h['id']));$reverseLines=array_values(array_filter($snapshot['detalle_asientos'],fn($r)=>$r['asiento_id']===$rev[0]['id']));
            $vector=static function(array$rows,bool$flip=false):array{$v=[];foreach($rows as$r)$v[]=[(int)$r['cuenta_id'],(int)$r['moneda_id'],$flip?$r['haber']:$r['debe'],$flip?$r['debe']:$r['haber']];sort($v);return $v;};
            W13R2::check($vector($lines,true)===$vector($reverseLines),'exact_account_currency_amount_mirror_'.$h['id']);
            foreach([$lines,$reverseLines]as$rows){$d=0;$c=0;foreach($rows as$r){$d+=\App\Support\InventoryDecimal::signed($r['debe']);$c+=\App\Support\InventoryDecimal::signed($r['haber']);}W13R2::check($d===$c,'exact_balance_'.$h['id']);}
            $journals[]=['sale'=>$sale['id'],'original'=>$h,'original_lines'=>$lines,'reverse'=>$rev[0],'reverse_lines'=>$reverseLines];
        }
    }
    $oldLedger=$observer->query('SELECT * FROM stock_ledger_entries WHERE item_id=20 ORDER BY id DESC LIMIT 1')->fetch(PDO::FETCH_ASSOC);$oldGL=LabW11::inventoryGL($observer,[66,69,67,68,70,71]);$oldValue=\App\Support\InventoryDecimal::signed($oldLedger['saldo_valor']);W13R2::check($oldValue===38750&&$oldGL===35000&&$oldValue-$oldGL===3750,'W11_difference_3750_preserved');
    foreach($phases['concurrency']['owned_process_cleanup']as$p)W13R2::check(!$p['terminated']&&$p['stderr_empty'],'own_worker_exited_cleanly_'.$p['pid']);
    W13R2::check(!$runtime->inTransaction()&&!$observer->inTransaction(),'final_both_PDO_outside_transaction');
    $artifacts=[];foreach(array_merge(glob(dirname(__DIR__,2).'/docs/lab-w13-r2/*.json'),glob(__DIR__.'/*w13-r2*.php'),glob(__DIR__.'/*W13R2*.php'),[__DIR__.'/LabUnitInventoryAuthorization.php'])as$p)$artifacts[$p]=hash_file('sha256',$p);
    $result=['status'=>'passed','phase'=>'final','identities'=>['runtime'=>LabIdentity::verify($runtime,'lab_w01_runtime'),'observer'=>LabIdentity::verify($observer,'lab_w01_observer')],'connections'=>['writer'=>(int)$runtime->query('SELECT CONNECTION_ID()')->fetchColumn(),'observer'=>(int)$observer->query('SELECT CONNECTION_ID()')->fetchColumn()],'os'=>$os,'snapshot'=>$snapshot,'journal_mirrors'=>$journals,'W11'=>['ledger_cents'=>$oldValue,'GL_cents'=>$oldGL,'difference_cents'=>$oldValue-$oldGL],'protected_hashes'=>$pre['artifact_hashes'],'R2_artifact_hashes'=>$artifacts,'historical_unchanged'=>true,'capability_enabled'=>false,'assertions_passed'=>count(W13R2::$checks),'assertions_failed'=>0,'checks'=>W13R2::$checks];
    echo json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR);
}catch(Throwable$e){echo json_encode(['status'=>'stopped','type'=>get_class($e),'reason'=>get_class($e)===RuntimeException::class?$e->getMessage():null,'assertions_passed'=>count(array_filter(W13R2::$checks,fn($r)=>$r['passed'])),'assertions_failed'=>1]);}
