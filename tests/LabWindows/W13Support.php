<?php
declare(strict_types=1);
require_once __DIR__.'/W11Support.php';

final class LabW13
{
    public const RUN = 'LAB-W13-0001';
    public const W12_HASH = '60311C3610380A3DF81DA8DB68BB0E59C5F6508066B2E2534B0CBF58C226D1CF';
    public static function baseline(): array
    {
        LabW11::evidence();
        foreach ([dirname(__DIR__,2).'/docs/lab-w12/result.json', LabIdentity::ROOT.'/evidence/w12-result.json'] as $p) {
            if (strtoupper(hash_file('sha256',$p)) !== self::W12_HASH) throw new RuntimeException('W12 evidence rejected');
        }
        return json_decode(file_get_contents(dirname(__DIR__,2).'/docs/lab-w12/result.json'),true,512,JSON_THROW_ON_ERROR)['final_snapshot'];
    }
    public static function tables(): array { $t=array_merge(LabW11::tables(),['stock_unit_movements','stock_unit_lot_allocations']); sort($t); return $t; }
    public static function snapshot(PDO $db): array
    {
        $r=[];
        foreach (self::tables() as $t) $r[$t]=$db->query('SELECT '.($t==='users'?'id,role,is_active':'*')." FROM `$t` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC);
        return $r;
    }
    public static function historical(PDO $db): bool
    {
        foreach (self::baseline() as $t=>$rows) {
            if (!$rows) continue;
            $cols=implode(',',array_map(fn($c)=>"`$c`",array_keys($rows[0]))); $ids=array_column($rows,'id');
            $q=$db->prepare("SELECT $cols FROM `$t` WHERE id IN (".implode(',',array_fill(0,count($ids),'?')).') ORDER BY id'); $q->execute($ids);
            if ($q->fetchAll(PDO::FETCH_ASSOC)!==$rows) throw new RuntimeException('W01-W12 historical rows changed');
        }
        return true;
    }
    public static function hashes(): array
    {
        $root=dirname(__DIR__,2); $paths=[];
        foreach (glob($root.'/docs/lab-w*',GLOB_ONLYDIR) as $dir) if (preg_match('/lab-w(\d+)$/D',$dir,$m)&&(int)$m[1]<=12) $paths=array_merge($paths,glob($dir.'/*.json'));
        foreach (glob($root.'/docs/LAB_W*.md') as $p) if(preg_match('/LAB_W(\d+)_/',basename($p),$m)&&(int)$m[1]<=12)$paths[]=$p;
        foreach (['app/Services/UnitInventoryService.php','app/Services/UnitInventoryGate.php','app/Support/UnitInventoryMath.php','app/Contracts/UnitInventoryAuthorization.php','app/Models/UnitStockMovement.php','app/Models/UnitStockAllocation.php','app/Models/Venta.php','app/Services/InventarioService.php','app/Services/CompraService.php','app/Services/ContabilidadService.php','app/Http/Controllers/VentaController.php','app/Services/CapturaConsumoService.php','app/Services/InventarioFraccionableService.php','app/Services/PrestacionCompartidaService.php','config/salon.php','database/migrations/2026_12_03_000001_create_unit_inventory_trace.php','docs/H04_F1B_RESTITUCION_PROSPECTIVA_IMPLEMENTADA.md','docs/DECISIONES_PROVISIONALES_PROTOTIPO.md','docs/MATRIZ_DECISIONES_IMPLEMENTACION.md'] as $p) $paths[]=$root.'/'.$p;
        $r=[];foreach($paths as $p)$r[substr($p,strlen($root)+1)]=hash_file('sha256',$p);ksort($r);return $r;
    }
    public static function metadata(PDO $db): array
    {
        $r=[];
        $r['tables']=$db->query("SELECT TABLE_NAME,ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA='salon_lab_core' ORDER BY TABLE_NAME")->fetchAll(PDO::FETCH_ASSOC);
        $r['columns']=$db->query("SELECT TABLE_NAME,COLUMN_NAME,COLUMN_TYPE,IS_NULLABLE,COLUMN_DEFAULT,EXTRA,GENERATION_EXPRESSION FROM information_schema.COLUMNS WHERE TABLE_SCHEMA='salon_lab_core' ORDER BY TABLE_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
        $r['constraints']=$db->query("SELECT TABLE_NAME,CONSTRAINT_NAME,CONSTRAINT_TYPE,ENFORCED FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA='salon_lab_core' ORDER BY TABLE_NAME,CONSTRAINT_NAME")->fetchAll(PDO::FETCH_ASSOC);
        $r['keys']=$db->query("SELECT TABLE_NAME,CONSTRAINT_NAME,COLUMN_NAME,ORDINAL_POSITION,REFERENCED_TABLE_NAME,REFERENCED_COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA='salon_lab_core' ORDER BY TABLE_NAME,CONSTRAINT_NAME,ORDINAL_POSITION")->fetchAll(PDO::FETCH_ASSOC);
        $r['checks']=$db->query("SELECT CONSTRAINT_NAME,CHECK_CLAUSE FROM information_schema.CHECK_CONSTRAINTS WHERE CONSTRAINT_SCHEMA='salon_lab_core' ORDER BY CONSTRAINT_NAME")->fetchAll(PDO::FETCH_ASSOC);
        $r['indexes']=$db->query("SELECT TABLE_NAME,INDEX_NAME,NON_UNIQUE,SEQ_IN_INDEX,COLUMN_NAME FROM information_schema.STATISTICS WHERE TABLE_SCHEMA='salon_lab_core' ORDER BY TABLE_NAME,INDEX_NAME,SEQ_IN_INDEX")->fetchAll(PDO::FETCH_ASSOC);
        return $r;
    }
    public static function schema(PDO $db): array
    {
        LabIdentity::tables($db,self::tables()); $m=self::metadata($db);
        $names=array_column($m['constraints'],'CONSTRAINT_NAME');
        foreach (['f1b_sale_version','f1b_movement_sign','f1b_allocation_sign','f1b_one_source_per_detail','f1b_movement_ledger_fk','f1b_movement_detail_fk','f1b_movement_source_fk','f1b_allocation_movement_fk','f1b_allocation_lot_fk','f1b_allocation_source_fk','f1b_one_allocation_per_lot','stock_unit_movements_reverses_movement_id_unique','stock_unit_lot_allocations_reverses_allocation_id_unique'] as $name) if(!in_array($name,$names,true))throw new RuntimeException('F1b constraint absent: '.$name);
        foreach($m['constraints'] as $c) if(str_starts_with($c['CONSTRAINT_NAME'],'f1b_')&&$c['CONSTRAINT_TYPE']==='CHECK'&&$c['ENFORCED']!=='YES')throw new RuntimeException('F1b CHECK not enforced');
        return ['metadata'=>$m,'sha256'=>hash('sha256',json_encode($m,JSON_THROW_ON_ERROR))];
    }
    public static function save(string $name,array $value,bool $progress=false): void
    {
        if(!preg_match('/^w13-[a-z-]+\.json$/D',$name))throw new RuntimeException('Evidence name rejected');
        $path=LabIdentity::ROOT.'/evidence/'.$name;
        if(!$progress&&file_exists($path))throw new RuntimeException('Evidence overwrite rejected');
        file_put_contents($path,json_encode($value,JSON_PRETTY_PRINT|JSON_THROW_ON_ERROR),LOCK_EX);
    }
    public static function load(string $name): array { return json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/'.$name),true,512,JSON_THROW_ON_ERROR); }
}
