# Historial del plan activo

**Qué es este archivo.** Copia **literal** de `docs/PLAN-ACTIVO.md` tal como estaba el 2026-12-23 en el commit `6b943b4` (417 líneas: fases A, B de seguridad y D de bitácora, bloque del 2026-12-22, arqueo, informe de las fases 1 a 4, fases 2, 3 y B del encargo del 2026-12-23 y la tabla «Estado de commits»). Se movió aquí en la fase D (c) para dejar `PLAN-ACTIVO.md` en menos de 120 líneas sin perder nada. **Es historia:** los «siguiente paso», «pendiente» y «no empezado» de abajo describen el momento en que se escribieron; lo vigente está en `PLAN-ACTIVO.md`. Lo que se agregue después va al final, en «Entradas posteriores».

---

# Plan activo (copia del 2026-12-23)

Fecha: 2026-12-22 (última actualización; el resto del texto es del 2026-12-20). Rama `auditoria`. Este archivo es el punto de reanudación entre conversaciones: qué está hecho, qué sigue y qué falta decidir. Los detalles viven en los documentos enlazados.

Documentos relacionados:
- `docs/AUDITORIA-HALLAZGOS.md`: hallazgos, 18 decisiones pendientes y lo no verificado.
- `docs/CATALOGO-OFICIAL-MAPEO.md`: mapeo código actual → oficial y decisiones del catálogo.
- `docs/consultas-catalogo.sql`: consultas de solo lectura para las bases.
- `docs/BASELINE-FALLOS-e7f3e06.txt`: fallos de la suite antes del refactor (referencia para comparar).
- `docs/REQUISITOS-Y-DECISIONES.md`: requisitos de negocio y decisiones D1-D9 (manda sobre `AGENTS.md` en roles, PIN y requisitos).
- `docs/BITACORA-ACCIONES.md`: las 41 acciones de la bitácora con su controlador y su prueba, la regla del 2026-12-22 (todo lo que mueve dinero o inventario deja fila) y los huecos pendientes.
- `docs/INSTALACION-DEMO-MIGRACIONES-D.md`: cómo entran las dos migraciones de la fase D en la instalación de la demo.

## Estado actual y siguiente paso

- **Hecho:** Plan A pasos 0-3 (mapeo, caracterización, refactor `Cuentas`, pruebas de coherencia), Plan B completo (S1-S5 más SEG-15) y la **fase A de permisos de rutas y menú** (A1 a A9, 2026-12-20; commits en "Estado de commits"). Último commit de código: `8461082` (A8, `POST /asistencia/salida`, SEG-06).
- **Plan por fases (decisión del 2026-12-20, detalle en `REQUISITOS-Y-DECISIONES.md` §0 y §6):** **A** permisos de rutas y menú (hecha); **B** = Plan A paso 4 (clasificar por `tipo` en vez de prefijo, sin cambio de datos); **C** = pasos 5+8 del catálogo, con plan aparte; **D** = PIN configurable por acción, lista de autorizadores, bitácora, PIN en descuentos y al eliminar productos (incluye el borrado y la cancelación de citas con bitácora).
- **A10 hecho (2026-12-20)**, con las decisiones D10-D14: `/caja-chica` y `/caja-chica/gasto` vuelven a recepción con PIN de supervisor en cada gasto (modo estricto) y sin reasignar el responsable; `POST /sales/bill-appointment` cerrado al contador; la salida no posterior a la entrada responde 422; se retira `DELETE /api/appointments/{id}` (las citas se cancelan y reactivan por estado). Commits en "Estado de commits".
- **Fase D implementada (2026-12-20, plan aprobado por el propietario):** PIN por acción con autorizadores delegables (`/autorizaciones`), bitácora inmutable y sección «Movimientos → Bitácora» en el panel. Acciones instrumentadas: anular venta, eliminar producto, descuento manual, apertura y cierre de caja, gasto de caja chica, aprobaciones de ventas y compras, asiento manual y su reversión, mermas, apertura de kárdex y cambio de estado de citas. Commits en "Estado de commits"; verificación y pendientes en "Fase D: verificación y pendientes". **Desviación del plan:** el catálogo y la política de PIN viven en `config/bitacora.php`, no en una tabla `acciones_autorizacion` con seeder.
- **Fase D completada (2026-12-20, segundo bloque):** además de lo anterior quedan instrumentados el cierre de período (`periodo.cierre`), el cierre de caja con fondo prospectivo, el precio de artículos y de servicios y variantes (`inventario.precio`, `servicio.precio`), la baja de servicio (`servicio.eliminar`), las fórmulas (`servicio.formula`) y el alta, cambio y baja de usuarios con rol, sueldo, contraseña y PIN sin guardar los secretos (`usuario.*`). Catálogo: **22 acciones**. Tabla con controlador y prueba: `docs/BITACORA-ACCIONES.md`. `BitacoraCoberturaRutasTest` recorre las 63 rutas de escritura de contabilidad, inventario, caja, nómina y usuarios y deja a la vista **16 huecos pendientes** (sección "Bitácora: huecos pendientes"). Guía para las dos migraciones en la demo: `docs/INSTALACION-DEMO-MIGRACIONES-D.md`. Commits en "Estado de commits".
- **Bloque del 2026-12-22 (nueve encargos, todos con commit y prueba; detalle en "Bloque del 2026-12-22"):** panel de la bitácora más legible al fallar, logout con caja abierta visible en cualquier pantalla, diálogo único del sistema (adiós a `alert`/`confirm`/`prompt`), seis acciones nuevas en la bitácora (`nomina.anular`, `adelanto.revertir`, `catalogo.cuenta`, `banco.conciliacion`, `tasa.oficial`, `proveedor.cambio`), baja de servicio con PIN de autorizador, cambio de contraseña del portal que ya no da 500, y revisión de tolerancias de cuadre. Catálogo: **28 acciones**; huecos pendientes: **4** (de 16).
- **Regla del propietario, 2026-12-22 (segundo bloque del día; detalle en "Regla del 2026-12-22: todo lo que mueve dinero o inventario deja fila"):** cada operación de dinero o inventario deja su fila de bitácora en la misma transacción, aunque el documento guarde su usuario. Se instrumentaron 12 acciones nuevas (mesa de cambio, movimientos bancarios, ventas, cobros, compras y su anulación, abonos a proveedores, retiros, gastos, adelantos, nómina procesada y propinas): **catálogo de 40 acciones, 54 rutas instrumentadas y 3 huecos (ninguno mueve dinero)**. La prueba de cobertura se endureció y falla si una ruta de dinero o inventario figura como excepción o hueco. Además: un cargo bancario que deja saldo negativo exige confirmación, y la plantilla general muestra los errores de validación en todas las pantallas.
- **Arqueo y salidas de fondos, commits 1 a 9 de 15 (2026-12-22, plan aprobado por el propietario; detalle en "Arqueo y salidas de fondos (CAJ)"):** numeración sin `time()`, una sola caja abierta por usuario garantizada en la base, `saldos_moneda` única por ubicación, todo el efectivo ligado a su sesión, un único cálculo del efectivo del turno (cierre y salidas), arqueo ciego y obligatorio por moneda con apertura contada y reconteo con PIN de otra persona, ventas retenidas en línea aparte y salidas de caja con candado y comisión desde el origen. Catálogo de la bitácora: **41 acciones** (`caja.reconteo`). **Detenido por orden del propietario tras el commit 9.** Antes de los commits 11 a 15 hay que corregir las entradas bancarias (hallazgo en esa sección).
- **Encargo «fases 1 a 4» del 2026-12-22 (tarde; informe completo en "Informe final: fases 1 a 4"):** causa del -550 encontrada con evidencia (doble envío del POS: dos ventas idénticas en la sesión #10); fase 1 hecha (idempotencia del POS, desglose del cierre guardado, esperado de cajas abiertas en el panel de Álvaro); **fases 2 y 3 no empezadas** (límite de turnos); fase 4 hecha (`PLAN-BLOQUE-B.md`, `PLAN-BLOQUE-C.md`, `PLAN-SALDOS-INICIALES.md`). Decisiones por defecto: `DECISIONES-PENDIENTES.md`.
- **Encargo «fases 2, 3, B y D» del 2026-12-23 (sin el propietario; decisiones en `DECISIONES-PENDIENTES.md` #13 en adelante).** **Fase 2 (bancos) cerrada:** `808dd68` cobros `bac`/`lafise` contra la cuenta bancaria real por método + moneda (`metodo_pago_cuentas`, migración `2026_12_23_000001`, sin asignación se rechaza, anulación devuelve desde la misma cuenta); `519cb79` pantalla de Álvaro en `/bancos` (`banco.metodo_pago`, catálogo de 42 acciones); `80e18cc` tarjeta por el total y comisión como cargo posterior, cargos y abonos de cuentas USD a la tasa oficial; `8239af8` transferencia USD desde un banco (tasa oficial; banco → caja entra a `saldos_moneda`). C2 sin cambios de código (C2c nuevo). Pruebas: `CobrosBancariosTest` 9, `MetodoPagoCuentasTest` 4, `ComisionTarjetaTest` 5, `TransferenciaDolaresDesdeBancoTest` 4; Caja 80/80, Permisos 441/441, Caracterización 22/22. **Siguiente: fase 3.**
- **Fase 3 cerrada (2026-12-23, commits 10 a 17 del arqueo; decisiones #21-#35):** `db09c01` caja chica desde la caja abierta (pieza común `OrigenFondosService`); `1103b16` gasto contable con caja o cuenta bancaria; `066e21d` retiro del propietario con origen y conversión USD (`3.3` a la tasa oficial, diferencial `4.6`/`7.5`); `f7a9719` compra de contado y abono a proveedores con origen (anular compra reintegra); `54a571c` adelantos con origen y abonos que entran; `6066b89` nómina con origen del neto; `c3bb0df` datos de entrada de dos clases `RefreshDatabase` (no corridas); `f7c202b` devolución en efectivo por anulación desde una caja con fondos; `91e2ea3` extracto bancario negativo conciliable; `f60e9fa` prueba del aborto de las migraciones 000002/000003 con duplicados. Toda salida se rechaza sin fondos; el cargo bancario conserva su aviso. Caja 124/124, Permisos 441/441, Caracterización 22/22. **Siguiente: fase B**
- **Fase B cerrada (2026-12-23; detalle, commits y comparación en `PLAN-BLOQUE-B.md` §6):** la clase contable sale de `cuentas_contables.tipo` (`App\Support\ClaseCuenta`) en panel, resultados, balance, cierre, formulario de gasto y caja chica; 7.x conserva su total propio («otros egresos», clave `grupo_otros_egresos`); signo de la clase, no de la naturaleza; balance en centavos; vista del balance portada de la demo. **Ningún total cambió**: equivalencia fijada por `ClasificacionPorTipoTest` y foto de `salon_erp` idéntica antes y después. Caracterización 36/36. **Siguiente: fase D** (solo documentos) (`PLAN-BLOQUE-B.md`).
- **Siguiente paso (arqueo):** las migraciones `000002` a `000004` **ya están aplicadas en `salon_erp`** (lotes 5 a 7, verificado con SELECT el 2026-12-22); faltan `000005`, `000006` y `2026_12_23_000001` (comandos en el informe final). Después: fase 3 (commits 10 a 17).
- **Siguiente paso (anterior):** probar en el navegador el bloque del 2026-12-22 (lista en "Bloque del 2026-12-22"), decidir cómo construir el instalador desde el principal (y con él las migraciones de D y esta nueva en la demo), y pasar la bandera para las clases `RefreshDatabase` que tocan ventas, caja y panel. Después, decidir qué huecos de la bitácora se cierran (3, ninguno mueve dinero: recomendaciones en `BITACORA-ACCIONES.md`). **Hecho (2026-12-22):** las 4 pruebas de punta a punta de `nomina.anular` por su ruta están en `NominaCorridaTest` y pasan (ver "No se pudo verificar (bloque del 2026-12-22)"). **No se empezó el arqueo** (hallazgos CAJ: el teórico no considera depósitos, caja chica, mesa de cambio ni ventas retenidas). **No empezar B ni C sin su orden.** Antes de B, correr la caracterización (21 pruebas, ver abajo) para confirmar que sigue en verde.
- **Anotado para el bloque B (orden del 2026-12-22):** **al terminar el bloque B, portar la vista del balance general de la demo** (`E:\laragon\www\salon-demo-202612`, solo lectura) **al principal**, con su prueba. Comparar primero con `PeriodoContableController::balanceGeneral` y `resources/views/accounting/` del principal, y con `docs/pendientes-demo-a-principal.md`. No se hace antes de B: B cambia la clasificación por `tipo` en vez de prefijo, que es justo lo que el balance consume.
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

- **El cuadre del asiento manual pasó a centavos exactos, sin tolerancia (commit `4324f5e`, 2026-12-20).** Antes `AsientoManualController::store` aceptaba una diferencia de hasta 0.01 entre DEBE y HABER (`abs($totalDebe - $totalHaber) > 0.01`), contra la regla de `AGENTS.md` §3 (`validarCuadre()` compara centavos enteros, sin tolerancia). Ahora los importes deben tener a lo más dos decimales (`decimal:0,2`) y el cuadre compara enteros en centavos. **Prueba que lo cubre:** `tests/Feature/Permisos/AsientoManualBitacoraTest::test_un_descuadre_de_un_centavo_se_rechaza_en_la_validacion_sin_tolerancia` (DEBE 12.50 contra HABER 12.49: exige el error `lineas` y que no sea una excepción posterior) y, para los importes, `test_importes_con_mas_de_dos_decimales_se_rechazan`. **Comprobado (2026-12-20):** con el controlador anterior a `4324f5e` esas dos pruebas fallan (4 de 6 pasan) y con el actual pasan las 6; el controlador quedó restaurado. Límite original: la tolerancia se comprobó solo en el asiento manual. **Revisado el 2026-12-22 (solo lectura, sin cambiar código):** ningún otro escritor contable usa tolerancia en el cuadre del asiento. `ContabilidadService::validarCuadre` (usado por los 23 escritores de asientos del servicio y por el cierre y la reversión) y `PeriodoContableController::validarCuadre` comparan centavos enteros con `!==`; todo `AsientoContable::create` de `app/` tiene su `validarCuadre` (los `DetalleAsiento::create` sueltos de `registrarLineasIngreso` y `acreditarInventarioCosto` son auxiliares cuyo llamador valida). Lo que queda con umbral, y por qué no es un cuadre de asiento: `BancoController::guardarConciliacion` (`abs($diferencia) >= 0.01`, pero `$diferencia` ya viene redondeada a 2 decimales, por lo que equivale a exigir 0.00; es extracto contra libros, no asiento), `CompraService` línea 76 (`abs($diferencia) >= 0.01`: reparte el centavo de redondeo entre las líneas de la compra antes de contabilizar; el asiento sigue pasando por `validarCuadre`), `PeriodoContableController` líneas 128-162 (`> 0.005`: oculta cuentas con saldo menor a medio centavo y decide si se agrega la línea calculada `3.99` en la **vista** del balance, con flotantes; no escribe nada) y `StockLedger` / `CompraService` (`0.0000001` y `0.0001` en cantidades de inventario, no en dinero). Recomendación: pasar los umbrales de `PeriodoContableController` a centavos enteros cuando se porte la vista del balance general (nota del bloque B).
- **Costo de inventario:** no se instrumentó un "cambio de costo" porque no existe edición directa; lo dicta el ledger (compras, mermas, apertura de kárdex, ya instrumentados). Se instrumentó el precio de venta.
- **Alta frente a cambio:** el alta de artículo, servicio o usuario se registra sin exigir motivo; un cambio de precio, rol, correo, sueldo, comisiones, contraseña o PIN sí lo exige; cambiar solo el nombre o el teléfono de un usuario se registra sin motivo. La baja de servicio y de usuario exige motivo.

## Decisiones pendientes del propietario

- ~~¿La baja de un servicio debe pedir el PIN de un autorizador?~~ **Resuelta el 2026-12-22 por orden del propietario:** `servicio.eliminar` exige motivo y PIN de autorizador (también Álvaro), igual que eliminar un producto.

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
4. **Migraciones de la fase D en la demo.** Las migraciones nuevas de la fase D (autorizadores por acción, bitácora) deben entrar también al procedimiento de instalación de la demo: el instalador en `salon-demo-202612\installer` no usa `php artisan migrate` (importa `salon_pilot_structure.sql` y verifica 93 tablas y 166 claves foráneas). Pasos para instalaciones nuevas y para equipos ya instalados: `docs/INSTALACION-DEMO-MIGRACIONES-D.md`. No se toca esa carpeta hasta decidir cómo construirlo desde el principal. **Desde el 2026-12-22 hay una tercera migración:** `2026_12_22_000001_add_reversa_de_to_advances` (columna `advances.reversa_de_id`, única y con clave foránea; `adelanto.revertir` la necesita). Aplicada en `salon_erp_test` y en `salon_erp` (lote 4; verificado con `migrate:status`, solo lectura, el 2026-12-22); en la demo debe sumarse al volcado del instalador (una columna, un índice único y una clave foránea más: cambian las constantes de verificación que describe `docs/INSTALACION-DEMO-MIGRACIONES-D.md`).
5. **Delegación de autorizadores.** Álvaro debe configurar la delegación de autorizadores (D8) antes del primer día de uso; el valor inicial es solo `alvaro`. Incluye `caja.reconteo`: su autorizador debe ser **otra persona** que quien cierra (Álvaro sí autoriza el suyo).
7. **Saldos iniciales antes de operar (orden del propietario, 2026-12-22).** Cargar los saldos iniciales de bancos y cajas antes de operar, o los pagos se rechazarán: desde el arqueo por sesión toda salida valida fondos, y una caja nueva abre recibiendo el último cierre (en una instalación sin cierres, la caja debe abrirse en 0 y el fondo entrar por una transferencia banco → caja; contar un fondo sin cierre que heredar es una diferencia que exige motivo y genera `ARQ-AP-*`).
8. **Migraciones del arqueo en la demo y en `salon_erp`.** `2026_12_22_000002` (índice de una caja abierta por usuario), `000003` (índice único de `saldos_moneda`) y `000004` (tabla `movimientos_caja` y columnas de arqueo) entran también al volcado del instalador de la demo (cambian las constantes de tablas, índices y claves foráneas). Comandos para `salon_erp` en "Arqueo y salidas de fondos (CAJ)".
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
3. ~~No instrumentadas: cierre de caja con fondo prospectivo, cierre de período, cambio de precios y de usuarios/roles y `ServicioController::destroy`.~~ **Hecho en el segundo bloque de D** (ver "Fase D completada"). La baja de servicio quedó con motivo y, desde el 2026-12-22, también con PIN de autorizador.
4. Alertas por anulaciones o faltantes fuera de lo normal (no pedidas en esta entrega).

### Bitácora: huecos pendientes

`BitacoraCoberturaRutasTest` clasifica las 63 rutas de escritura de contabilidad, inventario, caja, nómina y usuarios. **Estado al 2026-12-22 (tras la regla del propietario): 54 instrumentadas, 6 exceptuadas sin efecto y 3 huecos** (tipo `pendiente`) sin rastro, ninguno de dinero: `POST contabilidad/politicas/ensayo/{target}/{action}`, `POST nomina/estructuras` y `POST nomina/estructuras/{id}/toggle`. El tipo de excepción `documento` se retiró. Por la mañana eran 40 / 19 / 4; el 2026-12-20, 28 / 19 / 16; el 2026-12-22 se cerraron catálogo de cuentas (4 rutas), anulación de corrida de nómina, reversión de adelantos, conciliación bancaria, tasa oficial, proveedores (3) y la contraseña del portal. Detalle, justificación y recomendación de cada hueco en `docs/BITACORA-ACCIONES.md`. La prueba cuenta los pendientes (3): si baja o sube, hay que actualizar la lista y este texto.

### Regla del 2026-12-22: todo lo que mueve dinero o inventario deja fila

Orden del propietario: toda acción que mueva dinero o inventario se registra en la bitácora aunque el documento guarde su usuario; una fila por operación, en la misma transacción, con monto, moneda, tasa si aplica y enlace al documento; motivo obligatorio solo al anular, revertir o ajustar. Un commit por tema, cada uno con su prueba (roja contra el código anterior, verde después):

| Commit | Qué |
|---|---|
| `275b0d4` | La plantilla general muestra los errores de validación (`withErrors`) en todas las pantallas, sin duplicar los que la vista ya imprime (`ErroresGlobalesEnLayoutTest`) |
| `ef84569` | Un cargo bancario que deja saldo negativo exige aviso y confirmación (`confirmar_saldo_negativo`); transferencias y depósitos sin fondos ya se rechazaban (`BancoCargoSaldoNegativoTest`) |
| `537c923` | `cambio.operar` (más `BitacoraService::registrarOperacion` y `tests/Support/ComprobacionBitacoraOperacion.php`) |
| `8ea578a` | `banco.movimiento` (depósito, transferencia, cargo y abono; el concepto es el motivo) |
| `75a47fe` | `venta.crear` y `venta.cobrar` (la cotización no deja fila); `tests/Support/EscenarioOperaciones.php` |
| `711fded` | `compra.registrar` y `compra.anular` (en `CompraService`) |
| `4e8f2aa` | `cxp.abono` (en `PagoProveedorService`) |
| `47b179a` | `retiro.registrar` y `gasto.registrar` (`contabilizarGasto` devuelve el asiento) |
| `6e28167` | `adelanto.crear` |
| `02b5c9e` | `nomina.procesar` y `propina.registrar`; `tests/Support/BitacoraDoble.php` para las pruebas en memoria |
| `7d395f6` | `BitacoraCoberturaRutasTest` endurecida (30 rutas de dinero o inventario obligatorias, tipo `documento` retirado, guardia de excepciones) |

Las pruebas en memoria (`PrestacionCompartidaTest`, `FacturacionCitaPaymentsTest`, `H01InventoryTraceTest`, `PagoProveedorIntegrityTest`, `Nomina*Test` de `Unit`) recibieron el catálogo de bitácora o un doble de `BitacoraService` y `bitacora_acciones` en la lista de escritura de sus arneses (`H06SaleMemory`, `H01InventoryMemory`): es entrada nueva del escenario, no se tocó ninguna aserción de comportamiento.

**Verificación (2026-12-22, PHP 8.3, `salon_erp_test`, solo clases sin `RefreshDatabase`):** `tests/Feature/Permisos` completa **437/437**; `tests/Feature/Caracterizacion` **21/21**; en memoria `PrestacionCompartidaTest` y `FacturacionCitaPaymentsTest` 58/58, `PagoProveedorIntegrityTest` 21/21, `NominaCoverageTest` 27/27, `NominaConceptosIntegrityTest` 11/11, `NominaOrdenCuotasTest` 31/31, `NominaWizardContractTest` 4/4. Cada prueba nueva se comprobó **en rojo contra el código anterior** y la de cobertura se corrió en rojo antes de mover las rutas.

**No se pudo verificar / fallos que no son de este bloque (comparados con el árbol anterior):**
- `SaleCancellationEvidenceTest` (3), `InventoryUnitIntegrityTest::test_sale_reversal_keeps_quantities_and_latest_lot_policy`, 7 de `H01InventoryTraceTest` y `PilotDemoHttpBoundaryTest` (necesita un servidor real en `127.0.0.1:8000`) fallan igual sin los cambios.
- Las clases `RefreshDatabase` (entre ellas `NominaCorridaTest`, `VentaCicloVidaTest`, `VentaPagosMixtosTest`, `AppointmentAvailabilityTest`) no se ejecutaron en este bloque.
- Nada se probó en el navegador: confirmación del cargo con saldo negativo, aviso global de errores y la fila de bitácora en la pestaña del panel.
- **Aviso operativo sobre `salon_erp_test`:** con la bandera en `1`, cualquier `--filter` que coincida con el **nombre de un método** de una clase `RefreshDatabase` (por ejemplo `Adelanto`, `CxP`, `Payable`) reconstruye la base de pruebas con `migrate:fresh`, que se detiene en la guarda de `2026_11_16_000003` y deja sin aplicar las migraciones nuevas (`bitacora_acciones`, `reversa_de_id`…). Ocurrió dos veces y se restauró con `migrate --path` de cada migración pendiente. Filtrar siempre por archivo (`tests/Feature/Permisos`) o por clase completa. Hoy la base de pruebas queda con `2026_11_16_000003` sin aplicar (es la guarda ya documentada: `migrate` se detiene ahí) y todas las demás aplicadas; no se tocó la tabla `migrations` a mano. Entre las dos restauraciones, `2026_11_21_000001` llegó a fallar una vez («H06 parcial») por estar su esquema ya creado sin su fila en `migrations`; la siguiente restauración la aplicó bien.

**Hallazgos nuevos sin corregir (ver `BITACORA-ACCIONES.md`):** retiro en USD asentado sin conversión; abonos a proveedores, retiros, gastos, adelantos, compras al contado y nómina sin validar fondos; ~~la comisión de una transferencia desde caja no se compara con el efectivo~~ (corregido en `88b4442`); `saldo_extracto` con `min:0` impide conciliar un extracto sobregirado.

### Bloque del 2026-12-22

Todo con commit propio, prueba nueva (roja contra el código anterior, verde después) y sin tocar `.env.testing`, la demo ni `salon_erp` (solo SELECT).

1. **Error de la bitácora al cargar el 2026-12-20: no se reprodujo.** `storage/logs/laravel.log` no tiene ningún `ERROR` desde 2026-12-15; `bitacora_acciones` tiene 24 filas válidas (JSON correcto); `PanelController::bitacora` contra `salon_erp` responde bien para hoy, semana, mes y año; esas 24 filas reproducidas en `salon_erp_test` por la pila HTTP completa dan 200, y el componente Alpine con la respuesta real renderiza las 24 filas y los 24 detalles en Chrome sin cabeza. «Semana» empieza el lunes (21-dic): el 20-dic solo sale en «mes» y «año». Los assets compilados eran del 21-nov y se reconstruyeron. **Causa sin confirmar**; si reaparece, anotar el mensaje exacto, la consola del navegador y la pestaña Red. Se endureció el JS: el aviso muestra el código HTTP, `console.error` deja el detalle y la respuesta incompleta (`items`, `siguiente`, `acciones` ausentes) ya no rompe la tabla (`f5580e5`, `BitacoraRangosTest`).
2. **ARQ-00002 y ARQ-00003 con motivo `NULL`: es correcto.** Ambos cierres tienen `diferencia = 0` (físico = teórico = 8719.00) y el motivo de `caja.cerrar` solo se exige con diferencia distinta de cero; ya lo cubre `CajaAperturaCierreBitacoraTest`. No se cambió código. **Hallazgo aparte:** `CajaController::open` permite abrir una segunda sesión del mismo usuario (las sesiones 5 y 6 del usuario 3 se abrieron con 2 s de diferencia: doble clic o dos pestañas) y `close()` cierra solo una con `firstOrFail`. Sin corregir; decidir si se bloquea.
3. **Logout con caja abierta (`c94f77e`, `LogoutCajaAbiertaTest`):** el principal usaba `withErrors` (solo lo imprimen las vistas que leen `$errors`) y la demo usa `with('error')`; ahora el aviso sale en cualquier pantalla, en rojo, con el botón «Cerrar mi caja» hacia `/caja/arqueo`.
4. **Diálogo único del sistema (`0dd9317`, `DialogoUnicoTest`):** `resources/js/dialogo.js` + `components/dialogo.blade.php` (`window.Dialogo.{aviso,confirmar,motivo,pin}` y formularios declarativos con `data-dialogo-*`) reemplazan todos los `alert()`, `confirm()` y `prompt()` y los modales sueltos de confirmación y PIN (se borraron `pin-modal.js` y `components/pin-modal.blade.php`; los eventos `open-pin` y `open-confirm` se conservan). Las validaciones del servidor no cambiaron. `npm run build` ejecutado. Los modales propios con formularios de ~21 vistas **no se tocaron** (no son diálogos nativos).
5. **Bitácora, seis acciones nuevas** (`52378c8`, `6b1c0ac`, `cb76a4c`, `9859646`, `d88de36`, `03608ee`): `nomina.anular`, `adelanto.revertir` (más migración `2026_12_22_000001_add_reversa_de_to_advances`: columna `reversa_de_id` única y con clave foránea; **un movimiento ya no se revierte dos veces ni se revierte una reversión**, incluidas las reversiones antiguas por descripción), `catalogo.cuenta` (alta, edición, baja e importación; no cambia ninguna cuenta ni código), `banco.conciliacion`, `tasa.oficial` y `proveedor.cambio`. Motivo obligatorio al anular, revertir, editar o eliminar una cuenta y dar de baja un proveedor.
6. **`servicio.eliminar` exige PIN de autorizador y motivo** (`9e8e859`, `EliminarServicioPinTest`).
7. **`POST /portal/perfil/password` (`57e7fa1`, `PortalPasswordTest`):** ya no da 500; pide la contraseña actual, limita los intentos y no registra ninguna contraseña.
8. **Tolerancias de cuadre:** revisión en solo lectura, resultado en "Decisiones registradas" (ningún otro escritor tolera diferencias en el asiento).
9. **Anotado:** portar el balance general de la demo al terminar B (ver "Estado actual").

**Hallazgos nuevos sin corregir:** (a) ~~los asientos de adelantos se numeran `CXC-<time()>`~~ **corregido en `a0021b9`** (CXC, CCH, GST y PRO numeran por id; las pruebas ya no renumeran). (b) `auth()->id() ?? 1` en `BancoController::guardarConciliacion` y en servicios contables atribuiría a un usuario ajeno fuera de una petición web. (c) ~~La doble apertura de caja del punto 2~~ **corregida en `817fbc8`** (índice único `cash_sessions_una_abierta_por_usuario`). (d) El cambio de contraseña del portal no cierra los demás tokens del portal.

**Verificación (2026-12-22, sin bandera, PHP 8.3, `salon_erp_test`):** `tests/Feature/Permisos` completa **367/367** (2484 aserciones); tanda relacionada (`CatalogoActualTest`, `AccountIntegrityTest`, `BitacoraAccionTest`, `AutorizacionPorAccionTest`, `EmpleadoEscaladaRolTest`, `LogsSinSecretosTest`, `LogSeguroTest`, `PanelApiRolesTest`, `AsistenciaPropiaTest`, `CatalogInventoryProtectionTest`, `FractionalInventoryV2Test`, `HistoricalInventoryReturnTest`, `ApiAgendaAccessReviewTest`, `RetencionVentasPorRolTest`): 216 en verde y **7 bloqueadas** (todas de `NominaCorridaTest`, `RefreshDatabase` sin bandera; ninguna fallo de aserción). Cada prueba nueva se comprobó en rojo contra el controlador anterior. Las pruebas nuevas son `BitacoraRangosTest`, `LogoutCajaAbiertaTest`, `DialogoUnicoTest`, `NominaAnularBitacoraTest`, `AdelantoRevertirBitacoraTest`, `CatalogoCuentaBitacoraTest`, `BancoConciliacionBitacoraTest`, `TasaOficialBitacoraTest`, `ProveedorBitacoraTest`, `EliminarServicioPinTest` y `PortalPasswordTest`. Las pruebas existentes que ya enviaban `PUT/DELETE /catalogo` ganaron el motivo como dato de entrada mediante `tests/Support/ConMotivoDeCatalogo.php` (`AccountIntegrityTest`, `CatalogoCuentasTest`, `InitializationSeederTest`); `CadenaSuministroApTest` y `ServicioBitacoraTest` envían motivo y PIN donde ya se exigen.

**No se pudo verificar (bloque del 2026-12-22):**
- Nada se probó en el navegador (ver la lista de pruebas manuales al final de la conversación): diálogos, aviso de logout, pestaña Bitácora en Mes/Año, formularios de adelantos, catálogo, proveedores y servicios.
- **`NominaCorridaTest` se corrió el 2026-12-22 con la bandera autorizada por el propietario (~11 min): 6 de 7 en verde**, incluida `test_la_anulacion_genera_rev_y_reabre_comisiones_cuotas_y_propinas`. El único rojo, `test_deducciones_mayores_a_ingresos_abortan_la_corrida` («Concepto MULTA: tratamiento contable no definido»), **ya está en el baseline** (`BASELINE-FALLOS-e7f3e06.txt` línea 180). **Límite (cerrado el mismo día):** esa prueba llama a `NominaService::anular` directamente y `NominaAnularBitacoraTest` usa un servicio simulado. Se agregaron 4 pruebas de punta a punta a `NominaCorridaTest` por `POST nomina/corrida/{id}/anular` (transacción externa + servicio real): revierte asientos y reabre comisiones, propinas y cuotas con una fila `nomina.anular`; sin motivo no cambia nada; si falla la bitácora se revierte todo (la colilla sigue `pagada`); y anular dos veces no duplica la reversión. **Corrida del 2026-12-22 con la bandera en `1`: `NominaCorridaTest` 10 de 11 en verde, las 4 nuevas pasan.** El único rojo es `test_deducciones_mayores_a_ingresos_abortan_la_corrida` (MULTA sin tratamiento contable), que ya está en el baseline. La corrida reconstruye `salon_erp_test`; en esa ocasión no quedaron migraciones pendientes. La bandera debe volver a `0`.
- `CatalogoCuentasTest`, `CadenaSuministroApTest` y `BancosMesaCambioTest` usan `RefreshDatabase` (bandera en `0`): no se ejecutaron; sus cambios (enviar el motivo) son de entrada y no tocan ninguna aserción.
- `InitializationSeederTest` (9 pruebas) y las pruebas de conciliación existentes (`BankReconciliationTest`, `BankReconciliationConcurrencyTest`) **ya fallaban en el baseline** (`ModelNotFound` de `Usuario` o conteo de cuentas 89 contra 74); se comprobó con el árbol limpio. La prueba nueva de conciliación siembra su propio usuario y catálogo para no depender de eso.
- La migración `2026_12_22_000001` se aplicó, revirtió y reaplicó en `salon_erp_test`; en `salon_erp` ya está aplicada (lote 4, verificado el 2026-12-22 con `migrate:status`).

## Arqueo y salidas de fondos (CAJ)

Plan aprobado por el propietario el 2026-12-22 (15 commits; **se implementaron del 1 al 9 y se detuvo por su orden**). Decisiones: 1, 2, 3, 5 y 7 por defecto; 4 y 6 con los cambios del propietario. Migraciones aplicadas **solo en `salon_erp_test`** (cada una aplicada, revertida y reaplicada; `salon_erp_test` tenía las 89 anteriores en `Ran` antes de empezar).

| # | Commit | Qué cambió |
|---|---|---|
| 1 | `a0021b9` | CXC, CCH, GST y PRO sin `time()` (número por id); el fondo de caja chica se bloquea al registrar un gasto (CAJ-05) |
| 2 | `817fbc8` | Una sola caja abierta por usuario: chequeo en `open()` y columna generada con índice único (`2026_12_22_000002`) |
| 3 | `8b6f519` | Una fila de `saldos_moneda` por ubicación y moneda: índice único e `insertOrIgnore` + candado (CAJ-08, `2026_12_22_000003`) |
| 4 | `9e453bd` | Esquema: `movimientos_caja` (inmutable), `pagos.sesion_caja_id`, `sales.sesion_caja_id`, conteo NIO/USD, herencia única, retenido, reconteo, `calculo_version` (las sesiones existentes quedan en 1) (`2026_12_22_000004`) |
| 5 | `52b1ceb` | Cada línea del libro de pagos se liga a su sesión; cobro o vuelto en efectivo sin caja abierta se rechaza |
| 6 | `61e637d` | `EfectivoTurnoService`: un único cálculo del efectivo del turno para el cierre y para validar salidas (CAJ-02) |
| 7 | `1869b81` | Arqueo ciego y obligatorio por moneda para todos (también Álvaro), apertura contada con herencia única y `ARQ-AP-*`, conteo congelado y reconteo (`caja.reconteo`) (CAJ-01, 07, 09, 15) |
| 8 | `4b9086e` | Efectivo de ventas retenidas en línea aparte; aprobar y rechazar después del cierre (CAJ-03, decisión 4) |
| 9 | `88b4442` | Depósito, transferencia y mesa de cambio con candado sobre la caja; comisión siempre desde el origen (CAJ-04, decisión 2) |

**Cómo queda el arqueo.** Esperado NIO = apertura + cobros en efectivo NIO de la sesión − sus vueltos NIO + transferencias recibidas − enviadas (monto + comisión) + NIO de ventas de USD − NIO de compras de USD + entradas − salidas de `movimientos_caja`. Esperado USD = saldo físico de la sesión en `saldos_moneda`. Diferencia por moneda = contado − esperado − retenido. Una sesión con `calculo_version = 1` (abierta antes del cambio) conserva la fórmula anterior y no puede mover fondos hasta cerrarse.

**Ventas retenidas (CAJ-03).** Su efectivo está en el cajón pero no es del salón hasta aprobarse: va en la línea `monto_retenido` / `monto_retenido_usd` y pasa al turno siguiente con el resto del conteo (sus dólares entran al saldo de la caja al cerrar, sin asiento). Aprobada con la caja abierta: entra al esperado de esa caja. Aprobada después del cierre: los pagos se ligan a la caja cerrada sin mover efectivo otra vez. Rechazada con la caja abierta: no se mueve nada. Rechazada después del cierre: sale de la caja abierta que elige quien rechaza (por defecto, la del cajero original) como `devolucion_rechazo`, con rechazo por fondos insuficientes; sin caja abierta, avisa y no rechaza. Una retenida anterior al cambio (sin caja ligada) conserva el comportamiento anterior.

**Hallazgo a corregir antes de los commits 11 a 15 (verificado por lectura el 2026-12-22):** las entradas bancarias no mueven saldo. Solo `BancoController` (depósito, transferencia, cargo y abono) y `MesaCambioController` cambian `cuentas_bancarias.saldo_actual`. Las ventas y los cobros con tarjeta o transferencia (`metodo` `bac` o `lafise`) y sus anulaciones (`REV-*`) no crean `movimientos_bancarios` ni suben `saldo_actual`, y `ContabilidadService::cuentaCobroPorLinea` los asienta en cuentas fijas de `config/cuentas.php` (`banco_bac` 1.1.2.2, `banco_lafise` 1.1.2.1), no en la `cuenta_contable_id` de la cuenta bancaria, **aunque el pago sea en dólares**. Si los commits 11 a 15 rechazan pagos bancarios sin fondos con esto así, el saldo del banco quedaría por debajo de lo real. Corregirlo primero (con prueba) en un commit propio.

**Pendiente del plan (commits 10 a 15, sin empezar):** caja chica ligada a la sesión (el propietario pidió solo lo mínimo: hoy no se usa), gastos, compras de contado, pagos a proveedores, retiros (USD a la tasa oficial, decisión 3), adelantos, nómina y propinas con su caja o banco y validación de fondos; conciliación con extracto negativo; y la consulta y documentación finales.

**Errores conocidos que quedan:** una transferencia en dólares desde una cuenta bancaria falla (no hay tasa de valoración: `contabilizarTransferencia` la exige y el controlador solo la toma de una caja). Preexistente; no se tocó.

**Comandos para `salon_erp` (no ejecutados; los corre el propietario, con respaldo previo).** Antes, cerrar la caja abierta #8 (usuario 1, apertura 0, US$ 200 en `saldos_moneda`) desde la pantalla de arqueo: queda con el cálculo anterior y no podría mover fondos. Comprobar luego con `docs/consultas-caja.sql` que no hay dos cajas abiertas del mismo usuario ni filas repetidas en `saldos_moneda` (las migraciones abortan y las listan si las hay).

```powershell
php artisan migrate --path=database/migrations/2026_12_22_000002_una_sesion_abierta_por_usuario.php
php artisan migrate --path=database/migrations/2026_12_22_000003_saldos_moneda_unico_por_ubicacion.php
php artisan migrate --path=database/migrations/2026_12_22_000004_ligar_efectivo_a_la_sesion_de_caja.php
php artisan migrate:status
```

**Verificación (2026-12-22, sin bandera, PHP 8.3, `salon_erp_test`):** cada prueba nueva se vio en rojo contra el código anterior y en verde después. Al final: `tests/Feature/Caja` **48/48**, `tests/Feature/Permisos` **437/437**, `tests/Feature/Caracterizacion` **21/21**, `LogsSinSecretosTest` 5/5, `FacturacionCitaPaymentsTest` 16/16, `PrestacionCompartidaTest` 42/42, `HistoricalInventoryReturnTest` 26/26, `FractionalInventoryV2Test` 51/51, `CatalogInventoryProtectionTest` 21/21. Rojos ya conocidos del baseline: `SaleCancellationEvidenceTest` (3), `InventoryUnitIntegrityTest` (1), `H01InventoryTraceTest` (7) y `BankBalanceIntegrityTest` (15, `ModelNotFound` de `Usuario`). Pruebas existentes que cambiaron de entrada (no de aserción) porque ahora todos cuentan: `CajaAperturaCierreBitacoraTest` (además `origen_monto` pasa de `heredado` a `contado`), `CatalogoActualTest` (C7), `LogsSinSecretosTest`, `SesionUnicaPorUsuarioTest`, `CalculoUnicoEfectivoTest`; `BitacoraPanelPorRolTest` cuenta 41 acciones. `PagosLigadosASesionTest` (commit 5) se ajustó en el commit 8: la venta retenida sin caja abierta que se rechaza es ahora la que no tiene caja ligada; una ligada a una caja cerrada se aprueba porque su efectivo ya se contó.

**No verificado:** nada en el navegador; ninguna prueba de concurrencia real (dos peticiones simultáneas): los candados y los índices únicos se comprobaron con consultas `FOR UPDATE` y con inserciones directas; las guardas de duplicados de las migraciones `000002` y `000003` no se ejercitaron con datos repetidos; `BancosMesaCambioTest` y `AccesoFinanzasContadorTest` (`RefreshDatabase`) no se corrieron (por lectura: sus cajas se crean con el modelo y su única comisión es banco a banco); el estilo de `LibroPagosService.php` y `FondosService.php` ya fallaba Pint antes de esta tanda y no se reformateó.

## Informe final: fases 1 a 4 (2026-12-22, tarde)

Encargo sin el propietario disponible: decisiones por defecto en `docs/DECISIONES-PENDIENTES.md`. En `salon_erp` solo hubo SELECT. Migraciones solo en `salon_erp_test`, con `--path` (cada una aplicada, revertida y reaplicada). Bandera de `RefreshDatabase` en `0`: no se corrió ninguna de esas clases.

### Causa del -550 (fase 1a, con evidencia de `salon_erp`)

Sesión #10 (usuario 1, Álvaro): apertura C$ 1,000 (contada; heredaba 26,159 del cierre #9: diferencia de apertura -25,159, `ARQ-AP-00010`, motivo registrado). En el turno hay **dos ventas idénticas**: #6 (07:53:13) y #7 (07:53:14), cada una de C$ 500 en efectivo, con un detalle del artículo 3, un pago (`pagos` 15 y 16, ligados a la sesión 10), un `ING-` y un `CMV-` cada una, y dos filas `venta.crear` en la bitácora (33-38). La compra de USD 10 a 37 (`operaciones_cambio` 2, `CAM-00002`) restó C$ 370. Esperado = 1,000 + 500 + 500 − 370 = **1,630** (`monto_teorico` y desglose de la fila `caja.cerrar`); contado 1,080; diferencia **-550** (`ARQ-00010`). **Causa: dos ventas por doble envío del POS** (no una venta sumada dos veces ni un vuelto sin restar: no hay vueltos en el turno). El cálculo del esperado era correcto; `POST /sales` no era idempotente. Con una sola venta el resultado es el que esperaba el propietario: -50. Las ventas #6 y #7 **no se anularon** (decisión del propietario, con PIN y motivo). Detalle aparte: las ventas pagadas no guardan `sales.sesion_caja_id` (solo las retenidas); el arqueo usa `pagos.sesion_caja_id`, así que no afecta al cálculo.

### Lo hecho (commits)

| Commit | Qué |
|---|---|
| `ade1ad7` | **Doble envío del POS → una sola venta.** `sales.clave_envio` con índice único (`2026_12_22_000005`); el POS manda una clave por cobro y bloquea el botón mientras procesa; repetir la clave devuelve la misma venta (200, `repetida`) sin efectos nuevos; clave de otro cajero = 409; dos envíos simultáneos chocan con el índice y el segundo recibe la venta del primero. `ArqueoEscenarioPropietarioTest` (8): escenario del propietario (-50), pago exacto, vuelto NIO, USD con vuelto NIO, retenida y aprobada (doble envío y doble aprobación), claves distintas, clave ajena, índice único. **Rojo antes** (4 de 8: los del doble envío y el índice) |
| `46b77bd` | **Desglose del cierre** NIO y USD (apertura, ventas, cobros de crédito, vueltos, transferencias, mesa de cambio, entradas y salidas por tipo, retenido, esperado, contado y diferencia), calculado al cerrar y guardado en `cash_sessions.desglose_cierre` (`2026_12_22_000006`). Se muestra tras el cierre a quien cerró y en el historial («Ver desglose del cierre»); nunca antes del conteo. `ArqueoDesgloseCierreTest` (3), **rojo antes** |
| `bf8f0cd` | **Panel:** `alvaro` ve el efectivo esperado C$ y US$ y lo retenido de cada caja abierta (mismo cálculo del cierre); el contador no. `PanelCajasAbiertasTest` (3), **rojo antes** |
| (docs) | `PLAN-BLOQUE-B.md`, `PLAN-BLOQUE-C.md`, `PLAN-SALDOS-INICIALES.md`, `DECISIONES-PENDIENTES.md` y este informe |

`npm run build` ejecutado (clases nuevas de Tailwind en Blade; `public/build` no se versiona).

### Verificación final (PHP 8.3 de Laragon, `salon_erp_test`, sin bandera)

`tests/Feature/Caja` **62/62**, `tests/Feature/Permisos` **437/437**, `tests/Feature/Caracterizacion` **21/21**. Sin fallos, ni siquiera los del baseline (esas carpetas no tenían rojos del baseline).

### No se hizo / no verificado

- **Fase 2 (bancos) no empezada:** ventas y cobros con tarjeta o transferencia y sus anulaciones siguen sin mover `saldo_actual` ni crear `MovimientoBancario`, y se asientan en cuentas fijas (`banco_bac` 1.1.2.2, `banco_lafise` 1.1.2.1) aunque el pago sea en USD; la transferencia en USD desde una cuenta bancaria sigue fallando (falta la tasa de valoración). Plan para retomarla: (1) tabla configurable `metodo_pago_cuentas` (método + moneda → `cuenta_bancaria_id`) sembrada y editable por `alvaro`, sin valor por defecto: si falta, 422 con mensaje; (2) `LibroPagosService`/`ContabilidadService::cuentaCobroPorLinea` toman la `cuenta_contable_id` de esa cuenta bancaria; (3) la venta, el cobro y su `REV-*` crean `MovimientoBancario` y mueven `saldo_actual` dentro de la transacción, con fila de bitácora; (4) la tarjeta entra por el total y la comisión se registra después como cargo bancario `CBA-*`; (5) transferencia USD desde banco: tasa oficial del día como valoración. **Atención:** cambia las cuentas que fija la caracterización C2a/b (BAC y Lafise): actualizar solo la columna de código con la tabla de mapeo, nunca los montos.
- **Fase 3 (commits 10 a 17) no empezada**, ni la prueba del aborto de `000002`/`000003` con duplicados.
- Nada se probó en el navegador (lista abajo). El doble clic se cubrió en el servidor (clave repetida) y en el botón (`procesando`), pero el comportamiento del botón no se ejecutó en un navegador.
- No hay prueba de concurrencia real de dos `POST /sales` simultáneos: el índice único se probó con inserciones directas y la rama `UniqueConstraintViolationException` por lectura.
- Clases `RefreshDatabase` que tocan lo cambiado y **debe correr el propietario con la bandera**: `VentaCicloVidaTest`, `VentaPagosMixtosTest`, `DashboardGerencialTest`, `AccesoFinanzasContadorTest`, `ContabilidadVistasTest`, `BancosMesaCambioTest`, `AdminClientesServiciosTest` (comparar por nombre con el baseline).

### Comandos para `salon_erp` (no ejecutados; los corre el propietario con respaldo previo)

```powershell
php artisan migrate --path=database/migrations/2026_12_22_000005_clave_envio_en_ventas.php
php artisan migrate --path=database/migrations/2026_12_22_000006_desglose_de_cierre_de_caja.php
php artisan migrate:status
```

Ambas son aditivas e idempotentes (las ventas y los cierres existentes quedan con NULL). En la demo entran al volcado del instalador (cambian las constantes de columnas e índices).

### Pruebas en el navegador

1. POS: cobrar con doble clic rápido en «Confirmar Venta» → una sola venta y un solo ticket; con la red cortada a mitad, reintentar → no duplica.
2. POS: un cobro rechazado (por ejemplo, sin fondos para el vuelto) y luego corregido → se crea normalmente.
3. Arqueo: antes de cerrar no aparece ningún esperado; al cerrar aparece «Desglose del cierre del turno #N» con córdobas y dólares; recargar la página lo quita y el historial lo conserva en «Ver desglose del cierre».
4. Arqueo con diferencia y sin motivo: pide el motivo y no muestra el desglose.
5. Panel como Álvaro: tabla «Efectivo esperado en cajas abiertas» con cada caja; como contador no aparece.
6. Responsive de la tabla del panel y del desglose en pantalla angosta.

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
| `09815a6` | D6: `PLAN-ACTIVO.md` (decisión del cuadre en centavos, huecos y verificación) |
| `f5580e5` | Bloque 2026-12-22: el panel de la bitácora muestra el código HTTP y deja el error en la consola; pruebas con varios días y valores nulos |
| `c94f77e` | El logout bloqueado por una caja abierta avisa en cualquier pantalla y enlaza al arqueo |
| `0dd9317` | Diálogo único del sistema (reemplaza `alert`, `confirm`, `prompt` y los modales sueltos) |
| `52378c8` | `nomina.anular` |
| `6b1c0ac` | `adelanto.revertir` y migración `2026_12_22_000001` (no revertir dos veces) |
| `cb76a4c` | `catalogo.cuenta` |
| `9859646` | `banco.conciliacion` |
| `d88de36` | `tasa.oficial` |
| `03608ee` | `proveedor.cambio` |
| `9e8e859` | `servicio.eliminar` con PIN de autorizador |
| `57e7fa1` | Contraseña del portal: pide la actual y no registra contraseñas |
| (commit de docs) | Documentación del bloque: `PLAN-ACTIVO.md`, `BITACORA-ACCIONES.md` y `AGENTS.md` |
| `95b22d2` … `7d395f6` | Regla del 2026-12-22 (todo lo que mueve dinero o inventario deja fila): 12 acciones nuevas y cobertura endurecida; tabla en "Regla del 2026-12-22" |
| `a0021b9` … `88b4442` | Arqueo y salidas de fondos, commits 1 a 9 de 15; tabla en "Arqueo y salidas de fondos (CAJ)" |
| `ade1ad7`, `46b77bd`, `bf8f0cd` | Fase 1 del encargo del 2026-12-22 (tarde): doble envío del POS, desglose del cierre, esperado de cajas abiertas en el panel; tabla en "Informe final: fases 1 a 4" |

**Verificación de A10 (2026-12-20, sin bandera):** `tests/Feature/Permisos` completa 184/184; `CatalogoActualTest`, `LogsSinSecretosTest`, `LogSeguroTest`, `AsistenciaPropiaTest`, `PanelApiRolesTest`, `EmpleadoEscaladaRolTest` y `RetencionVentasPorRolTest` 70/70; `ApiAgendaAccessReviewTest`, `AgendaStateControlsTest` y `AppointmentEditingTest` en verde. Las pruebas nuevas de caja chica y de facturar citas se comprobaron en rojo contra el código anterior. **No se corrió** `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` (clase `RefreshDatabase`: requiere la bandera, pendiente de autorización del propietario); su aserción (200 en `/caja-chica`) no se relajó y la ruta ya la permite, lo cubre `CajaChicaPorRolTest`.

---

## Entradas posteriores

### Commits del encargo «fases 2, 3, B y D» (2026-12-23)

Completa la tabla «Estado de commits» de la copia. El detalle de cada fase está en el informe final de `PLAN-ACTIVO.md`, en `PLAN-BLOQUE-B.md` §6 y en `DECISIONES-PENDIENTES.md` #13-#46.

| Commit | Contenido |
|---|---|
| `b84f622` | Docs del encargo anterior: causa del -550, informe de las fases 1 a 4, planes B, C y saldos iniciales, decisiones por defecto |
| `808dd68`, `519cb79`, `80e18cc`, `8239af8` | Fase 2 (bancos): cobros con tarjeta o transferencia contra la cuenta bancaria real (`metodo_pago_cuentas`, migración `2026_12_23_000001`); pantalla de Álvaro (`banco.metodo_pago`); tarjeta por el total y comisión como cargo posterior, cuentas USD a la tasa oficial; transferencia en USD desde un banco |
| `ad731bd` | Docs: cierre de la fase 2 (decisiones #13-#20) |
| `db09c01`, `1103b16`, `066e21d`, `f7a9719`, `54a571c`, `6066b89`, `f7c202b`, `91e2ea3` | Fase 3, commits 10 a 17 del arqueo: caja chica, gasto contable, retiro con conversión USD, compras de contado y abonos a proveedores, adelantos, nómina, devolución por anulación y extracto negativo, todos con caja o banco de origen y rechazo sin fondos |
| `c3bb0df` | Datos de entrada de dos clases `RefreshDatabase` (no corridas) |
| `f60e9fa` | Prueba del aborto de las migraciones `000002`/`000003` con duplicados |
| `44ae54c` | Docs: cierre de la fase 3 (decisiones #21-#35) |
| `be32f99` | Claves literales en `OrigenFondosService` (falso positivo de `ClavesCuentasUsadasTest` de la fase 3) |
| `fdf2c8f`, `fba3fea`, `fab2d0e`, `bd73c2c`, `8c053c6`, `eb24075`, `4ec52d8`, `3adbba8`, `23d0fa5` | Fase B: equivalencia, panel, resultados, balance y cierre por `tipo`, balance en centavos, caja chica, documentación, vista del balance portada de la demo y comparación de totales |
| `76c04b1`, `1c40dc2`, `6b943b4` | Fase D: tabla del bloque C desde las 33 claves, saldos iniciales ampliados, decisiones #36-#46 |
| `74c0788` | Formato de Pint en las cuatro pruebas nuevas de las fases 3 y B (sin cambios de aserciones) |
| `6c29682` | `AGENTS.md` §3: regla de la clase contable por tipo (fase B) |
| (commit de la fase D, c) | `PLAN-ACTIVO.md` reducido con el informe final y este historial |
