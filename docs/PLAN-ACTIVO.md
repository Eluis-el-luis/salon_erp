# Plan activo

Fecha: 2026-12-23. Rama `auditoria`. Punto de reanudación entre conversaciones: estado, siguiente paso y lo que falta decidir. **Todo lo anterior (fases A, B de seguridad y D de bitácora, arqueo, informes del 2026-12-22, tablas de commits, verificaciones y no verificados) está, literal, en `docs/HISTORIAL.md`.**

Documentos: `DECISIONES-PENDIENTES.md` (decisiones tomadas por defecto, #1-#46) · `PLAN-BLOQUE-B.md` (§6: ejecución y comparación de totales) · `PLAN-BLOQUE-C.md` (catálogo oficial, tabla por clave) · `PLAN-SALDOS-INICIALES.md` · `BITACORA-ACCIONES.md` (42 acciones) · `REGLAS-FINANCIERAS.md` · `ARQUITECTURA.md` · `RESPUESTAS-CONTADOR.md` · `CATALOGO-OFICIAL-MAPEO.md` · `AUDITORIA-HALLAZGOS.md` · `BASELINE-FALLOS-e7f3e06.txt` · `INSTALACION-DEMO-MIGRACIONES-D.md`.

## Estado y siguiente paso

- **Hecho:** Plan A pasos 0-4 (el 4 es la fase B), Plan B de seguridad, fase A de permisos, fase D de PIN y bitácora, arqueo completo (commits 1 a 17), fases 1 a 4 del 2026-12-22 y el encargo «fases 2, 3, B y D» del 2026-12-23 (informe abajo).
- **Siguiente (propietario):** (1) correr las clases `RefreshDatabase` de la lista; (2) aplicar en `salon_erp` la migración y el seeder de la fase 2, con respaldo; (3) pruebas en el navegador; (4) visto bueno del contador a la propuesta corregida (`2.1.5`) para empezar el **bloque C** (`PLAN-BLOQUE-C.md`) y después los **saldos iniciales**; (5) decidir cómo construir el instalador desde el principal (con las migraciones nuevas en el volcado de la demo).
- **Esperando al propietario o al contador:** preguntas del catálogo y consultas Q0-Q12 (`CATALOGO-OFICIAL-MAPEO.md`); decisiones de `DECISIONES-PENDIENTES.md`; las de `AGENTS.md` §4 (restringir `/ventas/{id}/anular`, portal del colaborador).
- **No empezar el bloque C ni los saldos iniciales sin su orden.** Plan A: 5+8 bloqueados por el contador; 6-7 en pausa (reinstalación, D4); 9-10 pendientes.
- **Sin resolver, preexistente:** ~235 fallos del baseline (fixtures sin `Usuario` sembrado en `salon_erp_test`); no se investigaron.

## Reglas de ejecución

- Un commit por tema, prueba roja antes y verde después; nunca se relaja una aserción económica. Sin push ni merge sin pedirlo.
- Pruebas **solo** contra `salon_erp_test`, con `E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe vendor/phpunit/phpunit/phpunit <archivo o carpeta>`: sin `composer test`, sin `--parallel` y sin `--filter` por nombre de método (con la bandera en `1` reconstruye la base). Requieren MySQL iniciado.
- `SALON_TEST_DB_RESET_ALLOWED` está en `0` en `.env.testing`. Solo las clases `RefreshDatabase` lo exigen (~11 min). Cada uso lo autoriza el propietario, solo durante la tanda, y se devuelve a `0`. Las de `DatabaseTransactions` (Caja, Permisos, Caracterización) no lo necesitan.
- En `salon_erp` solo `SELECT`. Migraciones nuevas con `--path` (`php artisan migrate` se detiene en la guarda de `2026_11_16_000003`). `--env=testing` no sirve para migrar `salon_erp_test` (#12): se usan las variables de `phpunit.xml`.
- No se ejecutan `tests/Support/isolation-snapshot.php` ni `development-rebuild*.php`. No se tocan la demo, los respaldos ni las demás carpetas de `E:\`.

### Bitácora: huecos pendientes

`BitacoraCoberturaRutasTest` clasifica las rutas de escritura de contabilidad, inventario, caja, nómina y usuarios. Quedan **3 huecos** sin rastro, ninguno de dinero: `POST contabilidad/politicas/ensayo/{target}/{action}`, `POST nomina/estructuras` y `POST nomina/estructuras/{id}/toggle`. La prueba los cuenta: si cambia el número, actualizar esta lista y `BITACORA-ACCIONES.md` (justificación y recomendación de cada uno). Historia del conteo en `HISTORIAL.md`.

### Fase de entrega (detalle en `HISTORIAL.md`, «Decisiones y tareas para la fase de entrega»)

1. Una sola ruta de instalación reproducible (hoy `migrate` choca con la guarda de `2026_11_16_000003`; la demo usa un volcado propio).
2. Código detrás de puertas de prueba (11 migraciones pendientes en `salon_erp`): habilitar, eliminar o aparcar, sin borrar sin confirmación.
3. Migraciones de las fases D, arqueo y bancos al volcado del instalador de la demo (cambian sus constantes de tablas, índices y claves foráneas).
4. Álvaro configura los autorizadores en `/autorizaciones` (incluido `caja.reconteo`, que exige otra persona) y la cuenta bancaria de cada método y moneda en `/bancos`.
5. Saldos iniciales antes de operar (`PLAN-SALDOS-INICIALES.md`). `public/build` no se versiona: `npm run build` en cada instalación.

## Informe final: encargo «fases 2, 3, B y D» (2026-12-23)

Sin el propietario: cada duda se resolvió con la opción conservadora y se anotó en `DECISIONES-PENDIENTES.md` (#13-#46). En `salon_erp` solo hubo `SELECT` (dentro de `START TRANSACTION READ ONLY`). Migraciones solo en `salon_erp_test`, con `--path`. Ninguna clase `RefreshDatabase` se corrió. Lista de commits: `HISTORIAL.md`, «Entradas posteriores».

**Fase 2, bancos (hecha).** (a) `808dd68`, `519cb79`: un cobro con tarjeta o transferencia, y su anulación, mueve `saldo_actual`, crea `MovimientoBancario` y asienta en la cuenta contable de la **cuenta bancaria real**, elegida por método + moneda en `metodo_pago_cuentas` (migración `2026_12_23_000001`, pantalla de Álvaro en `/bancos`, acción `banco.metodo_pago`). Sin asignación, el cobro se rechaza con mensaje claro, sin cuenta por defecto. (b) Caracterización C2: **ningún código cambió**. C2a (BAC NIO) sigue en `1.1.2.2` y C2b (LAFISE NIO) en `1.1.2.1`, que son las cuentas de las cuentas reales; se agregó C2c (BAC USD → `1.1.2.3`) y los montos no cambiaron (#19). (c) `80e18cc`: la tarjeta entra por el total y la comisión se registra después como cargo bancario `CBA-*`. (d) `8239af8`: la transferencia en USD que sale de un banco se valora a la tasa oficial del día.

**Fase 3, salidas con origen (hecha, commits 10 a 17).** `db09c01` caja chica (mínimo: sale del efectivo de una caja abierta); `1103b16` gasto contable; `066e21d` retiro con conversión USD (`3.3` a la tasa oficial, diferencial `4.6`/`7.5`); `f7a9719` compra de contado y abono a proveedores; `54a571c` adelantos (y sus abonos entran); `6066b89` nómina; `f7c202b` devolución en efectivo por anulación; `91e2ea3` extracto bancario negativo conciliable. Toda salida indica caja o cuenta bancaria de origen (`OrigenFondosService`) y se rechaza sin fondos con el cálculo del arqueo. El cargo bancario conserva su aviso de saldo negativo. `f60e9fa`: las migraciones `000002` y `000003` abortan con duplicados (`MigracionesUnicidadAbortanTest`, en una conexión con prefijo propio que crea y borra sus tablas).

**Fase B, clasificación por tipo (hecha; detalle en `PLAN-BLOQUE-B.md` §6).** `fdf2c8f`: primero, una prueba de equivalencia (`ClasificacionPorTipoTest`) con el código anterior: resultados, balance, cierre y panel, con cuentas 7.x y de naturaleza contraria. Después, panel, resultados, balance, cierre, formulario de gasto y caja chica leen la clase de `tipo` (`App\Support\ClaseCuenta`): `fba3fea`, `fab2d0e`, `bd73c2c`, `eb24075`. `8c053c6`: el balance suma en centavos. `3adbba8`: vista del balance general portada de la demo (solo presentación). Las 7.x **sí** entraban en los totales, como «otros egresos», con su propio subtotal. Se conservaron igual, reconocidas por el grupo `grupo_otros_egresos` y no por el prefijo. **Ningún total cambió**: no hubo que revertir ningún reporte.

| Comparación en `salon_erp` (solo lectura) | Antes (prefijo) | Después (tipo) |
|---|---|---|
| Resultados 2026-11 | 0.00 en todo | idéntico |
| Resultados 2026-12 e histórico | ingresos 37,812.00 · costos 2,240.00 · gastos 200.00 · otros egresos 33,609.00 · neta 1,763.00 | idéntico |
| Panel 2026-12 (y serie 0.00 / 37,812.00) | ingresos 37,812.00 · costos 2,240.00 · gastos op. 200.00 · otros 33,609.00 · margen 94.1 % | idéntico |
| Balance al 2026-11-30 | activo 2,000.00 = pasivo 2,000.00 + patrimonio 0.00 | idéntico |
| Balance al 2026-12-31 y a hoy | activo 5,163.00 = pasivo 3,400.00 + patrimonio 1,763.00 | idéntico |

La foto completa (saldo por cuenta incluido) es idéntica byte a byte. El cierre fiscal no se ejecuta sobre `salon_erp` porque escribe; su equivalencia (líneas del CIE y bitácora) la fija la prueba en `salon_erp_test`.

**Fase D, documentos (hecha).** (a) `76c04b1`: la tabla de `PLAN-BLOQUE-C.md` se rehízo desde las 33 claves de `config/cuentas.php` con las cinco correcciones pedidas; 14 claves tienen un código que cambia de significado (⚠). (b) `1c40dc2`: `PLAN-SALDOS-INICIALES.md` suma activos fijos, préstamos y tarjetas, impuestos, retenciones, propinas y adelantos. (c) Este archivo (antes 417 líneas) y `HISTORIAL.md`.

**Verificación final** (PHP 8.3 de Laragon, `salon_erp_test`, sin bandera; corrida en `6b943b4` y repetida tras el formato de `74c0788`): `tests/Feature/Caja` **124/124**, `tests/Feature/Permisos` **441/441**, `tests/Feature/Caracterizacion` **36/36**. Sin fallos, ni siquiera del baseline. `tests/Unit` 674/681: los 7 rojos son de `H01InventoryTraceTest`, ya conocidos antes del encargo y sin relación con él. Cada prueba nueva se vio en rojo contra el código anterior. Pint: las 4 pruebas nuevas que fallaban se formatearon (`74c0788`); los otros 34 archivos tocados ya fallaban Pint antes y no se reformatearon.

**No verificado:**
- Nada se probó en el navegador (lista abajo).
- No hay concurrencia real (dos peticiones a la vez): los candados se probaron por lectura y con `FOR UPDATE`.
- Siguen en error de baseline, igual antes y después de B (fixture sin `Usuario`): `FiscalClosingSignsTest`, `AccountingReportCharacterizationTest` (su prueba de códigos atípicos fija el comportamiento anterior y fallará por diseño, #40), `BankChargeRefundTest`, `AccountingBankChargeSimulationTest` y `AccountingReportExtractionTest`.
- `AccountingCatalogueInventory` y el adaptador de `AccountingReportExtractor` siguen leyendo el prefijo (#39).
- La demo no se consultó.

**Clases `RefreshDatabase` que debe correr el propietario** (bandera en `1` solo durante la tanda; comparar por nombre con `BASELINE-FALLOS-e7f3e06.txt`): `VentaCicloVidaTest`, `VentaPagosMixtosTest`, `DashboardGerencialTest`, `AccesoFinanzasContadorTest`, `ContabilidadVistasTest`, `BancosMesaCambioTest`, `AdminClientesServiciosTest`, `NominaCorridaTest`, `CadenaSuministroApTest`, `AppointmentAvailabilityTest` y `CatalogoCuentasTest`. Todas están en `tests/Feature/` y se corren por archivo:

```powershell
$php = 'E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
foreach ($c in 'VentaCicloVidaTest','VentaPagosMixtosTest','DashboardGerencialTest','AccesoFinanzasContadorTest','ContabilidadVistasTest','BancosMesaCambioTest','AdminClientesServiciosTest','NominaCorridaTest','CadenaSuministroApTest','AppointmentAvailabilityTest','CatalogoCuentasTest') { & $php vendor/phpunit/phpunit/phpunit "tests/Feature/$c.php" }
```

Después, devolver la bandera a `0` y comprobar que `salon_erp_test` conserva aplicadas las migraciones `2026_12_19_000001` a `2026_12_23_000001`. Si una queda `Pending`, reaplicarla con `--path` y las variables de `phpunit.xml`.

**Comandos para `salon_erp`** (no ejecutados; con respaldo previo). Verificado con `SELECT` el 2026-12-23: `000002` a `000006` ya están aplicadas (lotes 5 a 9) y no hay cajas abiertas. Solo falta la migración de la fase 2 y, después, la asignación inicial de cuentas por método. El seeder es idempotente, solo crea filas que falten y avisa lo que no pueda asignar.

```powershell
$php = 'E:\laragon\bin\php\php-8.3.30-Win32-vs16-x64\php.exe'
& $php artisan migrate --path=database/migrations/2026_12_23_000001_cuentas_bancarias_por_metodo_de_pago.php
& $php artisan db:seed --class=MetodoPagoCuentasSeeder
& $php artisan migrate:status
```

Sin esa asignación, los cobros `bac`/`lafise` se rechazan hasta que Álvaro la complete en `/bancos`. `npm run build` ya se ejecutó (vista del balance); recargar con Ctrl+F5.

**Pruebas en el navegador:**
1. `/bancos` como Álvaro: asignar método + moneda → cuenta. POS: cobro con tarjeta y con transferencia en NIO y USD; sin asignación, mensaje claro. Anular: devuelve desde la misma cuenta. Comisión de tarjeta como cargo. Transferencia USD desde un banco.
2. Selector de origen y rechazo sin fondos en: gasto de caja chica, gasto contable, retiro (también en USD), compra de contado, abono a proveedor, adelanto y su abono, y nómina (wizard). Un cargo bancario que deja saldo negativo sigue pidiendo confirmación.
3. Anular una venta con la caja del cobro ya cerrada: aparece el selector «caja de devolución»; sin fondos, no se anula.
4. Conciliación con extracto negativo y diferencia 0.00.
5. `/contabilidad/resultados` (secciones y otros egresos), `/contabilidad/balance` (vista nueva, «CUADRADO», responsive), KPIs del panel, y un cierre fiscal en un período de prueba.
