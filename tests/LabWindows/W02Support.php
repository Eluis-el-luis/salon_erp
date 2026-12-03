<?php
declare(strict_types=1);
require_once __DIR__.'/Identity.php';
final class LabW02
{
    public static function tables(): array
    {
        $tables=array_merge(LabIdentity::TABLES,['centros_costo','cuentas_contables','cuentas_por_pagar','detalle_asientos','mermas','monedas','tipos_cambio']);
        sort($tables); return $tables;
    }
    public static function snapshot(PDO $db): array
    {
        $result=[];
        foreach (self::tables() as $table) { $result[$table]=$db->query("SELECT * FROM `$table` ORDER BY id")->fetchAll(PDO::FETCH_ASSOC); }
        return $result;
    }
    public static function original(PDO $db): array
    {
        $original=json_decode(file_get_contents(LabIdentity::ROOT.'/evidence/LAB-W01-0001.json'),true,512,JSON_THROW_ON_ERROR);
        $row=$db->query("SELECT * FROM items WHERE codigo='LAB-W01-0001-EMPTY'")->fetch(PDO::FETCH_ASSOC);
        if ($row!==$original['observed_item']) { throw new RuntimeException('H01 fixture changed'); }
        return $row;
    }
}
