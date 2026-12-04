# SGA-ERP-F1C — Reembolso documentado y fondo operativo prospectivo

Fecha **2026-12-04**. Autoridad: solicitud SGA-ERP-F1C y **DEC-12, SGA-ERP-DEC-01 v1.0**, sin modificar esa política. **Implementación prospectiva preparada y comprobada únicamente en aislamiento.** No se ejecutó SQL ni migración, no se conectó ninguna base, no se habilitó negocio ni se efectuó una devolución empresarial real.

Resultado final: **28 casos F1c / 111 aserciones**, más regresiones seleccionadas **F1b 32/154, F1a 22/158 y encaminamiento V2 4/30**. **86 casos / 453 aserciones satisfactorias**, cero fallidas en las ejecuciones finales. Persistencia, locks, transacciones y emisor de espejos se representaron mediante dobles explícitos; no son evidencia MySQL.

## 1. Reconocimiento y decisión técnica

Se revisaron AGENTS.md, [DEC-12](DECISIONES_PROVISIONALES_PROTOTIPO.md#dec-12--reembolso-documentado-y-fondos), [matriz](MATRIZ_DECISIONES_IMPLEMENTACION.md), [F1b](H04_F1B_RESTITUCION_PROSPECTIVA_IMPLEMENTADA.md), [R2](LAB_W13_R2_INTEGRACION_FUNCIONAL_F1B.md), [H04-R](H04_R_DISENO_CORRECCION_VALORACION.md), contratos de Caja/Fondos/LibroPagos/Contabilidad y AC-04 de [habilitación/reversibilidad](AC_04B2B0_HABILITACION_REVERSIBILIDAD.md) y [reversa bancaria](AC_04B2B3A_REVERSA_BANCARIA_TEST.md). No se alteró su evidencia ni se reutilizó autorización bancaria para reembolsos.

Causas que impiden tratar la reversa actual como desembolso operativo:

- `pagos` no identifica la sesión que recibió el dinero. El cajero/fecha de `sales` permite una aproximación histórica, no atribución física inequívoca.
- `Venta::efectivoNioNeto` conserva los pagos, pero Caja/Fondos filtran ventas `pagada`. Al anular, el cobro desaparece de ese cálculo; restar además un comprobante duplicaría la reducción.
- `FondosService::efectivoNioDisponible` resta transferencias y compras de divisas, mientras el arqueo histórico usa apertura más cobros. No son el mismo contrato de disponibilidad.
- Caja declara un recurso físico compartido; hay escritores de Caja general sin sesión/fondo explícitos. El mayor global no acredita disponibilidad de un turno.
- El cierre histórico no tomaba un mutex de sesión. No podía darse por coordinado con una devolución concurrente.

Se prepara una **sesión nueva y exclusiva F1c**, pagos originales vinculados desde su registro y comprobante que es a la vez la salida operativa. No se crea otra tabla de movimientos de dinero ni se reutiliza el libro bancario. Se preserva el comportamiento histórico de los turnos no marcados; ningún turno/venta anterior se convierte automáticamente.

**Impedimento empresarial pendiente:** un proveedor futuro debe acreditar que el fondo identificado no comparte efectivo con escritores sin atribución operativa. Nómina, gastos u otras salidas globales de Caja sin sesión no pasan a formar parte de este libro por inferencia. Mientras esa exclusividad no pueda demostrarse, no existe habilitación segura de F1c en negocio. La versión entregada admite exclusivamente `testing`, capacidad tipada y evidencia sintética; no se propone levantar ese bloqueo con una bandera.

## 2. Archivos funcionales

| Archivo modificado | Cambio acotado |
| --- | --- |
| `app/Http/Controllers/VentaController.php` | Descubre/bloquea el fondo antes de preparar una creación F1c; marca solo la venta nueva después de F1b. En `anular`, después del PIN real, despacha la solicitud F1c explícita al coordinador y conserva un único commit exterior. |
| `app/Services/UnitInventoryService.php` | Para una venta marcada F1c exige coordinación de reembolso, antes y después de releer la venta. No cambia valoración, fuentes, FIFO o emisión de reversas. F1b sin marcador F1c conserva su camino. |
| `app/Services/LibroPagosService.php` | Vincula el cobro/vuelto nuevo a la sesión acreditada; exige efectivo NIO y conciliación. Rechaza cobros heredados no trazados dentro de un fondo F1c. |
| `app/Services/FondosService.php` | No ofrece fondos F1c a transferencias/cambio heredados; resolver/disponibilidad heredados los rechazan. Conserva resolución de la cuenta de Caja existente. |
| `app/Http/Controllers/CajaController.php` | Apertura F1c explícita con evidencia y capacidad; protege contra turno paralelo marcado. Cierre adquiere mutex y usa la proyección F1c en centavos. Consulta de turno F1c usa esa misma proyección; el camino histórico permanece separado. |
| `app/Models/SesionCaja.php`, `app/Models/Pago.php` | Atributos prospectivos de sesión/evidencia y vínculo pago–sesión. Sin casts monetarios nuevos a float. |
| `app/Providers/AppServiceProvider.php` | Registra **solo el coordinador como servicio scoped** para compartir su contexto durante la petición. No registra proveedor de autorización ni capacidad SQL. |
| `config/salon.php` | `cash_refund.enabled=false`; F1b/H03/H04-B/H06 no se habilitan. |

Archivos funcionales nuevos:

- `app/Contracts/CashRefundAuthorization.php`: `assertFor(Connection)` y `assertFund(Connection, SesionCaja)`; exige prueba de conexión/esquema y del fondo real/exclusión de escritores no trazados. **No se entrega proveedor SQL.**
- `app/Services/CashRefundGate.php`: requiere testing, transacción F1b activa y proveedor tipado, además del opt-in F1c; rechaza combinación con puertas fraccionables/compartidas.
- `app/Services/CashRefundService.php`: creación prospectiva, identidad/replay, devolución atómica, cotejo del espejo y comprobante/salida.
- `app/Services/CashRefundFunds.php`: apertura acreditada, mutex, fuentes actuales y proyección de caja exclusiva.
- `app/Support/CashRefundMath.php`: centavos enteros, límite DECIMAL(15,2), cobertura de cobros/vuelto y saldo operativo.
- `app/Models/CashRefund.php`, `app/Models/CashRefundPayment.php`: comprobante y correspondencias de pagos con atributos permitidos explícitos.

No se modificaron `ContabilidadService::reversarVenta`, la autorización PIN, los servicios H03/H04-B/H06, FIFO, costos originales ni migraciones anteriores.

## 3. Contrato de creación y elegibilidad

La venta debe nacer mediante el flujo real con `unit_inventory_version=1` y solicitud explícita `cash_refund_version=1`, `refund_cash_session_id`. El servidor valida versión, acción `pagar`, ausencia de borrador, sesión abierta del actor, capacidad y contrato F1b. Los marcadores no se agregan al mass assignment de ventas del cliente. No se marca una venta antigua ni se hereda un turno histórico.

La sesión F1c nace con versión/evidencia de apertura, referencia de conteo, confirmación y actor, usando las reglas existentes de gestión manual de montos (`admin`/`contador`) y el PIN del controlador. No se importa automáticamente el cierre anterior como evidencia del nuevo fondo. Solo se registra en la modalidad de prueba sintética.

Pago original: uno o varios cobros **efectivo NIO**, tasa 1, importe original igual a `valor_nio`, y vuelto NIO conciliado. Todos los pagos/vueltos conservan su identidad y apuntan al mismo fondo; neto exacto igual al total positivo. No se admiten crédito no cobrado, USD, tarjetas, bancos, mixtos, parcial, diferido o fondo diferente.

La restitución física completa y las fuentes F1b se validan antes de confirmar el conjunto. Servicios, fraccionables, comisiones pagadas y partidas incompatibles siguen rechazándose por el contrato F1b; no se abre un fallback.

## 4. Modelo aditivo preparado, no instalado

Migración nueva: **`database/migrations/2026_12_04_000001_create_cash_refund_trace.php`**. Solo archivo, **no ejecutada**. Exige MySQL, ausencia de transacción, dependencias F1b y ausencia de instalación parcial. Una parada DDL futura requiere reconocer estado real; `down()` rehúsa borrar evidencia automáticamente.

| Objeto | Campos/garantías principales |
| --- | --- |
| `cash_sessions` | Versión F1c nullable y `fund_evidence` JSON nullable; CHECK de correspondencia. `f1c_open_owner` STORED identifica el usuario solo mientras un turno F1c está abierto; UNIQUE evita dos turnos prospectivos abiertos del mismo propietario. |
| `sales` | Versión F1c y sesión de cobro nullable; CHECK exige F1b versión 1 y sesión cuando hay F1c. UNIQUE compuesto id/sesión para referencias. |
| `pagos` | Sesión nullable con FK restrictiva; UNIQUE compuesto id/venta/sesión. Los pagos históricos permanecen sin atribución inventada. |
| `asientos_contables` | Índice UNIQUE aditivo id/referencia para FK compuesta; no cambia asiento o cuenta. |
| `cash_refunds` | UUID de operación UNIQUE, fingerprint SHA-256, venta UNIQUE, sesión, amount DECIMAL(15,2), moneda NIO, actor/supervisor, referencia/motivo, REV-ING UNIQUE, estado, delta operativo, fecha/evidencia de entrega y timestamps. |
| `cash_refund_payments` | Pago original UNIQUE y delta original firmado; FK compuestas al comprobante y al pago que obligan a concordar venta/sesión. Incluye también el vuelto. |

FK compuestas del comprobante relacionan venta/sesión y REV-ING/referencia de venta. Las FK de usuario/sesión y las restantes relaciones son RESTRICT, sin cascadas de borrado financiero. IDs BIGINT UNSIGNED, coherentes con las migraciones existentes de ventas, pagos, sesiones, usuarios y asientos. Importes DECIMAL(15,2), sin reducción de escalas existentes.

Estados del comprobante:

- `prepared`: importe positivo, moneda NIO, sin delta/fecha/evidencia de entrega.
- `recorded`: delta obligatorio **igual a −amount**, fecha y evidencia obligatorias.

CHECK exige esos contratos y signo; el detalle de pagos exige delta distinto de cero. UNIQUE por venta, UUID, REV-ING y pago original aporta protección durable contra doble salida; no depende solo de un flag. Suma exacta del detalle, contenido versionado de JSON, autoridad y cuentas se comprueban en servicio, sin atribuir a las FK garantías que no representan.

No hay backfill, datos iniciales, saldos inventados ni reasignación de documentos viejos. **La compatibilidad DDL efectiva, CHECK/UNIQUE/FK exigibles e índices compuestos queda pendiente de MySQL**, no acreditada por estos tests.

## 5. Caja y fondos: un solo conteo operativo

Con el mutex de sesión adquirido se realizan lecturas actuales compartidas de pagos/comprobantes y sus ventas, evitando basarse en un snapshot previo a la espera. Proyección:

```text
Disponible = apertura acreditada
           + cobros NIO vinculados a esa sesión
           − vueltos NIO vinculados
           − reembolsos recorded de esa sesión
```

Las ventas F1c anuladas **conservan sus cobros en esta proyección**. Se resta su comprobante una sola vez. No se suma/resta además el REV-ING, y no se reutiliza el filtro histórico `status=pagada`. La pantalla y el cierre F1c consumen la misma proyección; la conversión a float de la consulta es únicamente para presentación, no para validar disponibilidad.

Ejemplo aislado: cobro 250, vuelto 50, venta neta 200. Antes: 200 disponibles. Reembolso completo 200: saldo 0. El pago/vuelto original sigue intacto y no se crea otro crédito a Caja. El cierre no produce una diferencia ficticia por descontar dos veces la venta anulada.

Los fondos marcados se excluyen de los selectores heredados y su resolver/disponibilidad antiguos rechazan operaciones no acreditadas. Esto contiene transferencias/cambio que pasan por esos contratos. **No convierte los escritores globales sin sesión en movimientos de este fondo.** La autorización por fondo debe probar exclusividad real en el futuro laboratorio; la proyección no pretende ser el saldo global de Caja ni el inventario físico de un salón compartido.

El control de insuficiencia rechaza antes de la restitución. Su prueba aislada inyecta explícitamente una frontera de disponibilidad de C$100 ante una devolución de C$200; no fabrica un comprobante huérfano para conseguir ese caso. El libro exclusivo actual solo admite apertura/cobros/vueltos/reembolsos completos; ensayar agotamiento por otras salidas legítimas exige primero acreditar su escritor operativo. Esta limitación deberá mantenerse visible en la integración SQL.

## 6. Contabilidad, comprobante y evidencia de entrega

La autoridad del importe es el cobro original neto conciliado con el total, no un importe enviado por el cliente. El servicio obtiene los pagos, el fondo y los asientos del servidor. Campos de importe/origen libres se prohíben o no se utilizan; el cliente no elige lotes, costos, asientos o fondo de salida de una venta ya cobrada.

F1b emite su único REV-ING y REV-CMV mediante el servicio existente. F1c verifica:

- Original ING y REV-ING contabilizados y referidos a la misma venta.
- Vectores exactos de cuenta/moneda/debe/haber invertidos, con cuadre de ambos.
- Todas las líneas en NIO y una sola línea original de Caja con DEBE igual al neto cobrado, y una sola línea inversa con HABER igual al reembolso.
- Cuenta de fondos resuelta por `FondosService` (Caja existente), sin sustitución de código.

Luego vincula el comprobante al REV-ING. **No contabiliza otro gasto, 7.1 ni un segundo crédito a Caja.** El registro `cash_refunds.fund_delta` es la salida operativa leída por el libro, no un asiento adicional. Los pagos y asientos originales permanecen conservados.

La petición incluye UUID, referencia, destinatario, modo `synthetic`, confirmación de entrega y evidencia física F1b completa. La recepción de mercancía y la entrega de dinero son documentos distintos. Al finalizar se registra `delivery_evidence` versión 1 con actor/supervisor, destinatario, referencia y fecha, **`mode=synthetic`, `business_verified=false`**.

Solo para la nueva venta F1c, `unit_return_evidence` pasa a `refund_disbursed=true` acompañado de su comprobante y esas etiquetas sintéticas. F1b sin F1c mantiene `false`. **La fila no prueba una entrega física empresarial**: el prototipo documenta una declaración confirmada del escenario. Producción requerirá comprobación operativa real y una habilitación separada; el código entregado no acepta modo `business`.

## 7. Atomicidad, replay y locks

La transacción exterior existente de `VentaController::anular` es dueña del commit/rollback. No se agregan commits al servicio F1c. Orden de aplicación:

1. Capacidad y petición; usuarios/autoridad compartidos ordenados.
2. Mutex de sesión/fondo, antes de venta/pagos/artículos.
3. Venta bloqueada, revalidación del hint, comprobante/identidad y pagos originales.
4. Disponibilidad y contrato completo; coordinación F1b.
5. Restitución/asignaciones, reversas y evidencia física mediante F1b existente.
6. Cotejo de REV-ING, comprobante `prepared` y enlaces de pagos.
7. Registro `recorded`, delta operativo y evidencia sintética de entrega.
8. Evidencia de reembolso en venta y cotejo de disponibilidad final; commit exterior.

El servicio scoped mantiene un contexto de coordinación durante F1b, liberado en `finally`. Una llamada secundaria a `UnitInventoryService::annul` sobre un documento F1c sin coordinador se rechaza. La contención F1a continúa en el servicio heredado. Si falta capacidad o falla cualquier validación, no se retorna a la rama antigua.

Una repetición con UUID/fingerprint idénticos devuelve el comprobante ya registrado, sin volver a tocar inventario, asiento o dinero. Otro UUID para la misma venta, o el mismo UUID con otra referencia/intención, se rechaza. Replay sigue exigiendo autoridad/capacidad; no es un mecanismo de reintento automático. Las restricciones SQL propuestas dan unicidad durable además del mutex; su ejecución real sigue pendiente.

Cierre: usuario antes de sesión y lectura actual del libro. Apertura: usuario exclusivo y turnos abiertos, más el UNIQUE prospectivo propuesto. Una segunda devolución contra el mismo fondo espera la sesión y relee disponibilidad. Se evita insertar un mutex de sesión después de adquirir artículos en el flujo de creación F1c. Las entradas heredadas a F1c se rechazan, y los casos incompatibles no pueden resolver una espera mediante fallback.

La compatibilidad con compra/anulación, dos reembolsos distintos, cierre concurrente, rangos/índices y el orden efectivo de locks **es diseño pendiente de regresión MySQL**. No se declara ausencia de deadlocks. No se añadieron reintentos comerciales.

## 8. Pruebas realmente ejecutadas

Nuevo archivo: `tests/Isolated/H04F1c/CashRefundTest.php`. Usa `tests/Support/UnitInventoryMemory.php` sin modificarlo, metadatos/filas en memoria y un emisor de espejos doble. La lógica F1c y restitución F1b es real, pero persistencia, locks y rollback son simulados. El caso de insuficiencia usa además un doble explícito de disponibilidad; no es evidencia de efectivo real.

Cobertura de los **28 casos / 111 aserciones** finales:

- Reembolso completo, efectivo NIO con vuelto conciliado, una salida y un comprobante; fuente intacta y cuatro asientos (dos originales/dos espejos, sin asiento extra).
- Replay idéntico sin escrituras y conflictos de UUID o intención sin otra salida.
- Disponibilidad insuficiente; sesión cerrada/incompatible o sin evidencia; pago mixto/USD/ausente; espejo incompatible; legado, comisiones pagadas, supervisor no autorizado, fraccionable y servicio.
- Falta de confirmación/referencia, importe del cliente y modo empresarial rechazados.
- Fallos centinela después de asignación física, después del comprobante y después del delta operativo; restauración conjunta en el doble y nivel final cero.
- Creación prospectiva sin convertir un modelo histórico, precisión de centavos, orden fondo antes de venta/artículos.
- Llamada directa F1b sin coordinación, F1a y escritores de fondos ajenos bloqueados.
- Puerta cerrada, proveedor ausente, fuera de testing/sin transacción y exclusión de H03/H04-B/H06.

Regresiones ejecutadas **en procesos separados**, como exige el test V2 que usa aliases de clases:

| Archivo | Casos | Aserciones | Resultado |
| --- | ---: | ---: | --- |
| H04F1c/CashRefundTest.php | 28 | 111 | Aprobado |
| H04F1b/UnitInventoryTest.php | 32 | 154 | Aprobado |
| H04F1a/H04LegacyContainmentTest.php | 22 | 158 | Aprobado |
| H04F1a/H04V2RoutingContainmentTest.php | 4 | 30 | Aprobado |
| **Total final** | **86** | **453** | **Cero fallidas** |

Comando base, sustituyendo solo el archivo explícito:

```powershell
& 'E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' -n `
  -d extension_dir=E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/ext `
  -d extension=mbstring vendor/phpunit/phpunit/phpunit --no-configuration `
  --bootstrap tests/Support/h04-f1a-bootstrap.php `
  tests/Isolated/H04F1c/CashRefundTest.php
```

Ese bootstrap exige CLI, `php.ini` ausente y **cero drivers PDO**. No carga `.env` o configuración histórica. No se ejecutó Composer test, Artisan, migrador o suite general.

Incidencias de preparación corregidas: ruta explícita de mbstring para PHP `-n`; atributos permitidos explícitos de los modelos para no pedir metadata SQL al doble; fixture de modelo nuevo con estado original correctamente sincronizado; balance de llaves de la rama de consulta de Caja detectado por lint. Una invocación agrupada F1b/F1a no era válida para V2 por sus aliases; se repitieron los tres archivos en procesos independientes, sin cambiar expectativas ni guardas. Las verificaciones finales de sintaxis de los archivos modificados/nuevos pasaron.

No se probaron el controlador completo de cierre/apertura con kernel/middleware, la interfaz, el emisor contable real o SQL. El PIN original se conservó y su regresión aislada F1a pasó; F1c no implementa una autorización PIN alternativa.

## 9. Preservación y límites

Solo código focalizado, migración nueva sin ejecutar, pruebas aisladas y este informe. Se comprobaron **77 hashes locales de documentos/evidencia histórica** contra el registro R2; el resultado R2 conserva SHA-256 **`8438BD7500C107941646C15CC4551E266F80A737A64CCCEF179CFDBA159EAF96`**. No se modificaron evidencias W01–W13-R2. Los cambios funcionales autorizados no se presentan como coincidencia con sus hashes de código anteriores.

No se accedió a `salon_erp`, `salon_erp_test`, `salon_erp_bootstrap_check` ni `salon_lab_core`. W11 no fue leído mediante SQL ni corregido. No se operó sobre Laragon, credenciales, Git, backups/restauraciones, seeders o políticas económicas. DEC-12 permanece v1.0, AP+VE, sin aprobación externa atribuida.

## 10. DDL e integración futura del laboratorio

Requerirá autorización independiente para reconocer el esquema real y aplicar **solo** la migración nueva revisada/adaptación aditiva equivalente, sin migraciones generales. Antes: identificar tipos e índices reales, ausencia de instalación parcial y compatibilidad con F1b. Después: revisar todas las FK compuestas/UNIQUE/CHECK, expresión generada, defaults y nulabilidad, y preservar filas/evidencia anteriores. No reconstruir ni backfillear ventas/pagos/sesiones.

Regresiones SQL necesarias:

1. Fondo nuevo con apertura constatada y proveedor tipado ligado al PDO/fondo, sin escritores alternativos; fuente de pago real a esa sesión.
2. Venta F1b/F1c nueva, con/sin vuelto NIO; retorno exacto y comprobante ligado al único REV-ING; caja/arqueo/mayor conciliados sin doble salida.
3. Negativos de contrato y FK/CHECK/UNIQUE efectivos; rechazo de disponibilidad insuficiente mediante fuentes operativas legítimas, sin fabricar historia.
4. Fallos después de restitución, comprobante y salida; escritor ve/observador no ve, rollback real y cero transacciones abiertas.
5. Dos solicitudes de la misma venta, dos reembolsos contra un fondo, devolución/cierre y compra/devolución, con dos procesos/PDO, esperas InnoDB, estado final y salida única.
6. Replay tras resultado incierto, fuentes y recibos originales conservados; F1a y F1b sin F1c siguen sus contratos.

**Condición de habilitación:** esquema íntegro, proveedor técnico específico con identidad/grants/constraints/fondo comprobados, exclusividad de escritores, opt-in versionado y evidencia SQL positiva de valor/fondos/rollback/concurrencia. El escritor entregado permanece limitado a testing sintético. Producción necesita además revisión de la identidad física del fondo, otras salidas sin sesión y proceso real de entrega, bajo autorización separada; no basta levantar flags o cambiar el nombre de una base.

La intervención termina en **F1c preparado y validado en aislamiento**, sin integración SQL automática ni inicio de H03/H06.
