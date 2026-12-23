<?php

namespace App\Support;

use App\Models\CuentaContable;

/**
 * FASE B (Plan A, paso 4): la clase de una cuenta sale de su `tipo` (cuentas_contables.tipo), nunca del primer dígito
 * del código, para que el bloque C pueda cambiar códigos sin descomponer los reportes.
 *
 * - El SIGNO del saldo es el de la CLASE, no el de la naturaleza: una cuenta de naturaleza contraria (4.5 descuentos,
 *   3.3 retiros, una depreciación acumulada) resta dentro de su clase, como siempre lo hizo el código por prefijo.
 * - «Otros egresos» (hoy el grupo 7: diferencial cambiario, faltantes y sobrantes de caja) son cuentas de tipo `gasto`
 *   con total propio en el Estado de Resultados y en el panel, fuera de los gastos de operación. El enum `tipo` no las
 *   distingue, así que se reconocen por pertenecer al grupo `grupo_otros_egresos` de config/cuentas.php (la cuenta
 *   del grupo y todas sus subcuentas). Su lugar en el catálogo oficial lo decide el bloque C.
 */
final class ClaseCuenta
{
    public const ACTIVO = 'activo';

    public const PASIVO = 'pasivo';

    public const PATRIMONIO = 'patrimonio';

    public const INGRESO = 'ingreso';

    public const COSTO = 'costo';

    public const GASTO = 'gasto';

    /** Tipos que forman el Estado de Resultados y se cierran en el cierre fiscal. */
    public const DE_RESULTADO = [self::INGRESO, self::COSTO, self::GASTO];

    public const RUBRO_INGRESOS = 'ingresos';

    public const RUBRO_COSTOS = 'costos';

    public const RUBRO_GASTOS = 'gastos';

    public const RUBRO_OTROS = 'otros';

    /**
     * +1 si el saldo de la clase se lee DEBE − HABER (activo, costo, gasto); −1 si se lee HABER − DEBE (pasivo,
     * patrimonio, ingreso). Depende del tipo, no de la naturaleza.
     */
    public static function signo(string $tipo): int
    {
        return in_array($tipo, [self::ACTIVO, self::COSTO, self::GASTO], true) ? 1 : -1;
    }

    /**
     * Ids de la cuenta del grupo «otros egresos» y de todas sus subcuentas. Vacío si el grupo no existe en el catálogo
     * (entonces ninguna cuenta es «otros egresos»).
     *
     * @return array<int, int>
     */
    public static function idsOtrosEgresos(): array
    {
        $raiz = CuentaContable::where('codigo', Cuentas::codigo('grupo_otros_egresos'))->value('id');
        if (! $raiz) {
            return [];
        }
        $ids = [(int) $raiz];
        $frontera = $ids;
        while ($frontera !== []) {
            $hijos = array_values(array_diff(
                CuentaContable::whereIn('cuenta_padre_id', $frontera)->pluck('id')->map(fn ($id) => (int) $id)->all(),
                $ids
            ));
            $ids = array_merge($ids, $hijos);
            $frontera = $hijos;
        }
        sort($ids);

        return $ids;
    }

    /**
     * Rubro del Estado de Resultados: ingresos, costos, gastos (de operación) u otros (egresos). Null si el tipo no es
     * de resultado.
     *
     * @param  array<int, int>  $idsOtrosEgresos  de idsOtrosEgresos()
     */
    public static function rubro(string $tipo, int $cuentaId, array $idsOtrosEgresos): ?string
    {
        return match ($tipo) {
            self::INGRESO => self::RUBRO_INGRESOS,
            self::COSTO => self::RUBRO_COSTOS,
            self::GASTO => in_array($cuentaId, $idsOtrosEgresos, true) ? self::RUBRO_OTROS : self::RUBRO_GASTOS,
            default => null,
        };
    }

    /** Condición SQL (sobre el alias dado) que reconoce las cuentas del grupo «otros egresos». Solo enteros. */
    public static function sqlEnOtrosEgresos(string $columnaId, array $idsOtrosEgresos): string
    {
        return $idsOtrosEgresos === []
            ? '1 = 0'
            : $columnaId.' IN ('.implode(',', array_map('intval', $idsOtrosEgresos)).')';
    }
}
