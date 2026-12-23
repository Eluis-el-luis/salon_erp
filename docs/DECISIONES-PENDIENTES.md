# Decisiones pendientes (tomadas por defecto el 2026-12-22, sin el propietario)

Cada punto se resolvió con la opción más conservadora para no detener el trabajo. El propietario puede revertir cualquiera; ninguna cambia datos de `salon_erp`.

| # | Duda | Opción elegida (conservadora) | Alternativa |
|---|---|---|---|
| 1 | Causa del -550 | Se atribuye al **doble envío del POS** con evidencia de `salon_erp` (dos ventas #6 y #7 idénticas a 1 s, dos `ING-`, dos `venta.crear`). No se anulan: anularlas o no es decisión del propietario (con PIN y motivo, por `/ventas/{id}/anular`) | Anular la #7 y dejar el -550 explicado en el motivo del cierre |
| 2 | Clave de envío obligatoria o no | **Opcional en el servidor** (`nullable|uuid`): clientes y pruebas antiguos siguen funcionando; el POS siempre la manda | Hacerla obligatoria en `POST /sales` cuando no haya otros clientes |
| 3 | Clave repetida de otro cajero | **409**, no devuelve la venta ajena | — |
| 4 | Cuándo mostrar el desglose | **Solo cuando el turno quedó cerrado.** Un primer conteo con diferencia y sin motivo congela el conteo pero no muestra el desglose (el cajero podría ajustar el motivo viendo el esperado) | Mostrarlo en cuanto el conteo queda congelado |
| 5 | «Ventas» frente a «cobros» en el desglose | Cobro de crédito = pago de una venta con fila `venta.cobrar` en la bitácora (inmutable, misma transacción) | Columna nueva en `pagos` (`origen`) |
| 6 | Desglose USD | El esperado sigue siendo el saldo físico (`saldos_moneda`); la línea «ajustes y otros» cuadra las líneas contra ese saldo en lugar de inventar un segundo cálculo | Un cálculo USD por documentos que reemplace al saldo físico |
| 7 | Cierres anteriores sin desglose guardado | Quedan con `desglose_cierre = NULL`; su desglose NIO sigue en la fila `caja.cerrar` de la bitácora. No se recalcula hacia atrás | Comando de relleno de solo lectura para mostrarlo |
| 8 | Esperado en el panel | Solo `alvaro`, solo cajas abiertas, se excluyen las de fondo prospectivo; es dato operativo, no del mayor (la regla del panel «solo Libro Mayor» aplica a KPIs financieros) | Mostrarlo también al contador |
| 9 | Fase 2 (bancos) y fase 3 (commits 11-17) | (Resuelto el 2026-12-23: ambas hechas, ver #13-#35.) Entonces **no se empezaron** por límite de turnos: cambian las cuentas de cobro de BAC/Lafise que fija la caracterización (C2) y necesitan varios ciclos rojo→verde. Empezarlas a medias dejaba código financiero sin cubrir | Retomarlas en la siguiente conversación con el plan de `PLAN-ACTIVO.md` |
| 10 | Pruebas del aborto de las migraciones 000002/000003 con duplicados | Hechas en la fase 3 (ver #34) | — |
| 11 | Saldos iniciales | Asiento único `APE-00001` contra `3.1.1`, USD a la tasa oficial del corte, caja por «cierre de apertura» | Contrapartida `3.1.3`; caja abierta en 0 + transferencia banco → caja |
| 12 | `--env=testing` para migrar | No se usa: resuelve otra conexión. Las migraciones de prueba se aplicaron con un script que toma las variables de `phpunit.xml` y **aborta si la base no es `salon_erp_test`** | — |

## Fase 2 (bancos), 2026-12-23

| # | Duda | Opción elegida (conservadora) | Alternativa |
|---|---|---|---|
| 13 | Dónde vive «método + moneda → cuenta» | Tabla `metodo_pago_cuentas` (única por método y moneda), editable solo por `alvaro` en `/bancos` con fila `banco.metodo_pago`. **Sin fila, el cobro se rechaza**; no hay cuenta por defecto en el código ni en `config` | Un arreglo en `config/salon.php` (exige despliegue para cambiarlo) |
| 14 | Asignación inicial en `salon_erp` | `MetodoPagoCuentasSeeder` **no se ejecutó**: solo crea la fila si hay exactamente una cuenta activa del banco en esa moneda y nunca cambia una existente. Con los datos leídos de `salon_erp` asignaría BAC NIO → #1, BAC USD → #2, LAFISE NIO → #3, LAFISE USD → #4. Hasta correrlo (o asignar en `/bancos`), los cobros con tarjeta se rechazan | Ejecutarlo dentro de la migración (mezcla esquema y datos) |
| 15 | Venta retenida (pendiente de aprobación) con tarjeta sin asignación | Se rechaza **al crearla** (422), no al aprobarla: así Álvaro no aprueba algo que fallará | Validar solo al aprobar |
| 16 | Anulación de una venta cobrada por banco sin fondos en esa cuenta | **Se rechaza la anulación** (no se deja la cuenta en negativo): primero se registra el abono o la transferencia que falta | Permitirla con aviso, como el cargo bancario |
| 17 | Ventas antiguas de un solo método sin libro de pagos (`pagos`) | Si el método es bancario, `contabilizarVenta` **rechaza** en lugar de asentar contra un código fijo; el camino vigente siempre crea pagos | Mantener el código fijo para ese camino heredado |
| 18 | Valoración de una cuenta bancaria en dólares | Tasa oficial del día del movimiento (`tasa_venta`, la de la mesa y el arqueo); sin ella se rechaza. El diferencial de la cuenta (entradas a otra tasa) **no se reconoce**: no se inventa una revaluación | Costo promedio por cuenta bancaria en `saldos_moneda` (cambia el esquema de valoración) |
| 19 | Caracterización C2 (autorización 2b) | **Ningún código cambió**: C2a (BAC NIO) sigue en `1.1.2.2` y C2b (LAFISE NIO) en `1.1.2.1`, que son las cuentas contables de las cuentas reales en córdobas. Se agregó la configuración bancaria como dato de entrada y un caso nuevo C2c (BAC USD → `1.1.2.3`; antes ese cobro iba a `1.1.2.2`). Montos sin cambio | — |
| 20 | Nómina, adelantos, retiros y compras «por banco» (`banco_lafise` fijo) | Hechos en la fase 3 (commits 12 a 15): ya exigen caja o banco de origen | — |

## Fase 3 (salidas de dinero con origen), 2026-12-23

Pieza común: `OrigenFondosService` + `App\Support\OrigenSalida`. Toda salida resuelve y bloquea su origen (caja abierta o cuenta bancaria activa), se rechaza sin fondos con el mismo cálculo del arqueo (`EfectivoTurnoService` / `saldo_actual`), deja rastro (`movimientos_caja` o `MovimientoBancario` retiro) y acredita la cuenta contable del origen real.

| # | Duda | Opción elegida (conservadora) | Alternativa |
|---|---|---|---|
| 21 | Origen por defecto de una salida en efectivo | **La caja abierta de quien registra**; se puede elegir otra caja abierta. Sin caja abierta, se rechaza (nunca «la caja» genérica `1.1.1` sin sesión) | Exigir siempre elegir la caja |
| 22 | Salida «por banco» | **Exige elegir la cuenta bancaria** (activa, de la moneda; en gasto y compras, del banco elegido). No hay cuenta por defecto (`banco_lafise` fijo se retiró) | Tomar la única cuenta activa si hay una sola |
| 23 | Caja chica (D10), alcance mínimo | El gasto sale del efectivo de la caja abierta indicada (salida `caja_chica`); el asiento `CCH-*` no cambió. No se creó un fondo fijo de caja chica separado | Fondo fijo con reposición (decisión de negocio) |
| 24 | Retiro del propietario en USD | `3.3` al DEBE a la **tasa oficial** del día; la caja sale a **valor en libros** (costo promedio de `saldos_moneda`); la diferencia va a `4.6`/`7.5`. Antes `monto_asentado_nio` guardaba los dólares como córdobas (bug: 20.00 en lugar de 736.00); se corrigió la aserción de `RetiroGastoBitacoraTest` | `3.3` a valor en libros (sin diferencial) |
| 25 | Reintegro al revertir un documento (anular compra de contado, revertir adelanto) | Vuelve a la **misma caja si sigue abierta**; si cerró, a la caja abierta de quien revierte; sin ninguna, se rechaza. A un banco, siempre a la misma cuenta | Dejar el reintegro sin caja (descuadra el arqueo) |
| 26 | Abono de un empleado a su adelanto (`haber`) | **Entra** en la caja o cuenta indicada (`abono_adelanto`); revertir ese abono exige fondos en ese origen | No registrar la entrada (solo el asiento) |
| 27 | Escenario de pruebas `EscenarioOperaciones::prepararInventarioParaVender` | La compra de preparación pasa a **crédito**: es dato de entrada, y una compra de contado ahora sale de la caja y cambiaba el esperado de pruebas que no eran de compras | Ajustar el esperado de cada prueba |
| 28 | Compra retenida (pendiente de aprobación) de contado | **Paga al aprobarla**, desde el origen que indica quien aprueba (por defecto su caja abierta) | Fijar el origen al crearla |
| 29 | Orden de bloqueo | Compras: origen antes que inventario. Abonos a CxP: la CxP y sus pagos antes que el origen. Anulación de venta: cajas antes que inventario | — |
| 30 | Nómina: absorción y propinas | El neto en efectivo o banco sale del origen elegido. La absorción (DEBE `1.1.1` de custodia) y las propinas (custodia `1.1.1.3`) **no** se ligan a una caja: no son efectivo de un turno | Ligar las propinas a la caja de quien liquida |
| 31 | Cuentas bancarias en USD | **No se revalúan** (igual que #18): la salida se valora a la tasa oficial del día | Costo promedio por cuenta |
| 32 | Devolución en efectivo al anular una venta (commit 16) | Caja del cobro **abierta**: sale de ella sin movimiento extra (la anulación ya retira el cobro del esperado), pero exige ese efectivo. Caja del cobro **cerrada**: sale de la caja abierta elegida (`caja_devolucion_id`), o la del cajero original, o la de quien anula, como salida `devolucion_anulacion`. Sin caja o sin fondos, **no se anula**. Los dólares eligen caja igual | Permitir la anulación y dejar el faltante al arqueo |
| 33 | Extracto bancario negativo (commit 17) | Se acepta (cuenta sobregirada); la conciliación **sigue exigiendo diferencia 0.00** y no contabiliza la diferencia | — |
| 34 | Prueba del aborto de 000002/000003 (#10) | Hecha sin tocar el esquema real: segunda conexión con prefijo `zz_f3mig_` a `salon_erp_test` (el usuario de pruebas no puede crear tablas `TEMPORARY`); las tablas de la prueba se crean y se borran | Restaurar una copia de la base con duplicados |
| 35 | Pruebas `RefreshDatabase` con datos de entrada nuevos (no corridas, bandera en 0) | `AccesoFinanzasContadorTest` (el contador abre caja de C$ 1,000 antes del gasto), `CadenaSuministroApTest` (caja del admin con C$ 5,000), `NominaCorridaTest` (cuenta `1.1.2.1` con saldo). Ninguna aserción cambió | — |

## Fase B (clasificación por tipo), 2026-12-23

Detalle en `PLAN-BLOQUE-B.md` §6. Ningún total cambió (prueba de equivalencia y foto de `salon_erp` idéntica antes y después).

| # | Duda | Opción elegida (conservadora) | Alternativa |
|---|---|---|---|
| 36 | Las cuentas `7.x` son `tipo = gasto`, pero hoy tienen su propio total («otros egresos») en resultados y panel | **Conservar el total propio.** Se reconocen por pertenecer al grupo de la clave nueva `grupo_otros_egresos` (hoy `7`) de `config/cuentas.php`, no por el prefijo. No se agregó ninguna cuenta ni código | Pasarlas a gastos de operación (cambia la utilidad operativa y los KPI del panel: prohibido por el encargo) |
| 37 | Signo: el plan decía «el signo de la naturaleza» | **Signo de la clase** (`ClaseCuenta::signo`): activo, costo y gasto DEBE − HABER; pasivo, patrimonio e ingreso HABER − DEBE. `4.5` y `3.3` siguen restando dentro de su grupo | Signo de la naturaleza (cambiaba el total de ingresos y de patrimonio) |
| 38 | Orden de la lista de cuentas de gasto del formulario de gasto contable y de la cuenta inicial de caja chica | `orderBy('codigo')` explícito (antes dependía del orden del `LIKE` sobre el índice). Mismo resultado con el catálogo actual (`6.1`) | — |
| 39 | `AccountingCatalogueInventory` y el adaptador de `AccountingReportExtractor` siguen leyendo el prefijo | **Sin tocar**: son herramientas de diagnóstico que describen la clasificación heredada a propósito; sus pruebas están en error de baseline | Pasarlas a `ClaseCuenta` en el bloque C |
| 40 | `AccountingReportCharacterizationTest::test_alternative_codes_are_omitted_by_results_and_misclassified_by_balance` fija el comportamiento anterior (códigos atípicos omitidos) | **Sin tocar** (error de baseline: fixture sin usuario sembrado). Cuando el propietario la haga correr, fallará por diseño y habrá que actualizarla a la clasificación por tipo. `ClasePorTipoNoPorPrefijoTest` fija el comportamiento nuevo | Reescribirla ahora sin poder ejecutarla |
| 41 | Vista del balance de la demo | Portada **solo la vista** (mismas variables; se corrigió de paso el `<h3>` mal cerrado, que es lo que trae la demo). Compilado con Vite porque una clase de Tailwind no estaba en el CSS | — |

## Fase D (documentos), 2026-12-23

| # | Duda | Opción elegida (conservadora) | Alternativa |
|---|---|---|---|
| 42 | Destino de `utilidades_acumuladas` en el oficial | `3.1.2` Utilidades Retenidas, como dijo el contador (`RESPUESTAS-CONTADOR.md` §1), aunque la clave se llame «acumuladas» y exista `3.1.3` Utilidades Acumuladas | `3.1.3` |
| 43 | `grupo_otros_egresos` en el oficial (sin clase 7) | Se deja la decisión al bloque C. Sin el grupo, `ClaseCuenta` devuelve vacío y todo gasto queda en gastos de operación (la utilidad neta no cambia) | Apuntar la clave a un grupo del oficial |
| 44 | Saldos iniciales sin módulo (activos fijos, préstamos, tarjetas, impuestos, retenciones) | **Partida de apertura** por línea, con referencia externa, ligada al asiento `APE-*`; no se inventan documentos de módulos que no existen | Una sola línea por cuenta sin detalle |
| 45 | Comisiones, sueldos y propinas pendientes al corte | Propuesta: **cortar con la nómina pagada y las propinas entregadas**. Si quedan, propina de apertura en `tips` (la nómina la liquida); los sueldos devengados, a `2.1.4.1` por asiento manual. Nunca `ComisionGenerada` sintéticas | Comisiones de apertura para el wizard |
| 46 | Préstamo bancario de corto plazo | El oficial no tiene cuenta de movimiento para él (`2.1.3` es agrupadora con solo las tarjetas): **se pide al contador** una subcuenta; mientras tanto, esa partida se rechaza | Cargarlo en `2.2.1` |
