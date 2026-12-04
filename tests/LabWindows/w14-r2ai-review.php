<?php
declare(strict_types=1);
// Offline review only: no LabIdentity, PDO connection, bootstrap, dotenv or migration.
if(PHP_SAPI!=='cli'||php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new LogicException('PHP -n required');
require dirname(__DIR__,2).'/vendor/autoload.php';
$root=str_replace('\\','/',dirname(__DIR__,2));
$allowed=['app/Services/PagoProveedorService.php','app/Http/Controllers/RetiroController.php','app/Http/Controllers/ContabilidadController.php','app/Http/Controllers/CajaChicaController.php','app/Services/CompraService.php','app/Services/AprobacionService.php','app/Services/NominaService.php','app/Http/Controllers/AdelantoController.php','app/Http/Controllers/RrhhController.php','app/Http/Controllers/AsientoManualController.php','app/Http/Controllers/BancoController.php','app/Http/Controllers/MesaCambioController.php','app/Services/DivisaService.php','app/Services/ContabilidadService.php','app/Services/CashRefundService.php','app/Services/CashRefundFunds.php','app/Services/LibroPagosService.php','app/Http/Controllers/VentaController.php','app/Http/Controllers/CajaController.php','app/Providers/AppServiceProvider.php','app/Services/CashRefundGate.php','app/Models/SesionCaja.php'];
$baseline=json_decode(file_get_contents($root.'/docs/lab-w14-r2a/preservation-final.json'),true,512,JSON_THROW_ON_ERROR);
$changed=[];$preserved=0;
foreach($baseline['hashes']as$p=>$before){
    $actual=hash_file('sha256',$root.'/'.$p);
    if($actual===$before){$preserved++;continue;}
    if(!in_array($p,$allowed,true))throw new RuntimeException('Unapproved modification: '.$p);
    $changed[$p]=['before'=>$before,'after'=>$actual];
}
$catalogPath=__DIR__.'/w14-r2a-writers.json';
if(hash_file('sha256',$catalogPath)!=='8d778ed3bb100a937f94ea41d6564837871b0ea5488f0f45c97971a99179c91c')throw new RuntimeException('R2A catalog modified');
$catalog=json_decode(file_get_contents($catalogPath),true,512,JSON_THROW_ON_ERROR);
$matrix=[];
foreach($catalog['writers']as$w){
    if($w['category']!=='C')continue;
    $source=file_get_contents($root.'/'.$w['file']);
    if(!preg_match('/(?:public|protected) function '.preg_quote($w['method'],'/').'\\b[^{}]*\\{(.*)/s',$source,$match))throw new RuntimeException('Method not found');
    if(!preg_match('/CashDemoBoundary::(entry|rejectLegacy)\\([^;]*;/',substr($match[1],0,600),$guard))throw new RuntimeException('Missing early guard '.$w['id']);
    $matrix[]=['id'=>$w['id'],'entry'=>$w['entry'],'service'=>$w['file'].'::'.$w['method'],'entry_guard'=>$guard[0],
        'business_source'=>$w['document'],'write_sink'=>'Eloquent saving/deleting/restoring + Connection.beforeExecuting on managed/attached connections',
        'direct_service_call'=>'same early guard; tested without context and inside Sale context',
        'connection_dependency'=>'captured Connection AND PDO; unknown managed connection drains',
        'expected_during_demo'=>'rejected before queries/mutations','proof'=>'BoundaryTest::test_all_19_inspected_C_entries_reject_before_queries#'.$w['id'],
        'residual'=>'Raw PDO, standalone unattached connections and external processes unproven; no operational authority registered'];
}
if(count($matrix)!==19)throw new RuntimeException('Incomplete C matrix');
$artifacts=[];
foreach(array_merge(array_keys($changed),[
'app/Services/CashDemoBoundary.php','app/Contracts/CashDemoAuthority.php','app/Support/CashDemoContext.php','app/Support/CashDemoScope.php','app/Support/CashDemoOperation.php',
'tests/Support/CashDemoDoubles.php'],array_map(fn($p)=>substr(str_replace('\\','/',$p),strlen($root)+1),glob($root.'/tests/Isolated/H04CashDemoI/*.php')))as$p)$artifacts[$p]=hash_file('sha256',$root.'/'.$p);
$tests=[];$total=0;$assertions=0;
foreach(['boundary-verified','mirror','flow-verified','traditional','f1b','f1a','v2']as$name){
    $xml=simplexml_load_file($root.'/docs/lab-w14-r2a-i/'.$name.'.xml');
    $suite=$xml->testsuite;
    if((int)$suite['errors']||(int)$suite['failures'])throw new RuntimeException('Test evidence failed');
    $tests[$name]=['tests'=>(int)$suite['tests'],'assertions'=>(int)$suite['assertions'],'errors'=>0,'failures'=>0];
    $total+=(int)$suite['tests'];$assertions+=(int)$suite['assertions'];
}
$out=['SQL_executed'=>false,'lab_connected'=>false,'capability_operational'=>false,
'protocol_version'=>1,'protocol_hash'=>\App\Services\CashDemoBoundary::contractHash(),
'preserved_previous_files'=>$preserved,'authorized_modified_files'=>$changed,'new_and_modified_artifact_hashes'=>$artifacts,
'C_matrix'=>$matrix,'tests'=>$tests,'total_tests'=>$total,'total_assertions'=>$assertions,
'blockers'=>['No real identity/external perimeter/named-lock/durable-state/query-source adapter implemented',
'Raw PDO and standalone connections not intercepted by Laravel hooks',
'Real SQL/transaction/concurrency validation pending; CashRefundAuthorization unregistered']];
$file=$root.'/docs/lab-w14-r2a-i/review-final.json';if(file_exists($file))throw new RuntimeException('Do not overwrite evidence');
file_put_contents($file,json_encode($out,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(['preserved'=>$preserved,'modified'=>count($changed),'C_matrix'=>count($matrix),'tests'=>$total,'assertions'=>$assertions,'SQL_executed'=>false,'operative'=>false]);

