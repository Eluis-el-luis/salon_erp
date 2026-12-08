<?php
// Standalone filesystem/autoload verification. No Laravel bootstrap or PDO.
declare(strict_types=1);
$target = 'E:/laragon/www/salon-demo-202612';
$source = dirname(__DIR__, 2);
$checks = [];
$check = static function (string $name, bool $ok) use (&$checks): void {
    $checks[$name] = $ok;
    if (!$ok) { throw new RuntimeException($name); }
};
require $target.'/vendor/autoload.php';
foreach ([App\Http\Controllers\VentaController::class, App\Http\Controllers\InventarioController::class,
    App\Http\Controllers\CajaController::class, App\Http\Controllers\NominaController::class,
    App\Http\Controllers\ContabilidadController::class, App\Http\Controllers\CitaController::class,
    App\Services\InventarioService::class, App\Services\ContabilidadService::class,
    App\Services\LibroPagosService::class, App\Exports\KardexExport::class] as $class) {
    $check('autoload '.$class, class_exists($class));
    $file = str_replace('\\', '/', (new ReflectionClass($class))->getFileName());
    $check('clone source '.$class, str_starts_with(strtolower($file), strtolower($target.'/')));
}
$manifest = json_decode(file_get_contents(__DIR__.'/copy-manifest.json'), true, flags: JSON_THROW_ON_ERROR);
$excluded = array_map(static fn (string $path): string => str_replace('\\', '/', $path), $manifest['excluded']);
foreach (['app/', 'routes/', 'resources/', 'config/', 'bootstrap/', 'database/migrations/', 'database/seeders/'] as $dir) {
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($source.'/'.$dir, FilesystemIterator::SKIP_DOTS)) as $file) {
        if (!$file->isFile()) { continue; }
        $relative = str_replace('\\', '/', substr($file->getPathname(), strlen($source) + 1));
        if (str_starts_with($relative, 'bootstrap/cache/')) { continue; }
        if (in_array($relative, $excluded, true)) { continue; }
        $check('source retained '.$relative, is_file($target.'/'.$relative)
            && hash_file('sha256', $file->getPathname()) === hash_file('sha256', $target.'/'.$relative));
    }
}
$env = file_get_contents($target.'/.env');
foreach (['APP_ENV=demo', 'APP_DEBUG=false', 'DB_PORT=1', 'DB_DATABASE=salon_demo_202612',
    'DB_USERNAME=salon_demo_runtime', 'SESSION_COOKIE=salon_demo_202612_session', 'MAIL_MAILER=array'] as $setting) {
    $check('own setting '.explode('=', $setting)[0], str_contains($env, $setting."\n"));
}
$check('new key format', preg_match('/^APP_KEY=base64:([A-Za-z0-9+\/=]+)$/m', $env, $key) === 1
    && strlen(base64_decode($key[1], true)) === 32);
foreach (['storage/logs', 'storage/framework/sessions', 'storage/framework/views', 'bootstrap/cache'] as $dir) {
    $check('empty private '.$dir, count(array_diff(scandir($target.'/'.$dir), ['.', '..'])) === 0);
}
$check('compiled frontend', is_file($target.'/public/build/manifest.json'));
$check('no copied SQLite', !file_exists($target.'/database/database.sqlite'));
$check('pending SQL marker', json_decode(file_get_contents($target.'/DEMO_PENDING.json'), true)['SQL_resources_created'] === false);
$result = ['passed' => count($checks), 'failed' => 0, 'scope' => 'FILESYSTEM_AND_REAL_COMPOSER_AUTOLOAD_ONLY',
    'SQL_connections' => 0, 'Laravel_booted' => false, 'HTTP_tested' => false,
    'copied_files' => $manifest['copied_files']];
file_put_contents(__DIR__.'/verification.json', json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
echo json_encode($result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES).PHP_EOL;
