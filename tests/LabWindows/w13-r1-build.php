<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W13R1Contract.php';
$m=W13R1Contract::build();
$p=__DIR__.'/w13-r1-remaining-ddl.json';
if(file_exists($p))throw new RuntimeException('Manifest overwrite rejected');
file_put_contents($p,json_encode($m,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR)."\n",LOCK_EX);
echo json_encode(['remaining'=>count($m['remaining']),'manifest_sha256'=>$m['manifest_sha256']]);
