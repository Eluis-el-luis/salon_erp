<?php
declare(strict_types=1);
if(php_ini_loaded_file()!==false||PDO::getAvailableDrivers()!==[])throw new RuntimeException('Offline builder requires PHP -n without PDO drivers');
require dirname(__DIR__,2).'/vendor/autoload.php';require __DIR__.'/W14R1Contract.php';
$tests=W14R1Contract::selftest();$manifest=W14R1Contract::build();$path=__DIR__.'/w14-r1-remaining-ddl.json';if(file_exists($path))throw new RuntimeException('Recovery manifest exists; no overwrite');file_put_contents($path,json_encode($manifest,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",LOCK_EX);echo json_encode(['status'=>'passed','manifest_sha256'=>$manifest['manifest_sha256'],'assertions_passed'=>$tests['assertions_passed'],'original_DDL_assertions'=>$tests['original_DDL_selftest']['assertions_passed'],'SQL_executed'=>0]);
