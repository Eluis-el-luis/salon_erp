# LAB-W14-R2A-I — Contención de demostración y espejo F1c

Fecha: **2026-12-04**. Autoridad: LAB-W14-R2A-I y DEC-12, sin modificar su política económica. **Espejo corregido y contención PHP implementada para entradas y conexiones administradas. La frontera NO está operativa ni acredita exclusividad de fondos. F1c permanece deshabilitada.**

Resultado final aislado: **135 casos / 671 aserciones, cero fallos**. Se modificaron **22 archivos existentes** y se agregaron contratos, coordinador y pruebas. **Sin SQL, conexión a bases, migraciones, DDL, compras, ventas o reembolsos reales.** No se registró un proveedor CashRefundAuthorization ni un adaptador operativo CashDemoAuthority. No se inicia R2B.

## 1. Reconocimiento, fuentes y archivos

Se verificaron los hallazgos de [R2A](LAB_W14_R2A_FRONTERA_FONDOS.md), su [catálogo de escritores](../tests/LabWindows/w14-r2a-writers.json) y el [inventario sellado](lab-w14-r2a/inventory-verified.json), junto con AGENTS.md, [R1B](LAB_W14_R1B_FINALIZACION_ESQUEMA.md), [F1c](H04_F1C_REEMBOLSO_DOCUMENTADO_IMPLEMENTADO.md), [F1b SQL R2](LAB_W13_R2_INTEGRACION_FUNCIONAL_F1B.md), [decisiones](DECISIONES_PROVISIONALES_PROTOTIPO.md) y [matriz](MATRIZ_DECISIONES_IMPLEMENTACION.md). El mirror seguía exigiendo una línea por lado; los sumideros no tenían una frontera común. No se realizó una auditoría general.

La [revisión reproducible final](lab-w14-r2a-i/review-final.json) contiene los **22 pares de hashes antes/después**, hashes de archivos nuevos/modificados, matriz C, versión/huella del protocolo y resultados JUnit. `review.json` conserva una revisión intermedia anterior al negativo de PDO de lectura alternativo; no se utiliza como sello de la versión final. No se usó Git para reconocer o modificar cambios.

Archivos existentes modificados:

| Archivos | Cambio focalizado |
| --- | --- |
| app/Services/CashRefundService.php | Multiconjunto completo de espejo, netos en centavos y contraste con pagos; entradas Sale/Refund y fondo acreditado |
| app/Services/CashRefundFunds.php | Contexto/fondo para consultas/locks, apertura ligada al modelo recién creado y cierre exacto |
| app/Services/CashRefundGate.php | Exige además contexto de demostración activo; un proveedor anterior y flag ya no bastan |
| app/Services/LibroPagosService.php | Entrada Sale acreditada; rechaza venta heredada durante demo |
| app/Http/Controllers/VentaController.php | Entradas store/anular por operación; documentos sin marcador rechazados durante demo; cobrar heredado denegado |
| app/Http/Controllers/CajaController.php | Entradas Open/Position/Close; rechaza turno tradicional durante demo; cierre F1c exacto; usa selector tradicional segregado |
| app/Models/SesionCaja.php | ultimaCerradaTradicional: excluye cierres prospectivos sin exigir nuevas columnas en el SQL de una base aún no migrada |
| app/Providers/AppServiceProvider.php | Singleton inactivo y callbacks de ConnectionEstablished/Eloquent; no registra autoridades o capacidad F1c |
| app/Services/PagoProveedorService.php | Denegación antes de validación, transacción o CxP |
| app/Http/Controllers/RetiroController.php | Denegación antes de validar/persistir retiro |
| app/Services/ContabilidadService.php | Guardas tempranas de las operaciones de fondos; Venta/REV/arqueo solo en contexto correspondiente; no cambia importes/cuentas/asientos |
| app/Services/CompraService.php, AprobacionService.php, NominaService.php | Denegación temprana de operaciones ajenas mientras la demo está activa |
| app/Http/Controllers/ContabilidadController.php, CajaChicaController.php, AdelantoController.php, RrhhController.php, AsientoManualController.php, BancoController.php, MesaCambioController.php | Guardas tempranas, sin incorporar sus movimientos al libro F1c |
| app/Services/DivisaService.php | Deniega entradas directas de divisas durante demo |

Nuevos archivos funcionales:

- `app/Contracts/CashDemoAuthority.php`: interfaz de evidencia, identidad, mutex, estado durable y autorización cerrada de consultas/modelos. **Sin implementación operativa registrada.**
- `app/Services/CashDemoBoundary.php`: ciclo de vida y guardas del coordinador.
- `app/Support/CashDemoScope.php`, `CashDemoContext.php`, `CashDemoOperation.php`: valores tipados e intención finita.

Nuevos archivos de ensayo: `tests/Support/CashDemoDoubles.php`, cuatro archivos en `tests/Isolated/H04CashDemoI/`, `tests/LabWindows/w14-r2ai-review.php`, este informe y evidencia propia en `docs/lab-w14-r2a-i/`. No se alteraron migraciones ni evidencias W01–W14-R2A.

## 2. Espejo contable corregido

`CashRefundService::mirror` conserva primero el **vector completo de cada asiento**, con tuplas `(cuenta, moneda, debe, haber)`, intercambiando lados únicamente en el vector esperado. La ordenación compara multiconjuntos: **no agrega líneas ni elimina duplicados**. Faltantes, duplicados o desgloses diferentes con el mismo neto no equivalen al espejo original.

Se mantienen referencia/venta, número ING/REV-ING, estado contabilizado y cuadre exacto en centavos. Se comprueba moneda NIO en ambos vectores. Se elimina solamente la suposición de una línea de Caja por asiento y se calcula su neto firmado con CashRefundMath, sin floats nuevos.

El método relee con lock los pagos originales de esa venta y utiliza `CashRefundMath::payments`, incluyendo venta/sesión, efectivo NIO, tasa, montos y vuelto. Requiere:

```text
neto(pagos − vuelto) = amount
neto Caja original  = amount
neto Caja inversa   = −amount
vector inverso     = espejo exacto del vector original, con igual multiplicidad
```

Ejemplo ahora admitido por el método real:

| Cuenta | Original debe | Original haber | Reversa debe | Reversa haber |
| --- | ---: | ---: | ---: | ---: |
| Caja, cobro | 250,00 | 0,00 | 0,00 | 250,00 |
| Caja, vuelto | 0,00 | 50,00 | 50,00 | 0,00 |
| Ingreso | 0,00 | 200,00 | 200,00 | 0,00 |
| Total | **250,00** | **250,00** | **250,00** | **250,00** |

Caja original neta +200, inversa −200. **No se crea un asiento adicional, gasto o segundo crédito de reembolso.** El validador solo lee y no reescribe originales/inversos.

## 3. Pruebas monetarias y lógica real

[MirrorTest](../tests/Isolated/H04CashDemoI/MirrorTest.php): **18 casos / 56 aserciones**. Incluye cobro exacto, cobro/vuelto y varias líneas legítimas; negativos de faltante, duplicado, importe modificado, cuenta inversa equivocada, cuenta original e inversa ajena al fondo, moneda inversa/ambos asientos distinta, referencia incorrecta, descuadre, vector distinto con igual neto, crédito adicional a Caja, neto de pagos incorrecto, otra venta y otro fondo. Todos conservan el snapshot de filas del doble.

Se ejercita el **método privado real** mirror mediante Reflection. Además un caso utiliza **ContabilidadService::contabilizarVenta y reversarVenta reales**: sus ramas de cobro/vuelto y el emisor de líneas inversas producen dos asientos y seis líneas, y el mirror real las acepta.

Límite de ese caso: período/catálogo/moneda, resumen comercial sin costo y agregación de cuadre son dobles explícitos; la persistencia es UnitInventoryMemory. No se afirma que se haya ejecutado el motor contable completo, MySQL, resolución real de cuentas o contabilización de costo en ese caso. Las regresiones F1b se ejecutaron por separado.

## 4. Perímetro implementado y condición cerrada

La frontera solo se puede armar en `testing`, con opt-in **`salon.cash_refund.demo_boundary_enabled === true`**, autoridad tipada explícita y transacción Laravel inicialmente cero. La clave no se habilitó en configuración empresarial: su valor por omisión es false. H03/H04-B/H06 activos impiden armarla.

La autoridad entrega `CashDemoScope`, no el request: UUID/esquema/endpoint/datadir autorizados, connection ID, sesión, propietario, corrida, versión y huella exacta del protocolo. El coordinador captura **el objeto Connection y su PDO**; rechaza closures de conexión perezosa, transportes sustituidos o un PDO de lectura alternativo, también si se añade después de armar. Los campos SQL del scope deben ser acreditados por `authority->verify`, no se presentan como verificación real por el solo formato de la estructura.

El contexto privado añade operación, actor, estado y dueño de la transacción. Su identidad interna no se obtiene aceptando un objeto del cliente; `requireContext` solo devuelve el que creó el coordinador. El API admite únicamente el enum Open, Sale, Refund, Position y Close. Crear un CashDemoContext ajeno no lo instala. El actor de entrada debe coincidir con el propietario autenticado del scope.

Para apertura, sessionId=0 significa **ninguna sesión histórica**. Solo Open es admisible en ese estado. Después del INSERT, `recordOpenedSession` exige modelo recién creado/propietario/versión y liga el ID real mediante `openedScope`, conservando los otros campos. Un fallo tras ese cambio deja el perímetro en draining para no reutilizar una identidad revertida o incierta. No se predice un AUTO_INCREMENT ni se convierte historia.

**No hay proveedor CashRefundAuthorization operativo ni implementación real CashDemoAuthority.** Por tanto, el código normal no puede usar esta infraestructura para habilitar F1c. Los dobles de autoridad existen únicamente bajo tests y no son una prueba de UUID, privilegios, estado durable o exclusión externa.

## 5. Entradas y sumideros

### Entradas

Las rutas C llevan rechazo temprano antes de validación/locks/mutaciones cuando la frontera está activa. Las A exigen el contexto correcto; documentos sin marcador o sesión incompatible no caen a legado. Cobros heredados, compras preparatorias, gastos, retiros, nómina, asientos manuales, transferencias y divisas quedan denegados mientras se usa la demo. Las compras preparatorias a crédito se harán **antes** de armarla.

Fuera de demo las guardas retornan sin consultar SQL o cambiar reglas económicas. No se reatribuyen movimientos C al fondo. Contabilidad conserva sus importes, cuentas, fuentes, comisiones y asientos; solo añade comprobaciones de frontera.

### Modelos

AppServiceProvider instala listeners de `eloquent.saving`, `deleting` y `restoring`, con la frontera inicialmente inactiva. Durante demo exigen conexión/contexto/transacción exterior y `assertModel` sobre el modelo/evento/atributos reales. Se probaron directamente Pago, SesionCaja y DetalleAsiento. No basta tener un ID o nombre de tabla permitido.

### Consultas de Laravel

Se instala `beforeExecuting` en conexiones ya administradas y nuevas mediante ConnectionEstablished. ORM, query builder, statement/affectingStatement/unprepared que pasan por `Connection::run` quedan sujetos al callback **antes del transporte**.

Mientras la frontera está activa, todas esas consultas requieren el mismo contexto/PDO y un contrato de `assertQuery` sobre **operación, SQL, bindings y fuente**. Se rechazan DDL, múltiples sentencias, comentarios y verbos no admitidos. Escrituras y lecturas con locks exigen transacción exterior. Una escritura posterior a un commit prematuro también se rechaza. Este filtro no es un parser SQL general ni concede autoridad por el nombre de una tabla.

**Dependencia pendiente:** el contrato cerrado de fuentes/consultas de MySQL real debe implementarse en el adaptador verificado. No se agregó una lista amplia de tablas que autorice silenciosamente cualquier INSERT/UPDATE. El doble de pruebas solo acepta tuplas exactas declaradas y rechaza el resto.

### Límites ineludibles de esta entrega

`PDO::exec/prepare` llamado directamente no atraviesa esos hooks. Tampoco una Connection construida y usada fuera del gestor/evento/attach está necesariamente cubierta. Quitar deliberadamente el dispatcher/hook o ejecutar PHP arbitrario con las mismas credenciales tampoco es un caso protegido por el framework. **No se declara cobertura de esos sumideros.** Son bloqueos hasta su exclusión técnica en el perímetro de ejecución; no se sustituye esa prueba por el testigo de memoria.

## 6. Matriz de implementación de los 19 grupos C

La matriz completa está en [review-final.json → C_matrix](lab-w14-r2a-i/review-final.json), derivada del catálogo R2A inmutable. Para todos: la guarda es real en el método público, la dependencia es Connection/PDO/contexto, el resultado durante demo es rechazo, y la prueba parametrizada la invoca **sin contexto y dentro de un contexto Sale**. Se usan argumentos tipados y constructores de infraestructura omitidos cuando no son necesarios para alcanzar la primera guarda; no se reemplaza el método de negocio por un doble que rechace.

| Grupo | Entrada pública y escritura pertinente | Guarda aplicada | Prueba / limitación residual |
| --- | --- | --- | --- |
| C01 | VentaController::store → venta/pagos | Contexto Sale + marcador F1c; sin marcador rechaza | Dataset C01; escritura posterior exige manifest SQL real pendiente |
| C02 | AprobacionService::aprobarVenta → inventario/pagos/asientos | Rechazo temprano | C02; no cambia payload retenido o contabilidad |
| C03 | VentaController::cobrar → pagos/COB | Rechazo temprano | C03; no permite añadir sesión a un cobro histórico |
| C04 | VentaController::anular heredada → físico/REV | Contexto Refund + marcador; sin marcador rechaza | C04; F1a/F1b/V2 conservadas fuera de demo |
| C05 | PagoProveedorService::registrar → recibo/saldo/PXP-PAGO | Rechazo antes de CxP o transacción | C05; llamada directa también rechaza |
| C06 | RetiroController::store → retiro/RET | Rechazo antes de validación/escritura | C06; no se reescriben patrimonio o importes |
| C07 | contabilizarGasto y ContabilidadController::storeGasto → GST | Ambos rechazan temprano | C07 y caso directo; cuenta válida no acredita fondo |
| C08 | CajaChicaController::index/store → fondo/movimiento/CCH | Rechazo de ambas entradas; contabilizarGastoCajaChica también | C08; no convierte caja chica al libro F1c |
| C09 | CompraService::registrarFactura/aprobarFactura → compra/COM | Rechazo temprano, también en contabilizarFacturaCompra | C09; crédito preparatorio fuera del período armado |
| C10 | CompraService::anularFactura → inventario/CxP/REINV-COM | Rechazo temprano y contable | C10; no atribuye reembolso de proveedor |
| C11 | NominaService::procesar → colilla/NOM | Rechazo temprano y contabilizarColillaNomina | C11; sin cambios de tasas/cuentas/absorción |
| C12 | NominaService::anular → fuentes/REV-NOM | Rechazo temprano y reversarColillaNomina | C12; no inventa recepción de dinero |
| C13 | ContabilidadService::contabilizarNomina legacy | Rechazo antes de consultas | C13; método público directo contenido |
| C14 | AdelantoController::store/destroy → advance/CXC | Rechazo temprano; contabilizarAdelantoCXC también | C14; no introduce recuperación o política nueva |
| C15 | Propinas RRHH / contabilizarRegistroPropinas | Rechazo en ambas entradas | C15; custodia no se considera fondo segregado por su cuenta |
| C16 | AsientoManualController::store/reversar → MAN/REV | Rechazo antes de datos; hook de modelo/Connection | C16; seleccionar Caja por ID no evita el límite |
| C17 | Contabilidad directa de transferencias/cambio/venta/cobro/nómina/REV | Ajena rechaza; Venta/REV solo en Sale/Refund acreditados | C17; assertQuery de fuente real todavía pendiente |
| C18 | Apertura/cierre históricos, contabilizarArqueo | Entradas acotadas a Open/Close; turno heredado rechaza; ARQ F1c no permite diferencia | C18; cambios de selector descritos abajo |
| C19 | DivisaService directo, Pago/SesionCaja/DetalleAsiento, query builder/raw | Divisa rechaza; eventos/hook para conexiones administradas | C19 + pruebas de sumidero; **PDO directo y conexiones no adjuntas no cubiertos** |

Los B con depósitos, transferencias y cambio también llevan denegación temprana en sus controladores durante demo, para no ampliar el alcance con una exclusión condicional. Los períodos/catálogos/operaciones no reconocidas no obtienen una autorización SQL por omisión; el adaptador deberá excluirlas o rechazarlas. No se reclama una auditoría exhaustiva de integraciones fuera del catálogo.

## 7. Orden de locks y ciclo del contexto

`arm` exige transacción cero y autoridad; adquiere coordinador con timeout **5**, verifica posesión y solicita transición durable a armed. El adaptador real deberá drenar escritores anteriores y fijar estado compartido; no existe aquí una implementación que finja hacerlo en MySQL.

`execute` exige armado, ninguna operación anidada y transacción cero. Revalida identidad, adquiere el coordinador **antes** de llamar al caso de uso y crea contexto. El controlador/servicio existente conserva el dueño de la transacción exterior; el coordinador no inserta commits de negocio. Se exige nivel cero al retornar. Ante excepción revierte niveles Laravel pendientes y limpia contexto; libera solo tras finalización exterior. Un fallo de liberación deja draining.

Orden mantenido: coordinador → usuarios → sesión X → venta/documentos/pagos → artículos/lotes/fuentes → asientos. No se adquiere un nuevo mutex después de una CxP, banco, venta o artículo sin contexto previo: esa entrada rechaza. No se mantiene una fila bloqueada desde un PDO coordinador independiente.

PDO sustituido o reconexión invalidan la capacidad; el reconnector de esa conexión de ensayo rechaza. La conexión debe ser privada y descartable: no se reutilizará como conexión empresarial al terminar. No hay reintentos comerciales automáticos.

`close` solicita draining y closed bajo coordinador. El adaptador **debe comprobar el cierre/evidencia de la sesión real**, no aceptar la transición por una bandera. El cierre del perímetro y el arqueo de la sesión son actos diferentes. Pérdida de proceso, estado durable, resultados inciertos y cleanup real quedan pendientes de SQL.

La implementación de acquire/assertHeld/release/transition es deliberadamente una dependencia tipada sin adaptador operativo. Los tests ejecutan el ciclo real del coordinador con un backend de memoria: **no se ejecutó GET_LOCK ni se demostró una espera MySQL**.

## 8. Sesiones tradicionales y conteo único

`SesionCaja::ultimaCerradaTradicional` recorre el cursor ordenado de cierres y devuelve solo uno cuyo marcador es NULL/ausente. Las dos rutas de apertura automática de Caja lo utilizan. No se hereda un cierre F1c de otro usuario. La selección no menciona columnas F1c en SQL, para conservar compatibilidad con tablas empresariales donde esa migración todavía no se instaló.

Las sesiones antiguas no se marcan ni se convierten. Fuera de demo se conserva el régimen de arqueos tradicionales. Dentro de F1c, Caja sigue consumiendo **CashRefundFunds::position**, que incluye cobros originales y resta cada comprobante recorded una vez, sin sumar REV-ING. Un prepared hace fallar la posición antes de actualizar el cierre. `requireExactClose` rechaza diferencia antes de persistir el cierre o emitir ARQ. contabilizarArqueo mantiene también la comprobación de fondo/contexto y diferencia cero.

Se probaron el selector real con cursor de lectura doble, la regla real de cierre exacto y la proyección real que rechaza prepared. No se ejecutó una apertura/cierre SQL o HTTP completo.

## 9. Pruebas ejecutadas y alcance real

PHP **8.3.30**, `-n`, solo mbstring adicional, bootstrap aislado `tests/Support/h04-f1a-bootstrap.php`, cero drivers PDO. Sin `.env`, bootstrap empresarial, TestCase histórico, Artisan o suite general. Cada archivo se seleccionó explícitamente y corrió en un proceso propio.

| Archivo / resultado final | Casos | Aserciones | Fallos |
| --- | ---: | ---: | ---: |
| BoundaryTest | **36** | **177** | 0 |
| MirrorTest | **18** | **56** | 0 |
| CashRefundBoundaryFlowTest | **22** | **93** | 0 |
| TraditionalSessionTest | **1** | **3** | 0 |
| Regresión F1b UnitInventoryTest | **32** | **154** | 0 |
| Regresión F1a H04LegacyContainmentTest | **22** | **158** | 0 |
| Regresión H04V2RoutingContainmentTest | **4** | **30** | 0 |
| **Total final** | **135** | **671** | **0** |

Evidencia: [frontera final](lab-w14-r2a-i/boundary-verified.xml), [espejo](lab-w14-r2a-i/mirror.xml), [flujo final](lab-w14-r2a-i/flow-verified.xml), [sesión](lab-w14-r2a-i/traditional.xml), [F1b](lab-w14-r2a-i/f1b.xml), [F1a](lab-w14-r2a-i/f1a.xml), [V2](lab-w14-r2a-i/v2.xml). `boundary.xml`, `boundary-final.xml` y `flow.xml` conservan ejecuciones intermedias aprobadas; no se suman otra vez.

BoundaryTest ejerce **el código funcional real del coordinador y AppServiceProvider**, eventos de modelos y `Connection::run/beforeExecuting` de Laravel. El transporte final se reemplaza por ProbeConnection/NoIoPdo, sin driver. Se verifica rechazo antes de ese transporte: sin contexto, otra conexión/fondo, contexto falso, operación no admitida, fuente/modelo/bindings distintos, SQL unprepared, ORM directo, escritura sin transacción o posterior a commit, mutex tardío, fallo/liberación e invalidación. Los 19 C se invocan de verdad en ambas situaciones de contexto. Incluye exclusión H03/H04-B/H06 y opt-in insuficiente por sí solo.

CashRefundBoundaryFlowTest es una **copia adaptada de fixtures aislados**, sin modificar el archivo histórico F1c. Añade el contexto real con evidencia de memoria y ejerce dominio F1c/F1b, replay, conflictos, saldo insuficiente, sesión cerrada, negativos y fallos posteriores a escrituras simuladas. **UnitInventoryMemory sobreescribe las operaciones SQL y no demuestra los hooks de transporte**: esa capa tiene sus pruebas separadas con ProbeConnection. La emisión contable de esta copia usa el doble declarado; el caso de emisor real está en MirrorTest.

No se sustituyó una guarda empresarial ausente por un servicio que siempre rechaza: las entradas y hooks probados son código funcional modificado. La autoridad de memoria, en cambio, **no acredita SQL/locks/perímetro** y solo tiene listas de consulta/modelo exactas para sus fixtures. No se registra como proveedor de negocio.

Correcciones exclusivas del arnés durante desarrollo: objeto auth inicial no cumplía Factory/Guard, un Request de reflexión necesitaba constructor, y la firma del cursor doble requería fetchUsing. Se corrigieron antes de las ejecuciones finales; esos errores no fueron fallos SQL o económicos. No se ajustaron los netos/vector esperados ni se alteraron servicios para ocultarlos. Lint de los 27 archivos PHP funcionales nuevos/modificados pasó.

Las regresiones conservan F1a, F1b sin F1c y el encaminamiento V2 sin fallback. No se atribuye cobertura HTTP, PIN empresarial, locks InnoDB reales, SQL externo o exclusividad física a estos resultados.

## 10. Preservación

La revisión offline comparó el baseline local R2A de **894 archivos**: **872 conservan hash exacto**; **22 cambios autorizados** se enumeran con sus hashes antes/después en review-final.json. No se presenta ese baseline entero como inalterado: las fuentes funcionales intervenidas cambiaron expresamente por esta autorización.

El catálogo R2A conserva SHA-256 `8d778ed3bb100a937f94ea41d6564837871b0ea5488f0f45c97971a99179c91c`. No se modificaron migraciones, documentación, JUnit o marcadores W01–W14-R2A. Se agregaron solo pruebas/evidencia propias de esta fase. Configuración empresarial y políticas permanecieron sin cambios.

No se leyó `.env` o credenciales, ni se accedió a salon_erp, salon_erp_test, salon_erp_bootstrap_check o salon_lab_core. No se operó Laragon, servicios, datadirs o Git. Las 742 filas y la diferencia histórica W11 **C$37,50** se citan desde evidencia previa; no hubo una nueva lectura SQL, reparación o backfill.

## 11. Seguridad externa y bloqueos pendientes

**La frontera no puede considerarse operativa.** Pendientes concretos:

1. **Adaptador real CashDemoAuthority**: verificar PDO/MySQL real, UUID/version/datadir/puerto/esquema, usuario/grants/roles, schema/constraints F1b/F1c, versión/huella y fuentes del código, estado durable y sesión. No basta construir el scope.
2. **Contrato real de consultas/modelos y fuentes**: validar bindings, identidad documental y atribución de todos los INSERT/UPDATE/DELETE/read-lock del flujo autorizado; no reemplazarlo por una lista de tablas. Los callbacks están implementados, ese verificador SQL aún no.
3. **Coordinación compartida entre procesos y transición durable**: demostrar acquire/release, timeout, drenaje y verificación de poseedor, cambio armado/drenando/cerrado, cierre y recuperación tras caída. El singleton PHP no contiene a otro proceso desarmado.
4. **Exclusión efectiva de writers no administrados**: PDO directo, conexiones construidas sin attach, SQL externo, credenciales DML compartidas, workers/HTTP/CLI desconocidos y administradores. No existe una prueba de exclusión de esos canales en esta fase.

La intervención posterior deberá inventariar procesos PHP capaces de escribir, dueño/PID/parentesco/ejecutable/huella/corrida, cuentas y conexiones autorizadas y conexiones desconocidas. Usar credenciales privadas por stdin y observador mínimo; no basta ver un instante sin otra conexión. La presencia de un writer no atribuible, transportes diferentes, cambios de código/grants/schema o estado incierto invalida capacidad y mantiene el fondo cerrado. Terminación/cleanup solo sobre procesos propios acreditados y bajo autorización pertinente.

No se pretende impedir a un administrador o a PHP/SQL hostil con credenciales válidas mediante estas guardas. Tampoco se infiere que 1.1.1 sea una caja física compartida o que una cuenta diferente implique dinero separado. El perímetro lógico de demostración y la custodia física empresarial requieren evidencias distintas.

## 12. Plan SQL y entrada a LAB-W14-R2B

**No ejecutado ni iniciado.** La condición de entrada no es habilitar un flag:

1. Autorizar y completar los adaptadores de evidencia/transporte/estado y el contrato cerrado de consultas, con revisión de fuentes y negativos aislados. Si no puede excluirse un sumidero, mantener la capacidad cerrada o autorizar una contención adicional concreta.
2. Preflight exclusivo de la instancia aprobada y preservación W01–R2A-I; no asumir PID, grants o filas sin comprobarlos. Sin DDL adicional por esta implementación.
3. Validar coordinador primero sin negocio: proceso/Connection/PDO reales, adquisición antes de locks, timeout, liberación tras commit/rollback exterior y ausencia de reconexión/reintentos. Named lock y espera de fila InnoDB son evidencias diferentes.
4. Demostrar rechazo de todos los C y de accesos ORM/query builder/unprepared no acreditados desde las conexiones pertinentes, con observador independiente. Acreditar o excluir específicamente PDO directo y procesos externos; no marcar esos puntos como aprobados por los 19 tests PHP.
5. Solo con perímetro probado, preparar proveedor CashRefundAuthorization **de laboratorio**, no empresarial, ligado a la identidad y testigos reales. Preparar compras a crédito antes de armar; luego ejecutar el flujo nuevo 250−50−200 con comprobante único, espejo desglosado exacto, restitución F1b, disponibilidad/cierre cero.
6. Probar replay/conflicto, fondos/PDO incorrectos, prepared, cierre con diferencia, saldo insuficiente, fallos tras físico/comprobante/salida y rollbacks reales. Después, carreras autorizadas reembolso/cierre y doble reembolso, registrando esperas, orden, persistencia y cleanup.
7. Comparar preservación/grants y cerrar la capacidad temporal; no iniciar F2/H03 o F3/H06.

**Estado técnico:** espejo corregido y contención del perímetro Laravel preparada/probada en aislamiento; adaptadores y exclusión externa pendientes. **F1c no está habilitada ni integrada funcionalmente en MySQL por esta fase.**
