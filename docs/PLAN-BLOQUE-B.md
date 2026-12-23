# Plan del bloque B: clasificar por `tipo` en vez de por prefijo de código

Fecha: 2026-12-22. Estado: **ejecutado el 2026-12-23** (orden del propietario del encargo «fases 2, 3, B y D»; ver §6). Corresponde al paso 4 del Plan A (`PLAN-ACTIVO.md`).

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

## 6. Ejecución (2026-12-23)

**Consulta previa (§4), solo lectura:** en `salon_erp`, 0 cuentas con `tipo` distinto de su primer dígito (contando `7` como `gasto`), 0 cuentas de nivel 1 con movimiento y 0 códigos imputables fuera de `[1-7].`. Las cuentas de naturaleza contraria son `3.3` (patrimonio deudora) y `4.5` (ingreso deudora); todas las `7.x` son `gasto` bajo el grupo `7`. En `salon_erp_test` el catálogo se siembra en cada prueba.

**Commits:**

| Paso | Commit | Qué | Prueba roja → verde |
|---|---|---|---|
| 1 | `fdf2c8f` | `ClasificacionPorTipoTest`: equivalencia de resultados (mes, histórico, vista por sección), balance (antes y después del cierre), cierre (líneas del CIE y bitácora) y panel (KPIs y serie), con 7.x y naturaleza contraria | Verde con el código por prefijo (es el «antes») |
| 2-4a | `fba3fea` | `App\Support\ClaseCuenta` + clave `grupo_otros_egresos` + `DashboardService` | `ClasePorTipoNoPorPrefijoTest::panel` |
| 4b | `fab2d0e` | `ContabilidadController::resultados` y `diario`, vista `accounting/resultados` por rubro | `…::resultados`, `…::formulario_de_gasto` |
| 4c | `bd73c2c` | `PeriodoContableController::balanceGeneral` y `cierreFiscal` | `…::balance`, `…::cierre` |
| 5 | `8c053c6` | Balance en centavos enteros | `BalanceEnCentavosTest` (perdía un centavo en el límite de `DECIMAL(15,2)`) |
| 4d | `eb24075` | `CajaChicaController` (cuenta de los tipos de gasto iniciales) | `…::caja_chica` + equivalencia (sigue la `6.1`) |
| 6 | `4ec52d8` | `ARQUITECTURA.md`, `REGLAS-FINANCIERAS.md` §5.10, este documento | — |
| 7 | `3adbba8` | Vista del balance general portada de la demo (solo presentación; compilada con Vite) | `ClasificacionPorTipoTest::la_vista_del_balance_portada_de_la_demo` |

Aparte, `be32f99` corrigió un falso positivo de `ClavesCuentasUsadasTest` introducido en la fase 3 (`OrigenFondosService`).

**Comparación de totales antes y después (datos reales de `salon_erp`, solo lectura, `START TRANSACTION READ ONLY`; script `snapshot-b.php` del scratchpad):**

| Reporte | Antes (prefijo) | Después (tipo) |
|---|---|---|
| Resultados 2026-11 | todo 0.00 | todo 0.00 |
| Resultados 2026-12 e histórico | ingresos 37,812.00; costos 2,240.00; gastos 200.00; otros egresos 33,609.00; utilidad neta 1,763.00 | idéntico |
| Panel 2026-12 | ingresos 37,812.00; costos 2,240.00; gastos de operación 200.00; otros egresos 33,609.00; margen 94.1 % | idéntico |
| Serie mensual del panel | 0.00, 37,812.00 | idéntico |
| Balance al 2026-11-30 | activo 2,000.00 = pasivo 2,000.00 + patrimonio 0.00 | idéntico |
| Balance al 2026-12-31 y a hoy | activo 5,163.00 = pasivo 3,400.00 + patrimonio 1,763.00 (8 cuentas) | idéntico |

El JSON completo (saldo por cuenta incluido) es idéntico byte a byte. El cierre fiscal no se puede ejecutar sobre `salon_erp` (escribe): su equivalencia la fija `ClasificacionPorTipoTest` en `salon_erp_test` (líneas del CIE y cifras de la bitácora iguales con el código anterior y el nuevo).

**Decisiones (conservadoras, sin el propietario):**

- **Las 7.x («otros egresos») conservan su total propio.** Por `tipo` son `gasto`; clasificarlas solo por tipo las habría pasado a «gastos de operación» y movido la utilidad operativa del Estado de Resultados y `gastos_operativos`/`otros_egresos` del panel. Se reconocen por pertenecer al grupo `grupo_otros_egresos` de `config/cuentas.php` (hoy `7`, cuenta existente sin movimiento; ningún código cambió). En el balance y el cierre gastos y otros egresos restan igual, así que no hay diferencia. El bloque C decide dónde quedan en el catálogo oficial (basta con cambiar esa clave).
- **El signo sale de la clase, no de la naturaleza** (el §5 de este plan decía «el signo de la naturaleza»): con la naturaleza, `4.5`, `3.3` y una depreciación acumulada habrían cambiado de signo y movido los totales. Se conserva el comportamiento actual, fijado por la prueba de equivalencia.
- **Ningún total cambió**, así que no hubo que revertir ningún reporte. Comparación con datos reales: la foto de `salon_erp` (resultados de cada mes con asientos y el histórico, panel de cada mes y serie, balance a cada fin de mes y a hoy), tomada en solo lectura antes y después, es **idéntica byte a byte** (ver el informe en `PLAN-ACTIVO.md`).
- **Fuera de alcance, a propósito:** `AccountingCatalogueInventory` (inventario de diagnóstico con campos `legacy` que describen la clasificación heredada por prefijo) y el «adaptador heredado» de `AccountingReportExtractor` (herramienta de comparación de reportes; sus pruebas están en error de baseline y no se pueden verificar). Con el catálogo actual su mapeo coincide con `tipo`; si el bloque C cambia códigos, deben seguir a `ClaseCuenta`.
- **Prueba de baseline que fija el comportamiento anterior:** `AccountingReportCharacterizationTest::test_alternative_codes_are_omitted_by_results_and_misclassified_by_balance` describe justamente lo que B corrige (códigos atípicos omitidos o mal clasificados). Hoy está en error de entorno (fixture sin usuario sembrado); cuando el propietario la haga correr, fallará por diseño y habrá que actualizarla a la clasificación por tipo.
