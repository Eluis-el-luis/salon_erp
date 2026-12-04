<?php
declare(strict_types=1);
require dirname(__DIR__,2).'/vendor/autoload.php';
require __DIR__.'/W14R1BContract.php';
$p=__DIR__.'/w14-r1b-remaining-ddl.json';
if(file_exists($p))throw new RuntimeException('R1B manifest already exists; do not overwrite');
$m=W14R1BContract::build();
file_put_contents($p,json_encode($m,JSON_PRETTY_PRINT|JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
echo json_encode(['manifest_sha256'=>$m['manifest_sha256'],'satisfied'=>count($m['satisfied']),'remaining'=>count($m['remaining'])]);
