# Plan activo

Fecha: 2026-12-19. Rama `auditoria`. Este archivo es el punto de reanudación entre conversaciones: qué está decidido, qué está en pausa y qué falta autorizar. Los detalles viven en los documentos enlazados.

Documentos relacionados:
- `docs/AUDITORIA-HALLAZGOS.md`: hallazgos, decisiones pendientes y lo no verificado.
- `docs/CATALOGO-OFICIAL-MAPEO.md`: mapeo código actual → oficial y decisiones del catálogo.
- `docs/consultas-catalogo.sql`: consultas de solo lectura para las bases.

## Reglas de ejecución (válidas para los dos planes)

- Un commit por tema. Sin push ni merge sin pedirlo.
- Reglas financieras, inventario y nómina: prueba antes y después. No se relaja una aserción para que un test pase.
- Las pruebas corren **solo** contra `salon_erp_test`, con el PHP 8.3 de Laragon, sin `composer test`, sin `--parallel` y con `--filter`. Requieren `SALON_TEST_DB_RESET_ALLOWED=1` temporal en `.env.testing` (volver a `0` siempre, incluso si algo falla) y MySQL iniciado. **Todavía no está autorizado.**
- No se ejecutan `tests/Support/isolation-snapshot.php` ni `development-rebuild*.php` (usan `root` sobre `salon_erp`).
- No se tocan la demo, los respaldos ni las demás carpetas de `E:\`.

---

## Plan A: alineación al catálogo oficial

**Decisiones registradas** (detalle en `CATALOGO-OFICIAL-MAPEO.md` §1): el xlsx del contador manda (D1); `salon_erp` es solo desarrollo (D2); las consultas las corre el propietario (D3); la migración de datos está **en pausa** porque el salón recibirá una reinstalación (D4); los pasos 5 y 8 se despliegan **juntos** (D5); caracterización antes del refactor (D6); FIN-05 registrado (D7).

| # | Paso | Estado | Riesgo | Depende de |
|---|---|---|---|---|
| 0 | Mapeo y decisiones en `docs/CATALOGO-OFICIAL-MAPEO.md` | **Hecho** (`cbc5d12`) | Bajo | |
| 0b | `docs/consultas-catalogo.sql` | Escrito. El propietario corre las consultas y pega el resultado (Q0-Q12) en `salon_erp` y en la demo | Bajo | Propietario |
| 1 | **Pruebas de caracterización** (ver abajo) | **Hecho** (`0005db3`): 21 pruebas en verde, `tests/Feature/Caracterizacion/CatalogoActualTest.php`. Ventas como `alvaro` | Medio | |
| 2 | `config/cuentas.php` y resolver `Cuentas::id()` con los códigos **actuales**. Refactor puro, en sub-commits por servicio: ventas y pagos; compras e inventario; nómina y propinas; bancos, caja, retiros y cierre; panel y fondos | **Hecho** (`98b65fe`, `e0d15c7`, `e7eeeb5`, `519d41b`, `5cf501d`, `7632d8a`) | Medio | 1 verde |
| 3 | Prueba de coherencia claves ↔ catálogo y prueba "sin literales en `app/`" | **Hecho** (2026-12-19). `CuentasConfigCoherenciaTest`, `ClavesCuentasUsadasTest` (claves usadas ⊆ config; también `->cuentaId`) y `SinLiteralesContablesTest` en verde. Detalle abajo | Bajo | 2 |
| 4 | Clasificación por `tipo` en vez de prefijo (resultados, cierre, balance, panel, inventario del catálogo). Sin cambio de datos | Pendiente | Medio | 1 y 2 verdes |
| 5 + 8 | Generador xlsx → `database/data/catalogo_oficial.json`, seeder desde el JSON, retiro de `CuentasComplementariasSeeder`, y cambio del config a los códigos oficiales. **Un solo despliegue.** Ajustar ~30 archivos de tests cambiando códigos, no montos | **Bloqueado** por el contador (preguntas 1-7) | Alto | 1-4; respuestas del contador |
| 6 | Comando de plan de migración (solo lectura) | **En pausa** (D4) | Bajo | |
| 7 | Migración reversible de datos por tabla puente | **En pausa** (D4). Se retoma si el salón llega a tener datos reales sin reinstalación | Muy alto | |
| 9 | Crear las cuentas sin equivalente según el contador | Pendiente | Medio | Respuestas del contador |
| 10 | Actualizar `AGENTS.md` y `CLAUDE.md` | Pendiente | Bajo | 5+8 |

### Paso 3: resultado y lo que dejó pendiente

Verificado con la tanda de cierre (69 pruebas): solo fallan 3, las mismas que en `docs/BASELINE-FALLOS-e7f3e06.txt` (2 de `DashboardGerencialTest`, 1 de `NominaCorridaTest`). Las demás tandas por archivo se compararon por nombre contra ese baseline y no hubo fallos nuevos.

- **Regresiones del refactor de `Cuentas` corregidas** (pruebas con contenedor propio que no cargaban `config/cuentas.php`): 4 unitarias de nómina y pago a proveedores, `ConciliacionNominaTest`, `CashRefundBoundaryFlowTest` y `MirrorTest`. Además, `ContabilidadService::cuentaId()` vuelve a pasar por `getCuentaIdByCodigo()` (caché por instancia y punto de sustitución de las pruebas).
- **Claves nuevas** en `config/cuentas.php` con sus códigos actuales: `banco_bac_usd` (1.1.2.3), `banco_lafise_usd` (1.1.2.4), `intereses_ingreso` (4.7), `utilidades_acumuladas` (3.2).
- **Excepciones a `SinLiteralesContablesTest`:** `PlantillaCuentasExport` (filas de ejemplo) y `3.99` en `PeriodoContableController` (línea calculada del balance; hallazgo FIN-06). **Para el despliegue 5+8:** decidir con el contador el código de la utilidad del ejercicio.
- **Pruebas aisladas** (`tests/Isolated`, fuera de `phpunit.xml`): se corren con PHP 8.3 de Laragon y un `php.ini` sin drivers PDO, `--no-configuration --bootstrap vendor/autoload.php` (ver `docs/AC_05B*.md`; `disable_classes=PDO` no sirve porque quita `PDO::getAvailableDrivers()`). Estado: `UnitInventoryTest` 32/32, `BoundaryTest` 36/36, `CashRefundBoundaryFlowTest` 22/22, `MirrorTest` 18/18, `TraditionalSessionTest` 1/1.
- **Sin resolver:** `tests/Isolated/H04F1c/CashRefundTest.php` falla con "F1c exige contexto de demostración acreditado". No se verificó si ya fallaba en e7f3e06.
- **Sin corregir (preexistente):** el baseline tiene 235 fallos en e7f3e06, la mayoría `ModelNotFoundException [App\Models\Usuario]` por fixtures sin usuario sembrado en `salon_erp_test`. No se investigó.

### Paso 1: pruebas de caracterización (decisión D6)

Objetivo: fijar el comportamiento contable actual para que el refactor lo deje **idéntico**. Cada prueba registra las líneas del asiento como (código, debe, haber). Los montos no se tocan nunca; solo cambiará la columna de código en el despliegue 5+8, mediante una tabla de mapeo, no editando montos.

| # | Flujo | Qué fija |
|---|---|---|
| C1 | Venta en efectivo NIO | `ING-*` (1.1.1 / 4.1 / 4.4 / 4.5), `CST-*`, `CMV-*` |
| C2 | Venta con tarjeta BAC y con Lafise | Cuenta de banco por método |
| C3 | Venta a crédito y su cobro | `ING-*` contra 1.1.3 y `COB-*` |
| C4 | Cobro en USD con vuelto | 1.1.1.2, vuelto NIO y USD, saldo físico de divisas |
| C5 | Compra de inventario (con IVA y a crédito) | `COM-*`: 1.1.4/1.1.5, 1.1.7, 2.1.1 |
| C6 | Nómina con anulación | `NOM-*` y `REV-NOM-*` (6.7, 5.3, 2.1.6, 1.1.6, 2.1.5, 1.1.1.3) |
| C7 | Arqueo con faltante | 7.4 contra 1.1.1 |
| C8 | Cambio de divisas | 4.6 / 7.5 y costo promedio |
| T1 | Totales del Estado de Resultados | Ingresos, costos, gastos, otros y utilidad, por mes |
| T2 | Totales del balance | Activo, pasivo, patrimonio y la utilidad del ejercicio (`3.99`) |

Cómo correrlas (verificado 2026-12-19): PHP 8.3 de Laragon, desde PowerShell (la tubería de Bash se cuelga), `php vendor/phpunit/phpunit/phpunit --filter CatalogoActualTest`. Usan `DatabaseTransactions` y no necesitan `SALON_TEST_DB_RESET_ALLOWED=1` mientras `salon_erp_test` ya esté migrada (~15 s). Solo `RefreshDatabase` exige el flag y tarda ~11 min por la reconstrucción del esquema. Cobertura: C1a/b, C2a/b, C3a/b, C4a/b, C5a/b/c, C6a/b/c, C7a/b (faltante y sobrante), C8a/b/c, T1 y T2. Los montos están calculados a mano; el único ajuste tras la primera corrida fue la tasa de la línea de vuelto NIO en C4a (hereda 36.50), campo del libro de pagos y no del asiento. Para el despliegue 5+8, la columna de código es lo único que debe cambiar.

Condiciones y avisos:
- Hay que decidir cómo se crean las ventas: con rol `alvaro` (exento de la retención) o pasando por la aprobación. `VentaPagosMixtosTest` y `VentaCicloVidaTest` venden como `recepcion` y esperan cobro inmediato, así que **probablemente están obsoletas**; no se reutilizan sin correrlas antes.
- C7 es la excepción esperada: si el contador confirma que el faltante va a `1.1.6` (activo), su resultado cambia por una decisión contable, no por el refactor (`CATALOGO-OFICIAL-MAPEO.md` §6).
- Los asientos pueden cambiar de número por `time()`; las pruebas comparan por contenido, no por `numero_asiento`.

### Fase de catálogo: lo que necesito del propietario

1. Correr `docs/consultas-catalogo.sql` en `salon_erp` y en la demo, y pegar el resultado.
2. Llevar al contador las 15 preguntas de `CATALOGO-OFICIAL-MAPEO.md` §6, sobre todo la 1 y la 2 (duplicados del xlsx).
3. Autorizar el flag de pruebas para el paso 1.

---

## Plan B: fase de seguridad (cinco hallazgos)

**Estado: S1-S5 HECHOS y commiteados (`f49c733`, `8b32e9b`, `e3634d4`, `c1d4f59`, `7f6cd45`). Cada uno con prueba roja antes y verde después. Verificación de regresión: 91 pruebas de la tanda, todos los fallos ya estaban en el baseline de e7f3e06 (ver abajo).** Cada hallazgo es un commit con su prueba, que primero falla y luego pasa. El rojo se registra en la salida; la prueba y el arreglo van en el mismo commit.

Antes de empezar: commit de `docs/AUDITORIA-HALLAZGOS.md` (hoy sin versionar) y escribir las 5 pruebas, corriendo todas una vez para ver el rojo.

| # | Hallazgo | Cambio | Prueba nueva |
|---|---|---|---|
| S1 | El login ignora `is_active` (`AutenticacionController.php:36`) | `Auth::attempt($credentials + ['is_active' => true])`, mensaje genérico | `LoginUsuarioInactivoTest`: inactivo (roles `alvaro` y `estilista`) rechazado y activo entra |
| S2 | `admin` escala a `alvaro` (`EmpleadoController.php:19,40,130,174`) | Un no-`alvaro` no puede asignar el rol `alvaro` ni cambiar contraseña, PIN, estado o rol de un `alvaro`. `update()` usa campos explícitos en vez de `except('password')`; `is_active` sale del `update` | `EmpleadoEscaladaRolTest` |
| S3 | `/panel/api/datos` y `/panel/api/movimientos/{id}` solo exigen `auth` (`routes/web.php:92,94`) | `role:alvaro,contador` en esas dos rutas. `meta` queda igual | `PanelApiRolesTest`: 403 para `estilista`, `recepcion` y `admin`; 200 para `contador` y `alvaro`; 401 sin sesión. Hay que cambiar el actor en `DashboardGerencialTest` (usa `admin` y `recepcion`) |
| S4 | Asistencia acepta cualquier `user_id` (`AsistenciaController.php:66-87`) | `user_id` debe ser el del usuario autenticado, salvo `admin` y `alvaro` (403 y sin escritura). Opcional: mismo guardia en `salida()` | `AsistenciaPropiaTest` |
| S5 | `pin_supervisor` en logs (`CajaController.php:132,212`, `CajaChicaController.php:111`) | `$request->except(['pin_supervisor','password','password_confirmation','_token'])`. **Solo el argumento del log; no cambia lógica de caja** | `CajaLogsSinSecretosTest`, con `Log::spy()` |

Pendiente de respuesta del propietario (preguntas del plan):
- Autorizar el flag `SALON_TEST_DB_RESET_ALLOWED=1` temporal, y si se quiere respaldo previo de `salon_erp_test`.
- S2: ¿solo se bloquean contraseña, PIN, estado y rol de `alvaro`, o también otros campos como su correo?
- S3: aprobar el cambio de actor en las pruebas existentes del panel.
- S4: confirmar que recepción ya no marque asistencia de otros; si se incluye el guardia en `salida()` y el ajuste de la vista.
- S5: confirmar el alcance (solo `Log::error` de tres llamadas) y si se incluye `EmpleadoController::errorDetallado:317`, que sí registra `pin_seguridad`.

---

## Orden sugerido

1. El propietario corre las consultas y habla con el contador (no requiere al asistente).
2. Autorizar el flag de pruebas.
3. Plan B (seguridad), porque es acotado y no depende del contador.
4. Plan A, paso 1 (caracterización), luego los pasos 2-4.
5. Plan A, pasos 5+8, cuando el contador responda.

## Estado de commits

| Commit | Contenido | Estado |
|---|---|---|
| `cbc5d12` | Paso 0: `docs/CATALOGO-OFICIAL-MAPEO.md` | Hecho |
| `0005db3` | Paso 1: pruebas de caracterización | Hecho |
| `e7f3e06` | Plan, hallazgos, consultas de catálogo y catálogo oficial | Hecho |
| `98b65fe`, `e0d15c7`, `e7eeeb5`, `519d41b`, `5cf501d`, `7632d8a` | Paso 2 completo (ventas y pagos; compras; nómina, propinas y adelantos; arqueo, bancos, retiros, mermas y divisas; fondos; panel) | Hecho |
| `a9bcd57` | `CLAUDE.md` y subagentes | Hecho |
| `ba213e5` a `a20aa62` | Paso 3 completo: coherencia de claves, `SinLiteralesContablesTest`, migración de literales por archivo (Merma, AnulacionVenta, Banco, Periodo, ConciliacionNomina, UnitInventory) y arreglos de pruebas | Hecho |
| Pendientes | Pasos 4 y 9. Pasos 5+8 bloqueados por el contador. Pasos 6 y 7 en pausa | |

## No verificado

- No se corrió ninguna prueba ni consulta a bases de datos.
- El resultado de las consultas Q0-Q12 está pendiente.
- La alcanzabilidad de la rama de FIN-05 no se comprobó.

## Plan B: resultado (2026-12-19)

- Decisiones aplicadas: S4 opción B (recepción, admin y alvaro marcan a otros; el resto solo la propia; destino activo; `registrado_por`). S5 incluyó `errorDetallado` y un hallazgo nuevo (headers/cookies en el log de ventas, SEG-13).
- Migración `2026_12_19_000001_add_registrado_por_to_attendances`: aplicada y revertida/reaplicada en `salon_erp_test`. **Ya aplicada en `salon_erp`** (lote 2, verificado con `migrate:status` el 2026-12-19, solo lectura). Fue aplicada por separado: `salon_erp` tiene 11 migraciones pendientes (`2026_11_14_000001` a `2026_12_04_000001`) y `2026_11_16_000003_create_bank_charge_refunds` lanza excepción fuera de `salon_erp_test` (guarda de destino), así que un `migrate` normal se detiene ahí. Las migraciones nuevas posteriores deben aplicarse con `--path` hasta decidir qué hacer con esa guarda. Detalle del análisis: pendiente de decisión del propietario (aplicar solo las 10 sin guarda, o corregir la guarda con migración nueva).
- Tanda de regresión (91 pruebas con la bandera): 36 errores y 2 fallos, todos en `AccesoFinanzasContadorTest` (7), `DashboardGerencialTest` (1 de los 2 del baseline: el de KPIs ahora pasa), `AccountingAdministrationTest` y `BankBalanceIntegrityTest` (ModelNotFound de `Usuario` en fixtures). Ninguno es nuevo.
- Las 5 pruebas nuevas pasan: `LoginUsuarioInactivoTest`, `EmpleadoEscaladaRolTest`, `PanelApiRolesTest`, `AsistenciaPropiaTest`, `LogsSinSecretosTest` + `LogSeguroTest`.
- Observación: `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` falla (baseline) porque `/caja-chica` está en `role:admin,contador,alvaro` y recepción recibe 403. Decidir con el propietario si recepción debe entrar a caja chica o si la prueba está desactualizada.
- Pendientes nuevos: SEG-14, SEG-15, SEG-16; SEG-06 (`/asistencia/salida`) sigue abierto.

## Decisiones pendientes del propietario

- **Caja chica y recepción** (investigado 2026-12-19, sin cambios): `/caja-chica` y `/caja-chica/gasto` están en `role:admin,contador,alvaro` desde `f4f0f92` (2026-11-08), igual que en la demo instalada. El menú (`layouts/app.blade.php:84`) aún lista "Caja Chica" para `recepcion` (recibe 403) y no para `alvaro`; `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` y la matriz de AGENTS.md §6.3 esperan acceso de recepción. Hay que consultar a Álvaro: (A) es política → corregir menú, prueba y matriz; (B) fue un error → devolver recepción a la ruta. **No se toca nada hasta su respuesta.**
- **SEG-06** (`/asistencia/salida` sin ruta) y **SEG-14** (500 en `EmpleadoController::update` sin expediente): registrados como bugs funcionales, sin corregir por decisión del propietario.
- **SEG-15 corregido** (`84172a1`): `VerificarUsuarioActivo` en el grupo web.

## Decisiones y tareas para la fase de entrega

Origen: análisis de las 11 migraciones pendientes en `salon_erp` (2026-12-19, solo lectura; `migrate:status` confirmó que `2026_11_14_000001` a `2026_12_04_000001` están pendientes y que `2026_12_19_000001` ya está aplicada).

1. **Una sola ruta de instalación reproducible.** Hoy hay dos caminos que no coinciden: `php artisan migrate` falla en la migración 8 (`2026_11_16_000003_create_bank_charge_refunds`), cuya guarda exige `salon_erp_test`, `salon_erp_tester@localhost`, MySQL 8.4.3 y entorno `testing`; y la demo se instaló con un instalador propio (`docs/DEMO_05_INSTALACION_ESQUEMA.md`, `docs/DEMO_05_R1_RECUPERACION.md`), con una copia de esa migración con la guarda adaptada. Decidir y documentar un único procedimiento, y comprobar si la tabla `migrations` de la demo registra esas instalaciones (no verificado).
2. **Código que solo corre en modo de prueba: habilitar, eliminar o aparcar.** El código de las 11 migraciones (inventario fraccionable V2, políticas contables y simulación de cargos bancarios, servicios compartidos, unidades, reembolso de efectivo, `/__pilot-demo/*`, `/contabilidad/politicas/ensayo*`) está detrás de puertas que solo abren en `testing` con `salon_erp_test`. Cuantificarlo con el subagente `auditor-contable` (clases, rutas, tablas, pruebas y líneas afectadas) antes de decidir. No se elimina nada sin confirmación.
3. **Migraciones nuevas con `--path` mientras la 8 siga pendiente.** `php artisan migrate` se detiene en la 8 y no llega a las posteriores. Hasta resolver el punto 1, cada migración nueva se aplica con `php artisan migrate --path=database/migrations/<archivo>.php` (así se aplicó `registrado_por`). La migración `2026_12_04_000001` no se puede revertir con artisan (su `down()` siempre lanza excepción).
