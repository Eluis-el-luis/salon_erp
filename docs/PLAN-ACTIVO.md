# Plan activo

Fecha: 2026-12-20. Rama `auditoria`. Este archivo es el punto de reanudación entre conversaciones: qué está hecho, qué sigue y qué falta decidir. Los detalles viven en los documentos enlazados.

Documentos relacionados:
- `docs/AUDITORIA-HALLAZGOS.md`: hallazgos, 18 decisiones pendientes y lo no verificado.
- `docs/CATALOGO-OFICIAL-MAPEO.md`: mapeo código actual → oficial y decisiones del catálogo.
- `docs/consultas-catalogo.sql`: consultas de solo lectura para las bases.
- `docs/BASELINE-FALLOS-e7f3e06.txt`: fallos de la suite antes del refactor (referencia para comparar).
- `docs/REQUISITOS-Y-DECISIONES.md`: requisitos de negocio y decisiones D1-D9 (manda sobre `AGENTS.md` en roles, PIN y requisitos).
- `docs/BITACORA-ACCIONES.md`: las 22 acciones de la bitácora con su controlador y su prueba, y los huecos pendientes.
- `docs/INSTALACION-DEMO-MIGRACIONES-D.md`: cómo entran las dos migraciones de la fase D en la instalación de la demo.

## Estado actual y siguiente paso

- **Hecho:** Plan A pasos 0-3 (mapeo, caracterización, refactor `Cuentas`, pruebas de coherencia), Plan B completo (S1-S5 más SEG-15) y la **fase A de permisos de rutas y menú** (A1 a A9, 2026-12-20; commits en "Estado de commits"). Último commit de código: `8461082` (A8, `POST /asistencia/salida`, SEG-06).
- **Plan por fases (decisión del 2026-12-20, detalle en `REQUISITOS-Y-DECISIONES.md` §0 y §6):** **A** permisos de rutas y menú (hecha); **B** = Plan A paso 4 (clasificar por `tipo` en vez de prefijo, sin cambio de datos); **C** = pasos 5+8 del catálogo, con plan aparte; **D** = PIN configurable por acción, lista de autorizadores, bitácora, PIN en descuentos y al eliminar productos (incluye el borrado y la cancelación de citas con bitácora).
- **A10 hecho (2026-12-20)**, con las decisiones D10-D14: `/caja-chica` y `/caja-chica/gasto` vuelven a recepción con PIN de supervisor en cada gasto (modo estricto) y sin reasignar el responsable; `POST /sales/bill-appointment` cerrado al contador; la salida no posterior a la entrada responde 422; se retira `DELETE /api/appointments/{id}` (las citas se cancelan y reactivan por estado). Commits en "Estado de commits".
- **Fase D implementada (2026-12-20, plan aprobado por el propietario):** PIN por acción con autorizadores delegables (`/autorizaciones`), bitácora inmutable y sección «Movimientos → Bitácora» en el panel. Acciones instrumentadas: anular venta, eliminar producto, descuento manual, apertura y cierre de caja, gasto de caja chica, aprobaciones de ventas y compras, asiento manual y su reversión, mermas, apertura de kárdex y cambio de estado de citas. Commits en "Estado de commits"; verificación y pendientes en "Fase D: verificación y pendientes". **Desviación del plan:** el catálogo y la política de PIN viven en `config/bitacora.php`, no en una tabla `acciones_autorizacion` con seeder.
- **Fase D completada (2026-12-20, segundo bloque):** además de lo anterior quedan instrumentados el cierre de período (`periodo.cierre`), el cierre de caja con fondo prospectivo, el precio de artículos y de servicios y variantes (`inventario.precio`, `servicio.precio`), la baja de servicio (`servicio.eliminar`), las fórmulas (`servicio.formula`) y el alta, cambio y baja de usuarios con rol, sueldo, contraseña y PIN sin guardar los secretos (`usuario.*`). Catálogo: **22 acciones**. Tabla con controlador y prueba: `docs/BITACORA-ACCIONES.md`. `BitacoraCoberturaRutasTest` recorre las 63 rutas de escritura de contabilidad, inventario, caja, nómina y usuarios y deja a la vista **16 huecos pendientes** (sección "Bitácora: huecos pendientes"). Guía para las dos migraciones en la demo: `docs/INSTALACION-DEMO-MIGRACIONES-D.md`. Commits en "Estado de commits".
- **Siguiente paso:** revisar con el propietario la fase D (qué acciones delegar, ver la bitácora y los avisos de motivo en el navegador, si la baja de servicio debe pedir PIN), decidir cómo construir el instalador desde el principal (y con él las migraciones de D en la demo), y pasar la bandera para las clases `RefreshDatabase` que tocan ventas, caja y panel. Después, decidir qué huecos de la bitácora se cierran. **No empezar B ni C sin su orden.** Antes de B, correr la caracterización (21 pruebas, ver abajo) para confirmar que sigue en verde.
- **Esperando al propietario o al contador:** pasos 5+8 y 9 del Plan A (preguntas 1-7 del contador), las consultas Q0-Q12, las decisiones de la sección "Decisiones pendientes" y las de la fase de entrega.
- **Sin resolver, preexistente:** 235 fallos en el baseline (mayoría `ModelNotFoundException [App\Models\Usuario]` por fixtures sin usuario sembrado en `salon_erp_test`); no se investigaron.

## Reglas de ejecución

- Un commit por tema. Sin push ni merge sin pedirlo.
- Reglas financieras, inventario y nómina: prueba antes y después. No se relaja una aserción para que un test pase.
- Las pruebas corren **solo** contra `salon_erp_test`, con el PHP 8.3 de Laragon, sin `composer test`, sin `--parallel` y con `--filter`. Requieren MySQL iniciado.
- `SALON_TEST_DB_RESET_ALLOWED` está hoy en `0` en `.env.testing`. Solo las pruebas con `RefreshDatabase` lo exigen (reconstruyen el esquema, ~11 min). Las de `DatabaseTransactions` (la caracterización, por ejemplo) no lo necesitan mientras `salon_erp_test` ya esté migrada. Cada uso del flag se pide al propietario, se pone en `1` solo durante la tanda y se devuelve a `0` siempre, incluso si algo falla.
- Las pruebas nuevas de permisos de la fase A (`tests/Feature/Permisos/*`, con `DatabaseTransactions`, y `tests/Unit/RetencionVentasPorRolTest.php`, que no toca la base) **no necesitan la bandera**. Las clases con `RefreshDatabase` y las de concurrencia sí.
- No se ejecutan `tests/Support/isolation-snapshot.php` ni `development-rebuild*.php` (usan `root` sobre `salon_erp`).
- No se tocan la demo, los respaldos ni las demás carpetas de `E:\`.

---

## Plan A: alineación al catálogo oficial

**Decisiones registradas** (detalle en `CATALOGO-OFICIAL-MAPEO.md` §1): el xlsx del contador manda (D1); `salon_erp` es solo desarrollo (D2); las consultas las corre el propietario (D3); la migración de datos está **en pausa** porque el salón recibirá una reinstalación (D4); los pasos 5 y 8 se despliegan **juntos** (D5); caracterización antes del refactor (D6); FIN-05 registrado (D7).

| # | Paso | Estado | Riesgo | Depende de |
|---|---|---|---|---|
| 0 | Mapeo y decisiones en `docs/CATALOGO-OFICIAL-MAPEO.md` | **Hecho** (`cbc5d12`) | Bajo | |
| 0b | `docs/consultas-catalogo.sql`: el propietario corre Q0-Q12 en `salon_erp` y en la demo y pega el resultado | Escrito; **resultado pendiente** | Bajo | Propietario |
| 1 | Pruebas de caracterización | **Hecho** (`0005db3`): 21 pruebas en verde, `tests/Feature/Caracterizacion/CatalogoActualTest.php`. Ventas como `alvaro` | Medio | |
| 2 | `config/cuentas.php` y resolver `Cuentas::id()` con los códigos **actuales**. Refactor puro, por servicio | **Hecho** (`98b65fe`, `e0d15c7`, `e7eeeb5`, `519d41b`, `5cf501d`, `7632d8a`) | Medio | 1 verde |
| 3 | Prueba de coherencia claves ↔ catálogo y prueba "sin literales en `app/`" | **Hecho** (2026-12-19, `ba213e5` a `a20aa62`). Detalle abajo | Bajo | 2 |
| 4 | Clasificación por `tipo` en vez de prefijo (resultados, cierre, balance, panel, inventario del catálogo). Sin cambio de datos | **Pendiente** (fase B; espera la orden del propietario) | Medio | 1 y 2 verdes |
| 5 + 8 | Generador xlsx → `database/data/catalogo_oficial.json`, seeder desde el JSON, retiro de `CuentasComplementariasSeeder`, y cambio del config a los códigos oficiales. **Un solo despliegue.** Ajustar ~30 archivos de tests cambiando códigos, no montos | **Bloqueado** por el contador (preguntas 1-7) | Alto | 1-4; respuestas del contador |
| 6 | Comando de plan de migración (solo lectura) | **En pausa** (D4) | Bajo | |
| 7 | Migración reversible de datos por tabla puente | **En pausa** (D4). Se retoma si el salón llega a tener datos reales sin reinstalación | Muy alto | |
| 9 | Crear las cuentas sin equivalente según el contador | Pendiente | Medio | Respuestas del contador |
| 10 | Actualizar `AGENTS.md` y `CLAUDE.md` | Pendiente | Bajo | 5+8 |

### Paso 1: cómo correr la caracterización

Fija el comportamiento contable actual como (código, debe, haber) por asiento; los montos no se tocan nunca. En el despliegue 5+8 solo cambia la columna de código, mediante una tabla de mapeo. Cobertura: C1a/b (venta efectivo), C2a/b (tarjeta BAC y Lafise), C3a/b (crédito y cobro), C4a/b (USD con vuelto), C5a/b/c (compra con IVA y crédito), C6a/b/c (nómina con anulación), C7a/b (arqueo faltante y sobrante), C8a/b/c (cambio de divisas), T1 (totales del Estado de Resultados) y T2 (totales del balance y `3.99`).

Cómo correrlas (verificado 2026-12-19): PHP 8.3 de Laragon, desde PowerShell (la tubería de Bash se cuelga), `php vendor/phpunit/phpunit/phpunit --filter CatalogoActualTest` (~15 s).

Avisos:
- Las ventas se crean con rol `alvaro` (exento de la retención). `VentaPagosMixtosTest` y `VentaCicloVidaTest` venden como `recepcion` y esperan cobro inmediato, así que **probablemente están obsoletas**; no se reutilizan sin correrlas antes.
- C7 es la excepción esperada: si el contador confirma que el faltante va a `1.1.6` (activo), su resultado cambia por una decisión contable, no por el refactor (`CATALOGO-OFICIAL-MAPEO.md` §6).
- Los asientos pueden cambiar de número por `time()`; las pruebas comparan por contenido.

### Paso 3: resultado y pendientes

Verificado con la tanda de cierre (69 pruebas): solo fallan 3, las mismas del baseline (2 de `DashboardGerencialTest`, 1 de `NominaCorridaTest`). Las demás tandas por archivo se compararon por nombre contra el baseline sin fallos nuevos.

- **Regresiones del refactor corregidas** (pruebas con contenedor propio que no cargaban `config/cuentas.php`): 4 unitarias de nómina y pago a proveedores, `ConciliacionNominaTest`, `CashRefundBoundaryFlowTest` y `MirrorTest`. `ContabilidadService::cuentaId()` vuelve a pasar por `getCuentaIdByCodigo()` (caché por instancia y punto de sustitución de las pruebas).
- **Claves nuevas** en `config/cuentas.php` con sus códigos actuales: `banco_bac_usd` (1.1.2.3), `banco_lafise_usd` (1.1.2.4), `intereses_ingreso` (4.7), `utilidades_acumuladas` (3.2).
- **Excepciones a `SinLiteralesContablesTest`:** `PlantillaCuentasExport` (filas de ejemplo) y `3.99` en `PeriodoContableController` (línea calculada del balance; hallazgo FIN-06). Para el despliegue 5+8: decidir con el contador el código de la utilidad del ejercicio.
- **Pruebas aisladas** (`tests/Isolated`, fuera de `phpunit.xml`): PHP 8.3 de Laragon con un `php.ini` sin drivers PDO, `--no-configuration --bootstrap vendor/autoload.php` (ver `docs/AC_05B*.md`). Estado: `UnitInventoryTest` 32/32, `BoundaryTest` 36/36, `CashRefundBoundaryFlowTest` 22/22, `MirrorTest` 18/18, `TraditionalSessionTest` 1/1.
- **Sin resolver:** `tests/Isolated/H04F1c/CashRefundTest.php` falla con "F1c exige contexto de demostración acreditado"; no se verificó si ya fallaba en `e7f3e06`.

---

## Plan B: fase de seguridad (cinco hallazgos)

**Estado: S1-S5 hechos y commiteados, cada uno con prueba roja antes y verde después.** Las preguntas al propietario de S2-S5 ya se respondieron y los cambios están aplicados.

| # | Hallazgo | Commit |
|---|---|---|
| S1 | El login ignoraba `is_active` (SEG-02) | `f49c733` |
| S2 | `admin` podía escalar a `alvaro` (SEG-01) | `8b32e9b` |
| S3 | `/panel/api/datos` y `/panel/api/movimientos/{id}` solo exigían `auth`; ahora `role:alvaro,contador` (SEG-03) | `e3634d4` |
| S4 | Asistencia aceptaba cualquier `user_id`; opción B: recepción, admin y alvaro marcan a otros, el resto solo la propia, con `registrado_por` (SEG-04) | `7f6cd45` |
| S5 | PIN, contraseñas y cookies en los logs (CAJ-06, SEG-13) | `c1d4f59` |
| SEG-15 | Sesión abierta de un usuario dado de baja: `VerificarUsuarioActivo` en el grupo web | `84172a1` |

Resultado (2026-12-19):
- Las 5 pruebas nuevas pasan: `LoginUsuarioInactivoTest`, `EmpleadoEscaladaRolTest`, `PanelApiRolesTest`, `AsistenciaPropiaTest`, `LogsSinSecretosTest` + `LogSeguroTest`.
- Tanda de regresión (91 pruebas con la bandera): 36 errores y 2 fallos, todos preexistentes: `AccesoFinanzasContadorTest` (7), `DashboardGerencialTest` (1 de los 2 del baseline; el de KPIs ahora pasa), `AccountingAdministrationTest` y `BankBalanceIntegrityTest` (ModelNotFound de `Usuario` en fixtures).
- Migración `2026_12_19_000001_add_registrado_por_to_attendances`: aplicada y revertida/reaplicada en `salon_erp_test`, y **ya aplicada en `salon_erp`** (lote 2, verificado con `migrate:status` el 2026-12-19, solo lectura). Se aplicó por separado porque la migración 8 bloquea un `migrate` normal (ver la fase de entrega).

## Decisiones registradas

- **El cuadre del asiento manual pasó a centavos exactos, sin tolerancia (commit `4324f5e`, 2026-12-20).** Antes `AsientoManualController::store` aceptaba una diferencia de hasta 0.01 entre DEBE y HABER (`abs($totalDebe - $totalHaber) > 0.01`), contra la regla de `AGENTS.md` §3 (`validarCuadre()` compara centavos enteros, sin tolerancia). Ahora los importes deben tener a lo más dos decimales (`decimal:0,2`) y el cuadre compara enteros en centavos. **Prueba que lo cubre:** `tests/Feature/Permisos/AsientoManualBitacoraTest::test_un_descuadre_de_un_centavo_se_rechaza_en_la_validacion_sin_tolerancia` (DEBE 12.50 contra HABER 12.49: exige el error `lineas` y que no sea una excepción posterior) y, para los importes, `test_importes_con_mas_de_dos_decimales_se_rechazan`. **Comprobado (2026-12-20):** con el controlador anterior a `4324f5e` esas dos pruebas fallan (4 de 6 pasan) y con el actual pasan las 6; el controlador quedó restaurado. Límite: la tolerancia se comprobó en el asiento manual; no se revisó si otros escritores contables conservan una tolerancia propia.
- **Costo de inventario:** no se instrumentó un "cambio de costo" porque no existe edición directa; lo dicta el ledger (compras, mermas, apertura de kárdex, ya instrumentados). Se instrumentó el precio de venta.
- **Alta frente a cambio:** el alta de artículo, servicio o usuario se registra sin exigir motivo; un cambio de precio, rol, correo, sueldo, comisiones, contraseña o PIN sí lo exige; cambiar solo el nombre o el teléfono de un usuario se registra sin motivo. La baja de servicio y de usuario exige motivo.

## Decisiones pendientes del propietario

- **¿La baja de un servicio debe pedir el PIN de un autorizador** (como eliminar un producto)? Hoy exige motivo y deja rastro, sin PIN. Se activa en `config/bitacora.php` → `pin` y con `autorizarAccion` antes de la transacción.

La lista completa (18) está en `AUDITORIA-HALLAZGOS.md`. Las preguntas a Álvaro `[V-ALV]` y al contador `[V-CONT]` están en `REQUISITOS-Y-DECISIONES.md` §7. Las que afectan al trabajo inmediato:

- **Resueltas por el propietario el 2026-12-20 (D10-D14 en `REQUISITOS-Y-DECISIONES.md` §0):** recepción usa Caja Chica con el PIN de un autorizador en cada gasto, nunca el propio (D10); las citas se cancelan y reactivan por estado y no se borran, el estilista no crea citas (D11); el contador ve nómina, estructuras, corridas y colillas en solo lectura (D12) y conserva el conteo de citas en su dashboard, pero no factura citas (D13); el estilista no crea servicios (D14). Se implementan en **A10** (ver "Estado actual").
- **Qué ve Álvaro en su panel (§7, pregunta 5):** se plantea en el plan del bloque D (sección Movimientos del panel existente).
- **SEG-14** (500 en `EmpleadoController::update` sin expediente): bug funcional registrado, sin corregir por decisión del propietario. SEG-06 quedó corregido en A8.
- **Catálogo:** correr `docs/consultas-catalogo.sql` en `salon_erp` y en la demo (Q0-Q12) y pegar el resultado; llevar al contador las 15 preguntas de `CATALOGO-OFICIAL-MAPEO.md` §6, sobre todo la 1 y la 2 (duplicados del xlsx).

## Decisiones y tareas para la fase de entrega

Origen: análisis de las 11 migraciones pendientes en `salon_erp` (2026-12-19, solo lectura; `migrate:status` confirmó que `2026_11_14_000001` a `2026_12_04_000001` están pendientes).

1. **Una sola ruta de instalación reproducible.** Hoy hay dos caminos que no coinciden: `php artisan migrate` falla en la migración 8 (`2026_11_16_000003_create_bank_charge_refunds`), cuya guarda exige `salon_erp_test`, `salon_erp_tester@localhost`, MySQL 8.4.3 y entorno `testing`; y la demo se instaló con un instalador propio (`docs/DEMO_05_INSTALACION_ESQUEMA.md`, `docs/DEMO_05_R1_RECUPERACION.md`), con una copia de esa migración con la guarda adaptada. Decidir y documentar un único procedimiento, y comprobar si la tabla `migrations` de la demo registra esas instalaciones (no verificado).
2. **Código que solo corre en modo de prueba: habilitar, eliminar o aparcar.** El código de las 11 migraciones (inventario fraccionable V2, políticas contables y simulación de cargos bancarios, servicios compartidos, unidades, reembolso de efectivo, `/__pilot-demo/*`, `/contabilidad/politicas/ensayo*`) está detrás de puertas que solo abren en `testing` con `salon_erp_test`. Cuantificarlo con el subagente `auditor-contable` (clases, rutas, tablas, pruebas y líneas afectadas) antes de decidir. No se elimina nada sin confirmación.
3. **Migraciones nuevas con `--path` mientras la 8 siga pendiente.** `php artisan migrate` se detiene en la 8 y no llega a las posteriores. Hasta resolver el punto 1, cada migración nueva se aplica con `php artisan migrate --path=database/migrations/<archivo>.php` (así se aplicó `registrado_por`). La migración `2026_12_04_000001` no se puede revertir con artisan (su `down()` siempre lanza excepción).
4. **Migraciones de la fase D en la demo.** Las migraciones nuevas de la fase D (autorizadores por acción, bitácora) deben entrar también al procedimiento de instalación de la demo: el instalador en `salon-demo-202612\installer` no usa `php artisan migrate` (importa `salon_pilot_structure.sql` y verifica 93 tablas y 166 claves foráneas). Pasos para instalaciones nuevas y para equipos ya instalados: `docs/INSTALACION-DEMO-MIGRACIONES-D.md`. No se toca esa carpeta hasta decidir cómo construirlo desde el principal.
5. **Delegación de autorizadores.** Álvaro debe configurar la delegación de autorizadores (D8) antes del primer día de uso; el valor inicial es solo `alvaro`.
6. **Assets compilados.** `public/build` está en `.gitignore`: los assets compilados no se versionan y se regeneran con `npm run build`.

## No verificado

- El resultado de las consultas Q0-Q12 está pendiente (las corre el propietario).
- La alcanzabilidad de la rama de FIN-05 no se comprobó.
- El estado actual de la base de la demo: solo se conoce por los documentos de DEMO-05 (8-dic-2026); no se consultó.
- La causa de los 235 fallos del baseline y si `H04F1c/CashRefundTest` ya fallaba en `e7f3e06`.
- Fase A: la comparación contra el baseline ya se corrió el 2026-12-20, incluidas las clases `RefreshDatabase` y de concurrencia con la bandera (ver "Comparación de la fase A contra el baseline"). No se corrieron las demás clases `RefreshDatabase` de la suite (`VentaCicloVidaTest`, `NominaCorridaTest`, `DashboardGerencialTest`, `CadenaSuministroApTest`, `BancosMesaCambioTest`...): se revisaron por lectura y ninguna usa `contador` ni las rutas cuyo permiso cambió, pero no se ejecutaron tras los cambios.
- Fase A: no se verificó nada en navegador (menús, vistas de solo lectura, responsive).
- Fase A: las páginas que dan 500 en `salon_erp_test` (por ejemplo `/bancos`, por falta de la moneda NIO sembrada) solo se probaron en autorización (403 frente a no 403), no en contenido.
- Lista completa de lo no verificado de la auditoría: `AUDITORIA-HALLAZGOS.md`, sección "No verificado".

## Comparación de la fase A contra el baseline

Baseline medido el 2026-12-20 **antes de editar** (clases afectadas por la fase A). La columna "Después" se midió el 2026-12-20 al cerrar la fase A (commit `8461082` más la documentación de A9): ningún fallo nuevo frente al baseline; los cambios de conteo se explican abajo.

Sin bandera (`DatabaseTransactions`):

| Clase | Antes (baseline) | Después |
|---|---|---|
| `AgendaStateControlsTest` | 1/1 | 1/1 (el actor pasó de estilista a recepción: el estilista ya no ve los botones de estado; las 9 aserciones se conservan) |
| `AppointmentEditingTest` | 21/21 | 21/21 |
| `AsistenciaPropiaTest` | 11/11 | 10/10 (se retiró el caso `contador` del proveedor: ahora recibe 403 y lo cubre `ContadorSoloLecturaTest`) |
| `PanelApiRolesTest` | 7/7 | 7/7 |
| `EmpleadoEscaladaRolTest` | 8/8 | 8/8 |
| `HistoricalInventoryReturnTest` | 26/26 | 26/26 |
| `CatalogInventoryProtectionTest` | 21/21 | 21/21 |
| `ApiAgendaAccessReviewTest` | 8/8 | 11/11 (3 pruebas nuevas de rutas por rol: agenda y clientes) |
| `SaleCancellationEvidenceTest` | 8/11: 3 rojos (`test_paid_service_without_bom_needs_no_stock_return`, `test_credit_sale_has_applied_stock_without_payments`, `test_approved_sale_reverses_once_and_keeps_fractional_algorithm`) | 8/11, los mismos 3 rojos por nombre y mensaje ("Session is missing expected key [success]") |

Con bandera (`RefreshDatabase` o concurrencia):

| Clase | Antes (baseline) | Después |
|---|---|---|
| `ApiAgendaSecurityTest` | 8/8 | 8/8 (63 aserciones; se añadieron las de D2/D3 por rol) |
| `AgendaNavigationTest` | 4/4 | 4/4 (actor recepción; el estilista queda como asignado) |
| `AppointmentConcurrencyTest` | 2/2 | 2/2 (las peticiones las hace un usuario recepción; los estilistas siguen asignados) |
| `AppointmentEditingConcurrencyTest` | 3/3 | 3/3 (mismo cambio de actor) |
| `AdminClientesServiciosTest` | 9/12: 3 rojos de consumo/fórmula | 9/12, los mismos 3 rojos (`test_consumo_real_descuenta_inventario_exacto_y_revierte_exacto`, `test_sin_consumo_real_se_aplica_formula_estandar`, `test_insumo_ajeno_a_la_formula_es_rechazado`) |
| `AccesoFinanzasContadorTest` | 7/14: 1 fallo (`test_recepcion_mantiene_sus_rutas_de_caja`) y 6 errores `Attempt to read property "id" on null` en los tests del filtro de resultados | 7/14, los mismos: 1 fallo (`test_recepcion_mantiene_sus_rutas_de_caja`, Caja Chica `[V-ALV]`) y 6 errores `Attempt to read property "id" on null` en los 6 tests del filtro de resultados. `test_el_admin_accede_a_operaciones_y_bancos` y `test_el_contador_no_accede_a_operaciones_no_financieras` siguen verdes tras los cambios D1/D4 |

Regla de lectura: un rojo que ya estaba en el baseline no es regresión; uno nuevo sí. No se relaja ninguna aserción económica para igualar el baseline.

## Fase D: verificación y pendientes

**Verificación (2026-12-20, sin bandera, PHP 8.3, `salon_erp_test`):** `tests/Feature/Permisos` completa 254/254 y las pruebas nuevas de D (`BitacoraAccionTest`, `AutorizacionPorAccionTest`, `AutorizacionesPorRolTest`, `CajaAperturaCierreBitacoraTest`, `DescuentoManualTest`, `EliminarProductoTest`, `AsientoManualBitacoraTest`, `MermaAperturaBitacoraTest`, `AprobacionBitacoraTest`, `BitacoraPanelPorRolTest`) en verde. `CatalogoActualTest` (21), `AccountIntegrityTest`, `CadenaSuministroApTest` (apertura), `InventoryUnitIntegrityTest` y `FractionalInventoryV2Test` sin fallos nuevos. Las pruebas que mandaban un descuento explícito, un cierre con diferencia, un asiento manual, una reversión o una apertura de kárdex ganaron **datos de entrada** (motivo y, donde aplica, PIN); ninguna aserción económica cambió. Las pruebas de `tests/Unit/FacturacionCitaPaymentsTest` y `PrestacionCompartidaTest` (con contenedor simulado y sin usuarios) declaran el descuento ya autorizado con el atributo de request `descuento_autorizacion`; la autorización real se prueba en `DescuentoManualTest`.

**Tanda con bandera (2026-12-20, autorizada por el propietario; bandera devuelta a `0`):** `DashboardGerencialTest`, `AdminClientesServiciosTest`, `VentaCicloVidaTest`, `VentaPagosMixtosTest`, `ContabilidadVistasTest` y `AccesoFinanzasContadorTest`: 53 pruebas, 29 pasan y 24 fallan, **las 24 ya están en el baseline por nombre** (ninguna nueva). `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` pasa. La venta con descuento de `DashboardGerencialTest` atraviesa la puerta de PIN y motivo; esa prueba sigue fallando solo en el baseline (espera `pagada` y la venta de recepción queda `pendiente_aprobacion`).

**Migraciones de D en `salon_erp` (2026-12-20, autorizado):** aplicadas `2026_12_21_000001` y `000002` con `--path`; las 11 migraciones en análisis (`2026_11_14_000001` a `2026_12_04_000001`) siguen `Pending`.

**Verificación del segundo bloque de D (2026-12-20, sin bandera, PHP 8.3, `salon_erp_test`):** `tests/Feature/Permisos` completa **299/299** (incluye las pruebas nuevas `PeriodoCierreBitacoraTest`, `PrecioInventarioBitacoraTest`, `ServicioBitacoraTest`, `UsuarioBitacoraTest`, `AprobacionCompraBitacoraTest`, `BitacoraCoberturaRutasTest` y las 3 de cierre prospectivo en `CajaAperturaCierreBitacoraTest`) tras ajustar una aserción de `BitacoraPanelPorRolTest` (catálogo de 15 a 22 acciones, intencional). Tanda relacionada de 237 pruebas en verde: `CatalogoActualTest`, `BitacoraAccionTest`, `AutorizacionPorAccionTest`, `EmpleadoEscaladaRolTest`, `LogsSinSecretosTest`, `LogSeguroTest`, `PanelApiRolesTest`, `AsistenciaPropiaTest`, `CatalogInventoryProtectionTest`, `FractionalInventoryV2Test`, `AccountIntegrityTest`, `HistoricalInventoryReturnTest`, `AppointmentEditingTest`, `ApiAgendaAccessReviewTest`, `RetencionVentasPorRolTest`. **Cada prueba nueva se comprobó en rojo contra el controlador anterior** (con el código anterior pasaban: cierre de período 0 de 4, precios de inventario 1 de 5, servicios y fórmulas 1 de 12, usuarios 1 de 10, y la prueba de bitácora del cierre prospectivo daba error; la de cobertura falla al quitar una ruta de la lista y al apuntarla a una acción que su controlador no registra; las pruebas de `AprobacionCompraBitacoraTest` cubren una acción que antes no tenía ninguna y no se compararon contra código anterior porque la acción ya estaba instrumentada). Las pruebas existentes que cambian un precio, un rol, una contraseña, un PIN o dan de baja ganaron el **motivo como dato de entrada** (`CatalogInventoryProtectionTest`, `FractionalInventoryV2Test`, `EmpleadoEscaladaRolTest`, `AccountIntegrityTest`); ninguna aserción económica cambió.

**No se pudo verificar (segundo bloque):**
- `FiscalClosingSignsTest` y `AccountingReportCharacterizationTest` (38 pruebas) **ya fallaban antes de tocar nada** (`No query results for model [App\Models\Usuario]`, el defecto de fixtures del baseline). Se les agregó el motivo en `setUp()` (`request()->merge(['motivo' => ...])`) porque el cierre ahora lo exige, pero **no se pueden ejecutar**: ese cambio y el cierre que prueban quedan sin verificar por esas clases. El cierre sí lo cubre `AccountIntegrityTest::test_close_keeps_results_and_rejects_new_entries_in_closed_period` y `PeriodoCierreBitacoraTest`.
- El cierre de caja con fondo prospectivo se probó con un escritor de fondos sustituido (`CashRefundFunds` simulado): el real exige el contexto de demostración del laboratorio. La rama del controlador se ejercita; el contexto real no.
- Los avisos de motivo (`prompt()`) del cierre de período, de la edición de precios de inventario y servicios, de la baja de servicio, y del cambio y baja de usuarios **no se probaron en navegador**: solo se probaron los endpoints. Hay que comprobar en pantalla que el aviso aparece y que cancelar no envía nada.
- Las clases `RefreshDatabase` que tocan estas rutas (por ejemplo `AdminClientesServiciosTest`, `AppointmentServicesTest`) no se corrieron (bandera en `0`).
- `BitacoraCoberturaRutasTest` comprueba por archivo de controlador que la acción se mencione y use `BitacoraService`; no prueba que cada ruta ejecute su registro (lo hacen las pruebas por acción).

**No se pudo verificar (primer bloque):**
- `AppointmentEditingConcurrencyTest` falla igual sin los cambios de D (workers de concurrencia; no está en el baseline, causa no investigada). `SaleCancellationEvidenceTest` (3) y `InventoryUnitIntegrityTest::test_sale_reversal_keeps_quantities_and_latest_lot_policy` ya fallaban en el baseline.
- Nada se probó en navegador: modal de PIN del POS (campo de motivo y PIN), pestaña Bitácora del panel (solo se comprobó que la vista compila, que el JS en línea tiene sintaxis válida y que el servidor la renderiza), formularios de motivo en asientos, kárdex e inventario, y el responsive.

**Pendientes:**
1. Las migraciones `2026_12_21_000001` y `000002` están aplicadas en `salon_erp_test` y en `salon_erp`. **Documentado** cómo entran a la instalación de la demo, sin tocar el instalador: `docs/INSTALACION-DEMO-MIGRACIONES-D.md` (hallazgo clave: el `.exe` importa un volcado fijo de 93 tablas y 166 claves foráneas con hash esperado; hay que regenerarlo con las dos tablas nuevas y actualizar esas tres constantes). Falta decidir cómo construir el instalador desde el principal.
2. Álvaro configura la delegación en `/autorizaciones` antes del primer día de uso; hoy no hay delegados y solo él autoriza.
3. ~~No instrumentadas: cierre de caja con fondo prospectivo, cierre de período, cambio de precios y de usuarios/roles y `ServicioController::destroy`.~~ **Hecho en el segundo bloque de D** (ver "Fase D completada"). La baja de servicio quedó con motivo y sin PIN (decisión pendiente).
4. Alertas por anulaciones o faltantes fuera de lo normal (no pedidas en esta entrega).

### Bitácora: huecos pendientes

`BitacoraCoberturaRutasTest` clasifica las 63 rutas de escritura de contabilidad, inventario, caja, nómina y usuarios: 28 instrumentadas, 19 exceptuadas porque el propio documento guarda al actor o no tienen efecto, y **16 huecos** (tipo `pendiente`) sin rastro. Detalle y justificación de cada una en `docs/BITACORA-ACCIONES.md` y en el archivo de la prueba. Los más relevantes: cambios del catálogo de cuentas (se instrumentan en la fase de catálogo), anulación de corrida de nómina (guarda el motivo pero no quién anuló), tasa oficial de cambio, reversión de adelantos, conciliación bancaria, proveedores y estructuras salariales. La ruta `POST /portal/perfil/password` apunta a un método que **no existe** (`PortalColaboradorController::updatePassword`) y daría 500. La prueba cuenta los pendientes (16): si baja o sube, hay que actualizar la lista y este texto.

## Estado de commits

| Commit | Contenido |
|---|---|
| `cbc5d12` | Paso 0: `docs/CATALOGO-OFICIAL-MAPEO.md` |
| `0005db3` | Paso 1: pruebas de caracterización |
| `e7f3e06` | Plan, hallazgos, consultas de catálogo y catálogo oficial |
| `98b65fe`, `e0d15c7`, `e7eeeb5`, `519d41b`, `5cf501d`, `7632d8a` | Paso 2 completo |
| `a9bcd57` | `CLAUDE.md` y subagentes |
| `ba213e5` a `a20aa62`, `87d7a9e` | Paso 3 completo y su documentación |
| `f49c733`, `8b32e9b`, `e3634d4`, `c1d4f59`, `7f6cd45`, `84172a1` | Plan B: S1-S5 y SEG-15 |
| `ef380eb`, `fb07e78`, `e3713bc`, `4d03775` | Documentación de la fase de seguridad, caja chica, migraciones y fase de entrega |
| `ba4bd73` | Fase A, A1: docs de decisiones D1-D9 y regla de oro de `admin` |
| `d265119` | A1b: confirmaciones del propietario (eliminar productos, contador y RRHH, borrar citas) |
| `1784fde` | A2: retiros del propietario solo `alvaro` y `contador` (D1) |
| `47183a3` | A2b: `AccesoFinanzasContadorTest` ya no espera que `admin` abra `/retiros` |
| `23b5fa1` | A3: agenda por rol; lectura para estilista, sin acceso para contador (D2) |
| `c0d0368` | A4: clientes por rol; recepción solo contacto, borrar solo `admin` y `alvaro` (D3) |
| `89428cf` | A5: contador solo lectura en nómina e inventario, sin RRHH ni asistencia (D4) |
| `6c9c797` | A6: anular venta solo `admin` y `recepcion`; caracterización de la retención (D5, D6) |
| `9be0673` | A7: menú coherente con las rutas; logo de `admin` a `/bancos` y de `estilista` a `/agenda`; textos de PIN "solo Álvaro" |
| `8461082` | A8: `POST /asistencia/salida` con la regla de actor de S4 (SEG-06) |
| `7228680`, `942d3e1` | A9 y A9b: documentación de cierre de la fase A (matriz vigente, observaciones y baseline) |
| `4d0c4a7` | Docs: decisiones D10-D14 del propietario |
| `1e6d62a` | A10: caja chica para recepción con PIN de autorizador en cada gasto (D10); se retira la excepción de `MenuCoherenteConRutasTest` |
| `7e67133` | A10: el contador no factura citas (D13) |
| `685893b` | A10: salida no posterior a la entrada responde 422 |
| `9fa2094` | A10: se retira `DELETE /api/appointments/{id}` (D11) |
| `6686d5f` | A10: documentación (matriz vigente en `AGENTS.md`, reglas y plan) |
| `b2536a5` | D1: tabla `bitacora_acciones` inmutable, modelo, `BitacoraService` y catálogo de 15 acciones |
| `f9446e4`, `78e10f8` | D2: delegados por acción, política de PIN en `config/bitacora.php` y `autorizarAccion` con `pin_fallido` |
| `1eaaafb` | D2: pantalla `/autorizaciones` (solo `alvaro`) |
| `496a937`, `e41dc6e`, `afa8766` | D3: gasto de caja chica, apertura de caja (PIN de autorizador, también Álvaro) y cierre con diferencia (motivo) |
| `ec54a92`, `92bade5`, `eea64b9`, `49c2575` | D3: anular venta, eliminar producto (PIN, motivo, bloqueo con historial), descuento manual (motivo + PIN, Álvaro exento del PIN) |
| `23a5f78`, `4324f5e` | D3: asiento manual y reversión con motivo y bitácora; cuadre en centavos exactos sin tolerancia de 0.01 |
| `07c46ad`, `f11849a`, `c9d0e36` | D3: mermas y apertura de kárdex, aprobaciones de ventas y compras, cambio de estado de citas |
| `a4ca1e5` | D5: se retira `autorizarPin` legado; textos del modal y botones |
| `31906d1`, `1e86736` | D4: `GET /panel/api/bitacora` (contador solo lo contable, en servidor) y pestaña «Bitácora» en el panel |
| `aeab018`, `6ee000b` | D5: documentación de la fase D y de las migraciones aplicadas |
| `13bcc2a` | D6: cierre de período con motivo y bitácora (`periodo.cierre`) |
| `cfb7ae1` | D6: cierre de caja con fondo prospectivo registra en la bitácora |
| `8012d1c` | D6: precio de artículo, alta y cambio con motivo (`inventario.precio`); agrega al catálogo las acciones de servicios y usuarios |
| `196c726` | D6: precio de servicio y variantes, baja de servicio con motivo y fórmulas (`servicio.*`) |
| `2bcd802` | D6: alta, cambio y baja de usuarios; rol, sueldo, contraseña y PIN con motivo y sin guardar secretos (`usuario.*`) |
| `8c69275` | D6: prueba de `aprobacion.compra` (la única acción del catálogo sin prueba) |
| `7effcf0` | D6: `BitacoraCoberturaRutasTest` (63 rutas de escritura) |
| `7bb8a1e` | D6: `docs/BITACORA-ACCIONES.md`, regla de cobertura en `AGENTS.md` y aserción del panel (15 a 22 acciones) |
| `1e7b979` | D6: `docs/INSTALACION-DEMO-MIGRACIONES-D.md` |
| (este commit) | D6: `PLAN-ACTIVO.md` (decisión del cuadre en centavos, huecos y verificación) |

**Verificación de A10 (2026-12-20, sin bandera):** `tests/Feature/Permisos` completa 184/184; `CatalogoActualTest`, `LogsSinSecretosTest`, `LogSeguroTest`, `AsistenciaPropiaTest`, `PanelApiRolesTest`, `EmpleadoEscaladaRolTest` y `RetencionVentasPorRolTest` 70/70; `ApiAgendaAccessReviewTest`, `AgendaStateControlsTest` y `AppointmentEditingTest` en verde. Las pruebas nuevas de caja chica y de facturar citas se comprobaron en rojo contra el código anterior. **No se corrió** `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` (clase `RefreshDatabase`: requiere la bandera, pendiente de autorización del propietario); su aserción (200 en `/caja-chica`) no se relajó y la ruta ya la permite, lo cubre `CajaChicaPorRolTest`.
