# LAB-W06 — Integración SQL real H05: carrito, ventas y descuentos

**Completado: 136 aserciones aprobadas y cero fallidas en la ejecución final.** Venta de producto y aprobación de venta retenida mediante controlador y servicios reales, descuento conciliado, pago NIO, salida física, kárdex, ingreso/COGS y rollback InnoDB. Se conservó un fallo inicial del arnés por comparación del orden de claves JSON; se continuó sin repetir documentos. No se modificó código funcional ni se adoptaron decisiones AC-05.

Evidencia: [preflight](lab-w06/preflight.json), [DDL](lab-w06/schema.json), [preparación](lab-w06/prepared.json), [resultado completo](lab-w06/result.json), [fallo inicial conservado](lab-w06/harness-initial-failure.json). SHA-256 de resultado: `90EFDB4811CC9CD3FC5B45BD098D13B76287B874840D867EF7C6E59EE0C52317`.

## Identidad y preservación

| Comprobación | Resultado |
| --- | --- |
| Destino único | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Proceso / listener | Monitor 12736, hijo 12468; único listener `127.0.0.1:3317` |
| Objetos | Inicio: 17 tablas InnoDB / 26 FK. Final: 26 tablas / 42 FK |

Assert-LabServer comprobó rutas sin redirecciones, hashes, UUID de disco, argumentos y parentesco de procesos antes de SQL. LabIdentity confirmó versión, UUID, puerto, datadir, esquema, usuario, InnoDB, SQL mode estricto, roles, transportes y grants. Runtime conserva exclusivamente SELECT/INSERT/UPDATE/DELETE del esquema; observador, SELECT. Sin privilegios globales efectivos de ambos ni DDL runtime. Conexión Laravel única `lab`, PDO de lectura/escritura idéntico, reconexión prohibida y rechazo probado de una conexión alternativa.

El snapshot completo inicial coincidió con W05. Se validaron hashes de resultados locales/externos W01–W05 y, al final, cada fila previa por PK y todas sus columnas originales. Ningún valor previo cambió; las columnas añadidas a usuarios antiguos permanecen NULL. Las evidencias anteriores no se editaron. No se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`; tampoco se cargaron .env, bootstrap empresarial, TestCase o launchers históricos. Secretos DPAPI por stdin privado, sin argumentos ni registros. No se reinició MySQL ni Laragon.

## Dependencias y DDL mínimo

Se siguió [H05-R](H05_R_VALIDACION_CARRITO.md), VentaController::store, CarritoVentaService, AprobacionService::aprobarVenta, InventarioService, StockLedger, LibroPagosService, ContabilidadService y ComisionService. El flujo elegido es producto no fraccionable, comprador anónimo, sin cita/estilista, cobro exacto NIO. Se ejecutan las ramas reales que corresponden a ese caso; no requieren recetas, comisiones, divisas USD o CxC.

[w06-schema.sql](../tests/LabWindows/w06-schema.sql), SHA-256 `155c888f80250422b2d011714b3a48a473935b0fca5830d2479bb82a2e11a10e`, creó únicamente:

- `sales`, `sale_details`: importes DECIMAL(10,2), referencias FK, estados/auditoría de aprobación y payload JSON.
- `pagos`: monto/valor DECIMAL(15,2), tasa DECIMAL(15,6), enums y FK a venta.
- `cash_sessions` y `notifications`: precondición de caja y notificaciones reales de retención/aprobación.
- `clients`, `services`, `service_variants`, `appointments`: dependencias técnicas de FK; permanecen vacías y no implican cobertura de esos módulos.

Se añadieron `users.role` (enum vigente) e `is_active`, ambas nullable para conservar inertes los anclajes históricos que solo tenían id. No se alteró ningún constraint previo. Esta representación parcial no sustituye el esquema empresarial de autenticación. Las nueve tablas nuevas mantienen FK, índices y precisiones pertinentes al flujo; no se reconstruyó ninguna tabla, ejecutaron migraciones/seeders ni desactivaron FK.

El administrador solo otorgó/revocó ALTER temporal sobre `salon_lab_core.users` al provisionador; el DDL lo ejecutó este último. La revocación y sus grants originales exactos se verificaron antes del runner. No se otorgaron privilegios globales. El runner recibió únicamente runtime/observador.

## Fixtures y resultados

Corrida `LAB-W06-0001`: artículo 14, proveedor 5; actores nuevos 6001 (`recepcion`) y 6002 (`alvaro`), ambos con sesión de caja sintética abierta de apertura cero. Se usaron umbral por defecto versionado C$1 y rol supervisor `alvaro`, sin cargar configuración empresarial ni cambiar políticas. Fechas de dominio fijadas a `2026-12-02 15:00:00`, America/Managua.

El artículo se creó con existencia/volumen cero mediante InventarioController. CompraService registró compra a crédito 17, línea/lote 17 y CxP 17: **20 unidades × C$20 = C$400**, sin impuesto ni landed cost adicional. Kárdex 23 y `COM-00017`: D 1.1.4 / H 2.1.1 por C$400. La obligación permanece C$400; las ventas no la modificaron.

Se añadieron solo cinco nodos del catálogo versionado: `4`, `4.4`, `4.5`, `5`, `5.1` (ids 12–16). El descuento 4.5 conserva naturaleza deudora. Se reutilizaron caja 1.1.1 e inventario 1.1.4; no se inventaron cuentas, IVA o comisiones.

| Operación real | Documento y resultado | Bruto / descuento / neto | Stock / valor final |
| --- | --- | --- | --- |
| Venta cobrada, 2 unidades | Venta 1, detalle 1, pago 1, `pagada` | 200 / 20 / 180 | 18 / 360 |
| Retención, 3 unidades | Venta 2, detalle 2, `pendiente_aprobacion`; payload preservado | 300 / 30 / 270 | 18 / 360, sin pago ni asiento anticipado |
| Aprobación real de venta 2 | `pagada`, aprobador 6002, payload consumido, pago 2 | 300 / 30 / 270 | 15 / 300 |
| Reaprobación | Rechazo de dominio: documento ya pagado | Sin cambios | 15 / 300 |
| Cotización nueva, 1 unidad | Venta 3, detalle 3, `borrador` | 100 / 0 / 100 | 15 / 300; otras 24 tablas sin cambios |
| Descuento excedido | C$201 sobre bruto C$200, respuesta 422 | Sin documento/efectos | 15 / 300 |
| Precio manipulado | C$99 frente al catálogo C$100, respuesta 422 | Sin documento/efectos | 15 / 300 |
| Fallo posterior a escrituras | Venta 4 solo transitoria, respuesta 500 y rollback | 200 / 20 / 180 transitorios | 13 / 260 transitorios → 15 / 300 |

El carrito en preparación es el payload de solicitud; no existe un carrito SQL independiente en este recorrido. Su contenido/huella y sale_id quedan en evidencia. Esa huella es trazabilidad del arnés, no una clave idempotente empresarial. El precio unitario persistido fue siempre C$100; los descuentos monetarios de C$20/C$30 equivalen al 10% de cada bruto y no alteran ese precio. Se verificó el rechazo al superar el subtotal; no se presume cobertura exhaustiva de todos los límites H05.

## Inventario, pagos y contabilidad observados

El lote 17 conserva entrada 20 y termina disponible 15 a costo C$20. Sus salidas usan FIFO; con un solo lote no se demuestra selección entre varios lotes. Kárdex 24 enlaza venta 1, cantidad -2, valor -40, saldo 18/C$360; kárdex 25 enlaza venta 2, -3/-60, saldo 15/C$300. Costo promedio C$20.000000, volumen abierto cero. La trazabilidad legacy es al documento de venta; no se activó H03 para inventar un enlace a detalle.

| Asiento | Debe | Haber |
| --- | --- | --- |
| `ING-00001` (id 32) | Caja 1.1.1: 180; descuento 4.5: 20 | Productos 4.4: 200 |
| `CMV-00001` (id 33) | Costo 5.1: 40 | Inventario 1.1.4: 40 |
| `ING-00002` (id 34) | Caja 1.1.1: 270; descuento 4.5: 30 | Productos 4.4: 300 |
| `CMV-00002` (id 35) | Costo 5.1: 60 | Inventario 1.1.4: 60 |

Todos quedaron contabilizados, equilibrados a centavos, con origen/venta/período/usuario. COGS provino del kárdex al costo vigente, distinto del precio comercial. Los pagos 1/2 son efectivos NIO por 180/270, tasa 1.000000, sin vuelto. Total cobrado 450, ingresos brutos 500, descuento 50, costo 100; inventario restante 300. No se generó CxC para estas ventas.

La retención creó notificación 1 al supervisor, sin consumo físico ni contabilidad. Aprobarla marcó esa notificación leída y creó la 2 al cajero. La reaprobación dejó idéntico el snapshot completo: sin segundo pago, movimiento o asiento. Al cierre existen tres ventas/detalles, dos pagos, cuatro asientos comerciales con diez líneas, además de la compra preparatoria; los demás efectos nuevos están explicados por esos documentos.

## Rollback y segunda conexión

PDO inicial escritor/observador: **71/72**; continuación revisada: **73/74**. Todas las verificaciones persistidas consultaron el observador restringido en autocommit, sin transacción exterior PHPUnit.

El arnés escuchó el evento real `TransactionCommitting`, solo en nivel exterior 1 y para su conexión, tras completar inventario, LibroPagosService y los asientos ING/CMV con sus validaciones. En ese punto capturó desde el escritor venta/detalle 4, pago 3 por 180, lote disponible 13, kárdex 26 por -40 y saldo 260, asientos 36/37 y sus cinco líneas equilibradas. El observador conservó el snapshot anterior. Se lanzó un Error centinela exclusivamente desde el arnés; el controlador respondió 500 y realizó rollback.

Después, escritor y observador coincidieron exactamente con las 26 tablas previas al fallo: sin venta/pago/kárdex/asientos transitorios persistidos, lote/stock restaurados a 15, sin filas huérfanas; nivel Laravel cero y ambos PDO fuera de transacción. Los contadores AUTO_INCREMENT pueden conservar huecos: no son filas residuales. Este ensayo cubre ese punto de fallo; no demuestra todos los posibles errores en niveles anidados ni creación de un período nuevo.

## Error del arnés y cierre

La primera ejecución aprobó 26 aserciones y falló una comparación del payload retenido: `===` trataba como diferente el orden de claves que MySQL normaliza en JSON. No falló la operación comercial. Se preservó [el diagnóstico original](lab-w06/harness-initial-failure.json), SHA-256 `6FA13BB79334BB2660D4056BAA5FB5FF7DF8C7CA80E350EA61E64EB67573F100`, y la venta retenida permaneció sin efectos. Se corrigió la comparación por campos con tipos/valores exactos, se verificó el estado existente y se continuó sin recrear ni borrar ventas. El resultado final registra esa continuación y sus **136 aserciones**, sin sumar las 26 iniciales.

Archivos nuevos: `tests/LabWindows/W06Support.php`, `bootstrap-w06.php`, `w06-preflight.php/.ps1`, `w06-schema.php/.ps1/.sql`, `w06-prepare.php/.ps1`, `w06-integration.php`, `run-w06.ps1`; este informe y seis JSON en `docs/lab-w06/`. No se editaron archivos de W01–W05 o código funcional. Se verificó sintaxis de los seis PHP y cuatro PowerShell nuevos, estructura de los JSON y coherencia de hashes/aserciones. No se ejecutaron suites generales ni operaciones Git de escritura.

Los cuatro launchers W06 registran las etapas; el arnés rechaza reenvíos una vez finalizado. No repetirlos sobre esta corrida ni vaciarla para reproducir: otra ejecución requiere fixtures/identificador nuevos y revisión de la identidad/baseline conservada.

Cobertura limitada al controlador/servicios con Laravel real y MySQL real. No se ejercitaron kernel HTTP, middleware, CSRF, PIN/autorización de aprobación, interfaz, clientes/crédito, grupos, servicios/variantes, comisiones, USD/vuelto o concurrencia de ventas. La autenticación del arnés usa actores sintéticos explícitos; abrir caja aquí es una precondición técnica, no una prueba de arqueo. El rechazo de reaprobación no demuestra idempotencia de solicitudes nuevas: un reenvío de alta sin identidad comercial podría crear otra venta legítima para el contrato actual. AC-05 permanece pendiente; H03/H06 no se habilitaron y H04 no se modificó.

Próxima prueba recomendable, mediante autorización separada: dos ventas de producto con demanda conjunta superior al stock, observando locks, rollback y conciliación entre pago, kárdex e ingreso/COGS. LAB-W06 se detiene aquí, sin iniciar otros módulos ni habilitación empresarial.
