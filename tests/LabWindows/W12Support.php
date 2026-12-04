<?php
declare(strict_types=1);
require_once __DIR__.'/W11Support.php';

final class LabW12
{
    public const RUN = 'LAB-W12-0001';
    public const W11_HASH = '371FCD4134B853F86DC0F13FE6E05E7D1A01FB87A8FBFD5266A8D8A885948057';
    public const F1A_HASH = 'BAA615BABD97F5B6122624B2FE3755143F74F9359113EDB44A9F0771832D9A66';

    public static function baseline(): array
    {
        LabW11::evidence();
        $local = dirname(__DIR__, 2).'/docs/lab-w11/result.json';
        foreach ([$local, LabIdentity::ROOT.'/evidence/LAB-W11-0001.json'] as $path) {
            if (strtoupper(hash_file('sha256', $path)) !== self::W11_HASH) throw new RuntimeException('W11 evidence hash rejected');
        }
        return json_decode(file_get_contents($local), true, 512, JSON_THROW_ON_ERROR)['final_snapshot'];
    }

    public static function hashes(): array
    {
        $root = dirname(__DIR__, 2);
        $paths = [];
        foreach (glob($root.'/docs/lab-w*', GLOB_ONLYDIR) as $directory) {
            if (preg_match('/lab-w(\d+)$/D', $directory, $m) && (int) $m[1] <= 11) $paths = array_merge($paths, glob($directory.'/*.json'));
        }
        foreach (glob($root.'/docs/LAB_W*.md') as $path) {
            if (preg_match('/LAB_W(\d+)_/', basename($path), $m) && (int) $m[1] <= 11) $paths[] = $path;
        }
        foreach (['docs/H04_F1A_CONTENCION_IMPLEMENTADA.md', 'docs/H04_R_DISENO_CORRECCION_VALORACION.md',
            'docs/DECISIONES_PROVISIONALES_PROTOTIPO.md', 'docs/MATRIZ_DECISIONES_IMPLEMENTACION.md',
            'app/Services/InventarioService.php', 'app/Http/Controllers/VentaController.php', 'app/Services/ContabilidadService.php',
            'app/Services/CapturaConsumoService.php', 'app/Services/InventarioFraccionableService.php', 'app/Services/PrestacionCompartidaService.php'] as $path) $paths[] = $root.'/'.$path;
        $result = [];
        foreach ($paths as $path) $result[substr($path, strlen($root) + 1)] = hash_file('sha256', $path);
        ksort($result);
        if (strtoupper($result['app/Services/InventarioService.php']) !== self::F1A_HASH) throw new RuntimeException('F1a source hash rejected');
        return $result;
    }

    public static function historical(PDO $db): bool
    {
        LabW11::historical($db);
        foreach (self::baseline() as $table => $rows) {
            if (! $rows) continue;
            $columns = implode(',', array_map(static fn ($c) => "`$c`", array_keys($rows[0])));
            $ids = array_column($rows, 'id');
            $where = 'id IN ('.implode(',', array_fill(0, count($ids), '?')).')';
            $q = $db->prepare("SELECT $columns FROM `$table` WHERE $where ORDER BY id");
            $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC) !== $rows) throw new RuntimeException('W01-W11 original rows changed');
        }
        return true;
    }

    public static function save(string $name, array $value): void
    {
        if (! preg_match('/^w12-[a-z-]+\.json$/D', $name)) throw new RuntimeException('Evidence filename rejected');
        $path = LabIdentity::ROOT.'/evidence/'.$name;
        $handle = fopen($path, 'x');
        if (! $handle) throw new RuntimeException('Evidence already exists');
        try { fwrite($handle, json_encode($value, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)); } finally { fclose($handle); }
    }

    public static function load(string $name): array
    {
        if (! preg_match('/^w12-[a-z-]+\.json$/D', $name)) throw new RuntimeException('Evidence filename rejected');
        return json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/'.$name), true, 512, JSON_THROW_ON_ERROR);
    }
}
