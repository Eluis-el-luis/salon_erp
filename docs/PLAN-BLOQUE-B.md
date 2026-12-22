# Plan del bloque B: clasificar por `tipo` en vez de por prefijo de código

Fecha: 2026-12-22. Estado: **plan, sin código** (no se implementa sin la orden del propietario). Corresponde al paso 4 del Plan A (`PLAN-ACTIVO.md`).

## 1. Objetivo y regla de aceptación

Hoy los reportes deciden si una cuenta es activo, pasivo, capital, ingreso, costo o gasto mirando el **primer dígito del código** (`LIKE '4%'`, `str_starts_with($codigo, '5')`…). El bloque C cambia códigos (por ejemplo, `1.1.1.2` pasa de caja en dólares a efectivo en córdobas; los retiros pasan de `3.3` a `3.1.6`), así que la clasificación debe depender de la columna `tipo` (y la naturaleza) de `cuentas_contables`, no del texto del código.

**Regla de aceptación: totales idénticos.** Con los datos de `salon_erp_test` y con la caracterización (`tests/Feature/Caracterizacion/CatalogoActualTest.php`, T1 y T2), el Estado de Resultados, el Balance General, el cierre fiscal y el panel deben dar **exactamente los mismos totales, al centavo**, antes y después. Sin cambio de datos ni de códigos.

## 2. Inventario de puntos a cambiar (búsqueda del 2026-12-22, 27 coincidencias)

| Archivo | Coincidencias | Qué hace |
|---|---|---|
| `app/Http/Controllers/PeriodoContableController.php` | 12 | Balance general (activo/pasivo/capital, línea calculada `3.99`) y cierre fiscal (cuentas de resultado 4/5/6) |
| `app/Http/Controllers/ContabilidadController.php` | 8 | Estado de Resultados y mayor por clase |
| `app/Services/DashboardService.php` | 6 | KPIs del panel (ingresos clase 4, costos clase 5), siempre sin `cierre_fiscal` |
| `app/Http/Controllers/CajaChicaController.php` | 1 | Filtro de cuentas de gasto para el gasto de caja chica |

Antes de editar se repite la búsqueda con patrones más amplios (`whereRaw`, `SUBSTRING`, `LEFT(codigo`, comparaciones en Blade y JS del catálogo) y se agrega cualquier hallazgo a esta tabla.

## 3. Pasos (un commit por paso, prueba roja antes y verde después)

1. **Prueba de equivalencia** `tests/Feature/Caracterizacion/ClasificacionPorTipoTest.php` (`DatabaseTransactions`): siembra el catálogo actual, crea asientos de todas las clases y fija los totales de resultados, balance, cierre y panel. Debe pasar con el código actual (es el «antes»).
2. **Prueba de que el prefijo ya no manda:** una cuenta de ingreso con código atípico (por ejemplo `9.9`, `tipo = ingreso`) debe sumar en ingresos. Roja con el código actual.
3. **Resolver único** `App\Support\ClaseCuenta` (o método en `Cuentas`): devuelve la clase a partir de `tipo`; consultas con `whereIn('tipo', [...])` en vez de `LIKE`. Verificar antes que todas las cuentas del catálogo actual tengan `tipo` coherente con su primer dígito (consulta de solo lectura en el anexo).
4. Migrar, en este orden: `DashboardService`, `ContabilidadController` (resultados), `PeriodoContableController` (balance y cierre), `CajaChicaController`. Tras cada uno: equivalencia + caracterización (21) en verde.
5. Pasar a centavos enteros los umbrales en flotante de `PeriodoContableController` (`> 0.005`), como recomendó la revisión de tolerancias; la línea `3.99` sigue siendo calculada (su código lo decide el bloque C).
6. Documentar en `ARQUITECTURA.md` y `REGLAS-FINANCIERAS.md` que la clase sale de `tipo`.
7. **Al terminar B:** portar la vista del balance general de la demo (anotado en `PLAN-ACTIVO.md`).

## 4. Consulta de solo lectura previa (para el propietario)

```sql
-- Cuentas cuyo tipo no coincide con el primer dígito del código: debe dar 0 filas antes de empezar.
SELECT codigo, nombre, tipo FROM cuentas_contables
WHERE NOT ((codigo LIKE '1%' AND tipo = 'activo') OR (codigo LIKE '2%' AND tipo = 'pasivo')
        OR (codigo LIKE '3%' AND tipo IN ('capital','patrimonio')) OR (codigo LIKE '4%' AND tipo = 'ingreso')
        OR (codigo LIKE '5%' AND tipo = 'costo') OR (codigo LIKE '6%' AND tipo = 'gasto'));
```

Los valores exactos del enum `tipo` se confirman en la migración del catálogo antes de correrla; si hay filas, se corrigen los datos en el bloque C, no en B.

## 5. Riesgos

- Cuentas contra-naturaleza (`4.5` descuentos, deudora dentro de ingresos; depreciación acumulada, acreedora dentro de activo): la clase sale de `tipo`, el signo de la naturaleza. La prueba de equivalencia debe incluirlas.
- `cierre_fiscal` se excluye siempre en el panel y en resultados: la prueba lo fija.
- Clases `RefreshDatabase` afectadas (`DashboardGerencialTest`, `ContabilidadVistasTest`, `FiscalClosingSignsTest`): las corre el propietario con la bandera.
