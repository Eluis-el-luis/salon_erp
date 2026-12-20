# Plan activo

Fecha: 2026-12-19. Rama `auditoria`. Este archivo es el punto de reanudación entre conversaciones: qué está hecho, qué sigue y qué falta decidir. Los detalles viven en los documentos enlazados.

Documentos relacionados:
- `docs/AUDITORIA-HALLAZGOS.md`: hallazgos, 18 decisiones pendientes y lo no verificado.
- `docs/CATALOGO-OFICIAL-MAPEO.md`: mapeo código actual → oficial y decisiones del catálogo.
- `docs/consultas-catalogo.sql`: consultas de solo lectura para las bases.
- `docs/BASELINE-FALLOS-e7f3e06.txt`: fallos de la suite antes del refactor (referencia para comparar).

## Estado actual y siguiente paso

- **Hecho:** Plan A pasos 0-3 (mapeo, caracterización, refactor `Cuentas`, pruebas de coherencia) y Plan B completo (S1-S5 más SEG-15). Último commit de código: `84172a1`.
- **Siguiente paso técnico:** Plan A paso 4, clasificación por `tipo` en vez de prefijo (resultados, cierre, balance, panel, inventario del catálogo), sin cambio de datos. No depende del contador. Antes de empezar, correr la caracterización (21 pruebas, ver abajo) para confirmar que sigue en verde.
- **Esperando al propietario o al contador:** pasos 5+8 y 9 del Plan A (preguntas 1-7 del contador), las consultas Q0-Q12, las decisiones de la sección "Decisiones pendientes" y las de la fase de entrega.
- **Sin resolver, preexistente:** 235 fallos en el baseline (mayoría `ModelNotFoundException [App\Models\Usuario]` por fixtures sin usuario sembrado en `salon_erp_test`); no se investigaron.

## Reglas de ejecución

- Un commit por tema. Sin push ni merge sin pedirlo.
- Reglas financieras, inventario y nómina: prueba antes y después. No se relaja una aserción para que un test pase.
- Las pruebas corren **solo** contra `salon_erp_test`, con el PHP 8.3 de Laragon, sin `composer test`, sin `--parallel` y con `--filter`. Requieren MySQL iniciado.
- `SALON_TEST_DB_RESET_ALLOWED` está hoy en `0` en `.env.testing`. Solo las pruebas con `RefreshDatabase` lo exigen (reconstruyen el esquema, ~11 min). Las de `DatabaseTransactions` (la caracterización, por ejemplo) no lo necesitan mientras `salon_erp_test` ya esté migrada. Cada uso del flag se pide al propietario, se pone en `1` solo durante la tanda y se devuelve a `0` siempre, incluso si algo falla.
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
| 4 | Clasificación por `tipo` en vez de prefijo (resultados, cierre, balance, panel, inventario del catálogo). Sin cambio de datos | **Pendiente** (siguiente) | Medio | 1 y 2 verdes |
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

## Decisiones pendientes del propietario

La lista completa (18) está en `AUDITORIA-HALLAZGOS.md`. Las que afectan al trabajo inmediato:

- **Caja chica y recepción** (investigado 2026-12-19, sin cambios): `/caja-chica` y `/caja-chica/gasto` están en `role:admin,contador,alvaro` desde `f4f0f92` (2026-11-08), igual que en la demo instalada. El menú (`layouts/app.blade.php:84`) aún lista "Caja Chica" para `recepcion` (recibe 403) y no para `alvaro`; `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` y la matriz de AGENTS.md §6.3 esperan acceso de recepción. Consultar a Álvaro: (A) es política → corregir menú, prueba y matriz; (B) fue un error → devolver recepción a la ruta. **No se toca nada hasta su respuesta.**
- **SEG-06** (`/asistencia/salida` sin ruta) y **SEG-14** (500 en `EmpleadoController::update` sin expediente): bugs funcionales registrados, sin corregir por decisión del propietario.
- **Catálogo:** correr `docs/consultas-catalogo.sql` en `salon_erp` y en la demo (Q0-Q12) y pegar el resultado; llevar al contador las 15 preguntas de `CATALOGO-OFICIAL-MAPEO.md` §6, sobre todo la 1 y la 2 (duplicados del xlsx).

## Decisiones y tareas para la fase de entrega

Origen: análisis de las 11 migraciones pendientes en `salon_erp` (2026-12-19, solo lectura; `migrate:status` confirmó que `2026_11_14_000001` a `2026_12_04_000001` están pendientes).

1. **Una sola ruta de instalación reproducible.** Hoy hay dos caminos que no coinciden: `php artisan migrate` falla en la migración 8 (`2026_11_16_000003_create_bank_charge_refunds`), cuya guarda exige `salon_erp_test`, `salon_erp_tester@localhost`, MySQL 8.4.3 y entorno `testing`; y la demo se instaló con un instalador propio (`docs/DEMO_05_INSTALACION_ESQUEMA.md`, `docs/DEMO_05_R1_RECUPERACION.md`), con una copia de esa migración con la guarda adaptada. Decidir y documentar un único procedimiento, y comprobar si la tabla `migrations` de la demo registra esas instalaciones (no verificado).
2. **Código que solo corre en modo de prueba: habilitar, eliminar o aparcar.** El código de las 11 migraciones (inventario fraccionable V2, políticas contables y simulación de cargos bancarios, servicios compartidos, unidades, reembolso de efectivo, `/__pilot-demo/*`, `/contabilidad/politicas/ensayo*`) está detrás de puertas que solo abren en `testing` con `salon_erp_test`. Cuantificarlo con el subagente `auditor-contable` (clases, rutas, tablas, pruebas y líneas afectadas) antes de decidir. No se elimina nada sin confirmación.
3. **Migraciones nuevas con `--path` mientras la 8 siga pendiente.** `php artisan migrate` se detiene en la 8 y no llega a las posteriores. Hasta resolver el punto 1, cada migración nueva se aplica con `php artisan migrate --path=database/migrations/<archivo>.php` (así se aplicó `registrado_por`). La migración `2026_12_04_000001` no se puede revertir con artisan (su `down()` siempre lanza excepción).

## No verificado

- El resultado de las consultas Q0-Q12 está pendiente (las corre el propietario).
- La alcanzabilidad de la rama de FIN-05 no se comprobó.
- El estado actual de la base de la demo: solo se conoce por los documentos de DEMO-05 (8-dic-2026); no se consultó.
- La causa de los 235 fallos del baseline y si `H04F1c/CashRefundTest` ya fallaba en `e7f3e06`.
- Lista completa de lo no verificado de la auditoría: `AUDITORIA-HALLAZGOS.md`, sección "No verificado".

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
