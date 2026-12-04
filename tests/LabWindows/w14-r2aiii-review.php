<?php
declare(strict_types=1);
// Offline design review. Never loads LabIdentity, credentials or a PDO driver.
if(PHP_SAPI!=='cli'||php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new RuntimeException('PHP -n without PDO drivers required');
$root=str_replace('\\','/',dirname(__DIR__,2));$dir=$root.'/docs/lab-w14-r2a-iii';
if(!is_dir($dir))mkdir($dir);
$read=static fn(string$p):array=>json_decode(file_get_contents($p),true,512,JSON_THROW_ON_ERROR);
$save=static function(string$name,array$data)use($dir):void{$path=$dir.'/'.$name.'.json';if(file_exists($path))throw new RuntimeException('No evidence overwrite');file_put_contents($path,json_encode($data,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));};
$hashes=static function()use($root):array{
    $out=[];
    foreach(['app','config','routes','database/migrations','docs','tests']as$part){
        foreach(new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$part,FilesystemIterator::SKIP_DOTS))as$f){
            if(!$f->isFile())continue;$path=str_replace('\\','/',$f->getPathname());$relative=substr($path,strlen($root)+1);
            if(str_starts_with($relative,'docs/lab-w14-r2a-iii/')||$relative==='docs/LAB_W14_R2A_III_VIABILIDAD_PERIMETRO.md'
                ||str_starts_with($relative,'tests/Isolated/H04CashDemoIII/')||in_array($relative,['tests/Support/CashDemoDurableDesign.php','tests/LabWindows/w14-r2aiii-review.php'],true))continue;
            $out[$path]=hash_file('sha256',$path);
        }
    }
    foreach(['AGENTS.md','composer.json','composer.lock']as$p)$out[$root.'/'.$p]=hash_file('sha256',$root.'/'.$p);
    ksort($out);return$out;
};
$mode=$argv[1]??'';
if($mode==='baseline'){$save('baseline',['SQL'=>false,'hashes'=>$hashes()]);echo "baseline saved\n";exit;}
if($mode!=='verify')throw new RuntimeException('Explicit mode required');
$checks=[];$check=static function(bool$ok,string$label)use(&$checks):void{if(!$ok)throw new RuntimeException($label);$checks[]=$label;};
$baseline=$read($dir.'/baseline.json');$check($baseline['hashes']===$hashes(),'all_prior_repository_files_unchanged');
$previous=$read($root.'/docs/lab-w14-r2a-ii/review-final.json');$previousFinal=$read($root.'/docs/lab-w14-r2a-ii/final.json');
foreach($previous['new_source_and_report_hashes']as$p=>$h)$check(hash_file('sha256',$root.'/'.$p)===$h,'previous_R2AII_own_'.$p);
foreach($previousFinal['artifact_hashes']as$p=>$h)$check(hash_file('sha256',$p)===$h,'previous_seal_'.basename($p));
$meta=$previousFinal['preservation']['metadata'];$tables=array_column($meta['tables'],'TABLE_NAME');
// Minimum table-level SQL privileges for the restricted scenario with existing
// FOR UPDATE sources. U_LOCK is NOT authorization to edit historical sources.
$matrix=[
    'cash_sessions'=>['SELECT','INSERT','UPDATE'], 'sales'=>['SELECT','INSERT','UPDATE'],
    'sale_details'=>['SELECT','INSERT'], 'pagos'=>['SELECT','INSERT','UPDATE'],
    'items'=>['SELECT','UPDATE'], 'lotes'=>['SELECT','UPDATE'],
    'stock_ledger_entries'=>['SELECT','INSERT','UPDATE'], 'stock_unit_movements'=>['SELECT','INSERT','UPDATE'],
    'stock_unit_lot_allocations'=>['SELECT','INSERT','UPDATE'], 'asientos_contables'=>['SELECT','INSERT','UPDATE'],
    'detalle_asientos'=>['SELECT','INSERT','UPDATE'], 'comisiones_generadas'=>['SELECT','UPDATE'],
    'cash_refunds'=>['SELECT','INSERT','UPDATE'], 'cash_refund_payments'=>['SELECT','INSERT'],
    'users'=>['SELECT','UPDATE'], 'cuentas_contables'=>['SELECT'],'monedas'=>['SELECT'], 'periodos_contables'=>['SELECT','INSERT'],
    'cash_demo_runs'=>['SELECT','INSERT','UPDATE'], 'cash_demo_operations'=>['SELECT','INSERT','UPDATE'],
];
$lockOnly=['pagos','stock_ledger_entries','stock_unit_movements','stock_unit_lot_allocations','asientos_contables','detalle_asientos','users'];
$check(count($matrix)===20,'exact_20_table_proposed_matrix');
foreach($matrix as$t=>$priv){
    $check(count(array_diff($priv,['SELECT','INSERT','UPDATE']))===0,'no_DDL_DELETE_or_global_'.$t);
    if(!str_starts_with($t,'cash_demo_'))$check(in_array($t,$tables,true),'existing_metadata_table_'.$t);
}
foreach($lockOnly as$t)$check(in_array('SELECT',$matrix[$t],true)&&in_array('UPDATE',$matrix[$t],true),'FOR_UPDATE_additional_privilege_'.$t);
$columns=[];foreach($meta['columns']as$c)$columns[$c['TABLE_NAME']][]=$c['COLUMN_NAME'];
$deltas=['cash_sessions'=>['estado','fecha_cierre','monto_teorico','monto_fisico','diferencia','fund_evidence','updated_at'],
    'sales'=>['unit_inventory_version','cash_refund_version','refund_cash_session_id','status','unit_return_evidence','anulada_at','anulada_por','motivo_anulacion','payload_aprobacion','updated_at'],
    'items'=>['existencia_actual','costo_promedio','updated_at'],'lotes'=>['cantidad_disponible','updated_at'],
    'comisiones_generadas'=>['estado','updated_at'],'cash_refunds'=>['state','fund_delta','disbursed_at','delivery_evidence','updated_at']];
foreach($deltas as$t=>$list)foreach($list as$c)$check(in_array($c,$columns[$t],true),'proposed_delta_exists_'.$t.'.'.$c);
$check($previousFinal['preservation']['rows']['rows']===742&&count($tables)===44,'last_accredited_metadata_44_and_historical_rows_742_NOT_live');
$check($previousFinal['preservation']['W11']['difference_cents']===3750,'W11_last_accredited_difference_not_reinterpreted');
$check(str_contains(file_get_contents($root.'/config/salon.php'),"'cash_refund' => ['enabled' => false]"),'normal_source_flag_still_false');
$permissionRows=[];foreach($matrix as$t=>$priv)$permissionRows[]=['table'=>$t,'SQL_privileges'=>$priv,'UPDATE_only_for_lock'=>in_array($t,$lockOnly,true),
    'allowed_business_updates'=>$deltas[$t]??[],'status'=>str_starts_with($t,'cash_demo_')?'PROPOSED_NOT_INSTALLED':'METADATA_FROM_R2AII_NOT_LIVE',
    'scope'=>'future isolated target only; no grant issued; exact SQL graph still required'];
$save('permission-matrix',['version'=>1,'applied'=>false,'global_privileges'=>[],'roles'=>[],'rows'=>$permissionRows,
    'observer'=>'SELECT on these same tables only; no DML','all_other_tables'=>'NONE',
    'lock_privilege_warning'=>'Table UPDATE is required for current FOR UPDATE statements; this is not database-enforced append-only. Column privilege optimization is unverified and not relied upon.',
    'metadata_sha256'=>hash_file('sha256',$root.'/docs/lab-w14-r2a-ii/final.json')]);
$own=[];foreach(['tests/Support/CashDemoDurableDesign.php','tests/Isolated/H04CashDemoIII/DurableDesignTest.php','tests/LabWindows/w14-r2aiii-review.php','docs/LAB_W14_R2A_III_VIABILIDAD_PERIMETRO.md']as$p)if(is_file($root.'/'.$p))$own[$p]=hash_file('sha256',$root.'/'.$p);
$save('review',['phase'=>'LAB-W14-R2A-III','status'=>'offline_design_verified','SQL_executed'=>false,'credentials_read'=>false,'coordinator_repeated'=>false,
    'prior_file_count'=>count($baseline['hashes']),'checks_passed'=>count($checks),'checks_failed'=>0,'checks'=>$checks,'own_source_hashes'=>$own,
    'permission_tables'=>count($matrix),'new_control_tables_proposed'=>2,'new_control_tables_installed'=>0,
    'GO'=>'conditional implementation in separately authorized isolated environment','current_operational_GO'=>false]);
echo json_encode(['checks_passed'=>count($checks),'checks_failed'=>0,'preserved_files'=>count($baseline['hashes']),'SQL'=>false,'operational'=>false],JSON_THROW_ON_ERROR);
