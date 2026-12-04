# LAB-W09 — Concurrencia de ventas H05 sobre MySQL real

**Completado: 173 aserciones aprobadas, cero fallidas**, en dos carreras con procesos PHP/PDO independientes, controlador y servicios reales, dos esperas InnoDB observadas y observador restringido. Stock insuficiente: una venta confirmada y otra revertida tras escribir cabecera/detalle. Stock suficiente: ambas ventas confirmadas, sin pérdida de actualización. Sin modificar código funcional.

Evidencia: [preflight](lab-w09/preflight.json), [fixtures e intenciones](lab-w09/prepared.json), [resultado, trazas y snapshots](lab-w09/result.json). SHA-256 del resultado: `182C43122E35C4D53517900F72FC6969198481F19817C635174572703770A045`.

## 1. Identidad y preservación inicial

| Comprobación | Valor efectivo |
| --- | --- |
| Destino exclusivo | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID / listener | Monitor mysqld 12736, hijo 12468; listener único `127.0.0.1:3317` |
| Esquema | 39 tablas InnoDB, 59 FK; sin DDL |
| Coordinación PHP | PID 6104; conexión monitor 93 y observador 94 |

Antes de SQL se reutilizó Assert-LabServer: rutas sin redirecciones, binario/configuración, UUID de disco, procesos/argumentos/parentesco y listener. LabIdentity confirmó identidad SQL, esquema, usuario, motor, SQL mode estricto, transportes y grants exactos. Runtime conserva SELECT/INSERT/UPDATE/DELETE exclusivamente del esquema; observador solo SELECT. Sin DDL ni privilegios globales efectivos, ampliación de grants o credenciales administrativas.

El snapshot inicial coincidió completamente con W08. Se comprobó la cadena de resultados locales/externos W01–W08 y se registraron 39 hashes de JSON/informes anteriores. No se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`, ni se cargaron .env, bootstrap empresarial o TestCase. Secretos DPAPI por stdin privado del padre/hijos, sin argumentos, evidencia o registros. No se inició/reinició MySQL o Laragon.

## 2. Fixtures e intenciones nuevas

Se reutilizó la infraestructura de [W03](LAB_W03_CONCURRENCIA_INVENTARIO.md), [W04](LAB_W04_CONCURRENCIA_CRUZADA.md) y el recorrido de producto de [W06](LAB_W06_CARRITO_VENTAS.md), conforme a [H05-R](H05_R_VALIDACION_CARRITO.md). Cada worker ejecutó VentaController::store → CarritoVentaService → InventarioService/StockLedger → LibroPagosService → ContabilidadService. ComisionService real no tiene comisión que generar al carecer de estilista; no se ensayaron servicios o recetas.

Corrida `LAB-W09-0001`: proveedor nuevo 6, usuarios nuevos 9001/9002, ambos con rol sintético `alvaro` y caja independiente abierta con apertura cero. Se conservaron los defaults de aprobación W06: umbral C$1 y rol supervisor alvaro; las ventas de estos actores se aplican directamente según ese contrato. No se acredita autorización HTTP/PIN.

| Artículo nuevo | Origen real de stock | Cantidad / costo | Lote |
| --- | --- | --- | --- |
| 15, `LAB-W09-0001-insufficient` | CompraService, factura/línea/CxP 18 | 8 × C$20 = C$160 | 18 |
| 16, `LAB-W09-0001-sufficient` | CompraService, factura/línea/CxP 19 | 10 × C$20 = C$200 | 19 |

Ambos artículos se crearon vacíos mediante InventarioController y son no fraccionables, precio C$100, stock mínimo cero. No hubo UPDATE directo para crear stock, cuentas nuevas, políticas, IVA o comisiones. Las compras generaron sus lotes, kárdex de entrada 27/28 y asientos COM correspondientes. No fue necesario añadir tablas/columnas ni ejecutar migraciones o seeders.

Las cuatro intenciones tienen referencias externas del arnés `LAB-W09-0001-{insufficient|sufficient}-{A|B}`, actor, payload y SHA-256 propios. A solicita descuento cero; B, descuento válido C$10: importes y hashes distintos. El header sintético `X-Lab-Intent-Id` facilita correlación con trazas; **no es una clave idempotente del ERP ni un nuevo campo persistido**. La referencia SQL comercial es el sale_id generado, enlazado a detalle, pago, kárdex y asientos. No se envió creation_key ni se activó H06.

Fechas de dominio congeladas a `31/12/2026 16:00:00`, America/Managua, en preparación y workers. Los timestamps UTC/monotónicos de instrumentación conservan el reloj real: carreras del `03/12/2026 02:46:50–53Z`. No deben confundirse las fechas sintéticas de documentos con tiempos de ejecución.

## 3. Procesos, barreras y espera InnoDB

| Carrera | A: PID / conexión | B: PID / conexión | Consulta B, duración | Row waits antes → después |
| --- | --- | --- | --- | --- |
| Insuficiente | 12372 / 95 | 12988 / 96 | 154,41 ms | 8 → 9 |
| Suficiente | 6800 / 97 | 6212 / 98 | 156,84 ms | 9 → 10 |

Dos procesos PHP nuevos por carrera, lanzados por proc_open sin shell, con PDO propios y aislamiento real REPEATABLE-READ. Monitor/observador también tienen PDO distintos. No hay transacción PHPUnit exterior, reintentos comerciales o conexiones alternativas. La conexión Laravel está fijada a `lab` y su reconexión se rechaza.

Secuencia comprobada en ambos casos:

1. Ambos workers entran en la transacción real nivel 1 del controlador y anuncian `ready`.
2. A obtiene el `SELECT ... FROM items ... FOR UPDATE` real de InventarioService::bloquearCarrito y espera en una barrera del arnés, manteniendo su lock.
3. B continúa, consulta el catálogo y solicita el mismo mutex. Se captura su consulta activa contra el artículo exacto, mientras todavía no ha terminado de adquirirlo.
4. El coordinador registra `Innodb_row_lock_current_waits = 1`, incremento del contador acumulado y query activa de B; el observador conserva el snapshot anterior. Solo entonces libera A.
5. A confirma; B obtiene el mutex y queda pausado antes de hidratar la fila. El observador ve exclusivamente el primer commit: stock 3 o 7, una venta y un pago nuevos.
6. Se libera B y se registra el atributo de stock de la instancia Eloquent realmente hidratada por la lectura bloqueante: **3 o 7**, frente a **8 o 10** de su consulta previa de catálogo. No se reemplazó la relectura por otra consulta simulada.
7. B escribe cabecera/detalle dentro de la transacción. Una segunda barrera permite observar esos registros desde su escritor y confirmar que el observador aún no los ve. Se libera B para su validación/aplicación real.

Los listeners de QueryExecuted, eventos de transacción y eventos Eloquent solo instrumentan el arnés. No añaden SELECT FOR UPDATE artificiales ni cambian cantidades, retornos o lógica empresarial. Las esperas de sondeo de archivos solo regulan las barreras; la prueba de solapamiento procede de las transacciones activas, adquisición/consulta pendiente y contadores InnoDB.

Testigos guardados: `02:46:51.064450Z` para artículo 15 y `02:46:52.554921Z` para artículo 16. SHOW FULL PROCESSLIST identifica las conexiones propias; su estado textual, por sí solo, no se interpreta como prueba de espera. Se combina con el contador de row waits, la consulta exacta y el lock ya adquirido por A. No se solicitó acceso global a performance_schema ni se presenta un grafo nativo de bloqueador/bloqueado. Las duraciones de query incluyen ejecución y espera.

Las trazas conservan el orden observado: locks compartidos de usuarios propios antes del mutex exclusivo de artículo; luego lecturas bloqueantes de lotes/kárdex y escrituras del flujo válido. Sesiones con lock timeout 12 s, barreras 20 s y testigo 8 s; workers limitados a 45 s y coordinador a 60 s de pared. No se usó SQL KILL; la limpieza solo contempla handles/PID propios. Todos terminaron limpiamente.

## 4. Stock insuficiente: 8 unidades frente a 5 + 5

**A confirmó venta 5**, detalle 5, pago 4 por **C$500**, sin descuento. Consumió cinco unidades a C$20: kárdex **29**, cantidad -5, valor -100, saldo **3 unidades / C$60**. El lote 18 conserva entrada 8 y termina disponible 3. El costo promedio queda C$20.000000.

**B releyó stock 3 y recibió respuesta 422**, `Existencias insuficientes`. Su cabecera **6** y detalle **6** sí se insertaron transitoriamente, con subtotal 500, descuento 10, total 490 y estado inicial `pagada`, antes de validar la demanda. No eran un borrador previo ni documentos confirmados. El escritor los observó dentro del nivel 1; el observador no los vio. El rollback real eliminó ambos: el snapshot completo final de las 39 tablas quedó idéntico al tomado tras el commit de A.

No quedó pago, kárdex, asiento o documento parcial de B. Solo existe una salida de cinco, un pago y los dos asientos de A. El hueco del identificador 6 no es una fila huérfana.

| Asiento de A | Debe | Haber |
| --- | --- | --- |
| 49 / ING-00005 | Caja 1.1.1: 500 | Productos 4.4: 500 |
| 50 / CMV-00005 | Costo 5.1: 100 | Inventario 1.1.4: 100 |

A inició a `02:46:50.943111Z` y confirmó exterior a `02:46:51.254817Z`. B inició a `02:46:50.948660Z` y terminó con rollback a `02:46:51.544572Z`. El commit interno contable de A quedó en nivel 1; el commit exterior dejó nivel cero. B también terminó en cero, PDO fuera de transacción.

## 5. Stock suficiente: 10 unidades frente a 3 + 3

**A confirmó venta 7**, pago 5 por **C$300**, sin descuento. Stock intermedio **7 / C$140**, kárdex **30**, salida -3/-60.

**B releyó stock 7 y confirmó venta 8**, pago 6 por **C$290**: bruto 300, descuento 10. Stock final **4 / C$80**, kárdex **31**, salida -3/-60. El lote 19 conserva entrada 10 y termina disponible 4 a C$20. Las dos entradas de salida mantienen orden A→B, referencia distinta y saldo corrido correcto; no se perdió ninguna actualización.

| Asiento | Debe | Haber |
| --- | --- | --- |
| 51 / ING-00007 | Caja 1.1.1: 300 | Productos 4.4: 300 |
| 52 / CMV-00007 | Costo 5.1: 60 | Inventario 1.1.4: 60 |
| 53 / ING-00008 | Caja 1.1.1: 290; descuento 4.5: 10 | Productos 4.4: 300 |
| 54 / CMV-00008 | Costo 5.1: 60 | Inventario 1.1.4: 60 |

Ambos pagos son efectivo NIO, tasa 1.000000, sin vuelto. Total cobrado 590, ingreso bruto 600, descuento 10 y COGS 120. Cada asiento cuadra en centavos; el costo procede del kárdex y no del precio C$100. A confirmó exterior a `02:46:52.765860Z`; B a `02:46:53.020674Z`, después del commit de A. Ambos terminaron con nivel cero y PDO sin transacción.

## 6. Resultado, preservación y límites

El observador independiente confirmó estados antes de la carrera, durante la espera, después del primer commit, durante el documento sin confirmar de B y al final. Quedaron **tres ventas/detalles y pagos nuevos**, seis asientos de venta/costo con trece líneas, además de las dos compras preparatorias. Ningún stock del laboratorio quedó negativo. La primera carrera quedó intacta al terminar la segunda.

Las 31 tablas ajenas a los ocho objetos escritos por las ventas coincidieron con la preparación. Las compras, CxP, cajas, catálogo y restantes documentos no cambiaron durante las carreras. Todas las filas W01–W08, comparadas por PK y columnas, y sus 39 hashes de evidencia/informes quedaron idénticos. No se modificaron servicios, migraciones, H03/H04/H06, AC-05, nómina o configuración empresarial.

No hubo errores inesperados, deadlocks o timeouts observados. El rechazo 422 es de dominio, no un error SQLSTATE; las cuatro trazas reportan listas SQLSTATE vacías, una sola transacción exterior por solicitud y ningún reintento automático. Los contadores terminaron sin row waits activos. Esto no demuestra ausencia universal de deadlocks ni seguridad de cualquier combinación de operaciones.

Archivos nuevos: `tests/LabWindows/W09Support.php`, `bootstrap-w09.php`, `w09-preflight.php/.ps1`, `w09-prepare.php/.ps1`, `w09-worker.php`, `w09-coordinator.php`, `run-w09.ps1`; este informe y tres JSON en `docs/lab-w09/`. Sin cambios a archivos anteriores. Verificación de sintaxis: seis PHP y tres PowerShell; estructura JSON, hashes y conteo de las 173 aserciones comprobados. Sin suites generales ni operaciones Git de escritura. Los launchers rechazan repetir esta corrida; una nueva requiere identificadores/fixtures nuevos, sin vaciar el laboratorio.

Cobertura limitada a productos no fraccionables, un artículo/un lote por carrera, caja NIO y orden de adquisición A primero. No cubre kernel HTTP, middleware, CSRF, permisos/PIN, interfaz, crédito, ventas retenidas, varias líneas/artículos, servicios, H03/H04/H06 o anulación. No se declara idempotencia universal de nuevas ventas: los identificadores externos del arnés no convierten el alta en una operación idempotente. Tampoco se ensayó el orden inverso o carga sostenida.

Próxima prueba focalizada recomendable, con alcance separado: dos ventas de varias líneas que soliciten los mismos artículos en orden de carrito distinto, verificando adquisición ordenada, atomicidad y manejo de eventuales deadlocks, sin introducir reintentos comerciales. LAB-W09 termina aquí, sin activar otros módulos ni habilitación empresarial.
