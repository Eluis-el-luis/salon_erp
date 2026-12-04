<?php
declare(strict_types=1);
if(php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new RuntimeException('Offline compiler requires PHP -n without PDO drivers');
require dirname(__DIR__,2).'/vendor/autoload.php';require __DIR__.'/W13R1BContract.php';require __DIR__.'/W14Contract.php';
$m=W14Contract::build();$test=W14Contract::selftest($m);$p=__DIR__.'/w14-ddl-manifest.json';if(file_exists($p))throw new RuntimeException('No manifest overwrite');file_put_contents($p,json_encode($m,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n");echo json_encode(['manifest_sha256'=>$m['manifest_sha256'],'selftest'=>$test]);
