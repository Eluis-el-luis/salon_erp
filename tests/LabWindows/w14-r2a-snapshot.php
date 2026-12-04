<?php
declare(strict_types=1);
// Files only. No autoload, dotenv, PDO connection, LabIdentity or laboratory paths.
if(PHP_SAPI!=='cli'||php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new LogicException('Use PHP -n without drivers');
$phase=$argv[1]??'';
if(!in_array($phase,['before','after','final'],true))throw new LogicException('Snapshot phase');
$root=str_replace('\\','/',dirname(__DIR__,2));$dir=$root.'/docs/lab-w14-r2a';
if(!is_dir($dir))mkdir($dir);
$hashes=[];
foreach(['app','config','routes','database/migrations','docs','tests']as$part){
    $it=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$part,FilesystemIterator::SKIP_DOTS));
    foreach($it as$f){
        if(!$f->isFile())continue;
        $p=str_replace('\\','/',$f->getPathname());$relative=substr($p,strlen($root)+1);
        if(str_starts_with($relative,'docs/lab-w14-r2a/')||$relative==='docs/LAB_W14_R2A_FRONTERA_FONDOS.md'
            ||str_starts_with($relative,'tests/Isolated/H04FundBoundaryR2A/')||preg_match('~^tests/LabWindows/(?:w14-r2a[^/]*|W14R2A[^/]*)$~D',$relative))continue;
        $hashes[$relative]=hash_file('sha256',$p);
    }
}
foreach(['AGENTS.md','composer.json','composer.lock']as$p)$hashes[$p]=hash_file('sha256',$root.'/'.$p);
ksort($hashes);$result=['phase'=>$phase,'SQL_executed'=>false,'external_lab_access'=>false,'hashes'=>$hashes];
if(in_array($phase,['after','final'],true)){
    $before=json_decode(file_get_contents($dir.'/preservation-before.json'),true,512,JSON_THROW_ON_ERROR);
    if($before['hashes']!==$hashes)throw new RuntimeException('Protected local files changed');
    $result['preserved']=true;
}
$file=$dir.'/preservation-'.$phase.'.json';
if(file_exists($file))throw new LogicException('Do not overwrite evidence');
file_put_contents($file,json_encode($result,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(['phase'=>$phase,'protected_files'=>count($hashes),'preserved'=>$result['preserved']??null,'SQL_executed'=>false]);
