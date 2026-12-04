# LAB-W13-R2 — Integración funcional SQL de restitución exacta F1b

Fecha **2026-12-04**. Corrida **LAB-W13-R2-0001**. **Aceptado el alcance focalizado de R2:** compra/venta prospectiva real, asignaciones desde consumo, compra posterior a distinto costo, restitución a origen por valor histórico, negativos, tres rollbacks posteriores a escrituras y una carrera compra/anulación con espera InnoDB observada. **818 comprobaciones aprobadas, cero fallidas.** Una comisión pagada no se preparó por requerir un circuito adicional de nómina; se explica abajo.

El caso nuevo termina en **10 unidades, lotes 5/5, kárdex C$350, mayor atribuible C$350 y promedio 35,000000**. No se corrigió W11. No hubo DDL, migraciones, cambios funcionales o habilitación empresarial. La capacidad se registró exclusivamente en procesos del arnés y quedó cerrada al salir. No se inicia F1c, H03 o H06.

Evidencia por etapa:

- [Preflight y pruebas de capacidad sin escrituras](lab-w13-r2/preflight.json).
- [Flujo principal, fuentes, asignaciones, recepción y snapshots](lab-w13-r2/principal.json).
- [Negativos de negocio y constraints efectivos](lab-w13-r2/negatives.json).
- [Tres puntos de rollback y visibilidad escritor/observador](lab-w13-r2/rollback.json).
- [Dos procesos, barreras, espera InnoDB y commits](lab-w13-r2/concurrency.json).
- [Lectura final, espejos contables y preservación](lab-w13-r2/final.json), SHA-256 **`8438BD7500C107941646C15CC4551E266F80A737A64CCCEF179CFDBA159EAF96`**.

## 1. Identidad, esquema y preservación inicial

| Control | Resultado |
| --- | --- |
| Servidor / endpoint / esquema | **MySQL 8.4.3 / 127.0.0.1:3317 / salon_lab_core** |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:\salon-lab-w01\data\` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración / SHA-256 | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Procesos / listener | Servidor **6956**, monitor **3816**, parentesco y argumentos verificados, único listener **127.0.0.1:3317** |
| Esquema inicial | **42 InnoDB**, ocho FK F1b / **23 columnas referenciantes**, tres CHECK F1b enforced, UNIQUE e índices completos; trazas unitarias inicialmente vacías |

`Assert-LabServer` se ejecutó antes de cada fase, verificando binario/configuración, rutas sin redirecciones, UUID de disco, procesos actuales, parentesco y listener. El servidor estaba activo; no se arrancó ni reinició. `LabIdentity` validó cada PDO, usuario efectivo, versión, datadir, esquema, puerto, motor, grants, roles y transportes/rutas exclusivos.

SQL mode: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Roles efectivos **NONE**. Runtime conserva USAGE y SELECT/INSERT/UPDATE/DELETE únicamente sobre el laboratorio; observador, USAGE y SELECT. No se usaron credenciales administrativas o de provisión, ni se cambiaron privilegios.

Se fijó por hash la evidencia final R1B local/externa y se compararon las definiciones completas con su metadata; se reutilizó además el verificador estructural de la migración para el preflight. Las cuarenta tablas previas conservaban las **559 filas** de la proyección histórica W12; las dos nuevas tenían cero registros. Todos los documentos antiguos seguían sin versión F1b. Las expectativas monetarias principal antes/después se guardaron en preflight antes de crear fixtures y no se ajustaron después.

## 2. Capacidad técnica de ensayo

Proveedor nuevo **`tests/LabWindows/LabUnitInventoryAuthorization.php`**, implementación tipada de `UnitInventoryAuthorization`; sin registro en proveedores de la aplicación normal. El bootstrap exclusivo usa componentes Laravel reales, PDO fijo y entorno `testing`, sin `.env`, bootstrap empresarial ni TestCase histórico.

Cada autorización exige el mismo objeto `Connection` y los mismos PDO de lectura/escritura, connection ID original, transacción Laravel y PDO activa, entorno testing, opt-in de la corrida y `unit_inventory.enabled=true` en memoria. Revalida identidad SQL, usuario runtime/grants exactos, motor/SQL mode, UUID/datadir/puerto, hashes reales del binario/configuración y metadata completa F1b contra el contrato acreditado R1B. Revisa también los hashes protegidos y que H03/H04-B/H06 continúen cerrados. No se autoriza por nombre de configuración o por booleano aislado.

El reconector lanza excepción y el manager rechaza conexiones alternativas. Preflight probó: puerta cerrada con excepción de dominio, capacidad válida dentro de transacción, rechazo de otra conexión con PDO observador, rechazo del nombre alternativo `mysql` y reconexión prohibida sin cambiar el PDO. Tras esas pruebas, cero escrituras y snapshot intacto. En los negativos funcionales se probó además un proveedor ligado a otro objeto Connection: rechazo sin fallback.

Las comprobaciones OS de proceso/listener se realizan al entrar a cada fase; el proveedor revalida hashes y la identidad del PDO en cada uso. No se afirma una autorización permanente frente a cambios futuros de proceso/configuración. La capacidad vive solo en memoria de estos procesos. Los secretos SQL y PIN viajan por stdin privado o permanecen en memoria; no se incluyen bindings sensibles en trazas. El PIN almacenado temporalmente se limpió y su ausencia se verificó al final.

## 3. Fixtures nuevos y flujo comercial

Actores sintéticos **13201** (`alvaro`, supervisor/actor principal) y **13202** (`alvaro`, compra concurrente). Caja nueva de 13201 con apertura cero. Proveedor nuevo **10**. Fechas de dominio **2027-01-07 a 2027-01-10**, congeladas explícitamente como datos sintéticos, no fechas de evidencia empresarial. Referencias prefijadas `LAB-W13-R2-0001`.

| Uso | Artículo | Factura(s) de compra | Venta |
| --- | ---: | --- | ---: |
| Principal | **22** | **27**, después **28** | **15** |
| Negativos con traza | 23 | 29 | 16 |
| Negativo heredado | 24 | 30 | 17 |
| Rollback A | 25 | 31 | 18 |
| Rollback B | 26 | 32 | 19 |
| Rollback C | 27 | 33 | 20 |
| Concurrencia | 28 | 34, concurrente **35** | 21 |

Todos los artículos se crearon vacíos con **InventarioController**. Las existencias proceden de **CompraService::registrarFactura**, compras a crédito NIO sin impuestos ni cargos. Las ventas usan **VentaController::store**, productos ordinarios de reventa no fraccionables, unidades enteras, precio C$100, descuento cero, pago NIO C$200, y marcador `unit_inventory_version=1` desde creación, excepto la venta heredada 17. El consumo, los pagos y la contabilidad usan los servicios reales; no se sustituyó persistencia ni se creó stock mediante UPDATE.

## 4. Caso principal: venta 15 y compra posterior

Venta **15**, detalle **15**, artículo **22**, estado original `pagada`, total C$200 y una línea de pago NIO C$200. El controlador respondió **201**; el observador confirmó documento, pago y consumo. Compras: 5 × C$20 = C$100; después 5 × C$50 = C$250.

| Ledger | Origen | Cantidad | Valor | Saldo unidades / C$ | Promedio |
| ---: | --- | ---: | ---: | --- | ---: |
| **46** | Compra 27 | +5 | +100,00 | 5 / 100,00 | 20,000000 |
| **47** | Venta 15 | −2 | **−40,00** | 3 / 60,00 | 20,000000 |
| **48** | Compra 28 | +5 | +250,00 | **8 / 310,00** | **38,750000** |
| **49** | Restitución venta 15 | +2 | **+40,00** | **10 / 350,00** | **35,000000** |

La salida generó **un solo** movimiento unitario original **1**, ligado a ledger 47 / venta 15 / detalle 15 / artículo 22. Su asignación **1** acredita lote **27**, unidades **5→3**, delta −2 y valor −C$40. No se generó doble movimiento de inventario.

Antes de anular, lote 27 tenía 3 disponibles y costo etiquetado 20; lote **28**, 5 disponibles y costo 50. El mayor atribuible a ambas compras y la venta era **C$310**; CMV original **C$40**. Se consultó el mayor de los asientos de esos documentos, sin compararlo indebidamente con todo el inventario del laboratorio.

## 5. Restitución, recepción y conciliación

Se ejecutó **VentaController::anular** real con PIN bcrypt efímero del supervisor 13201, motivo, `unit_return_version=1`, `inventory_intent=devolucion_completa`, referencia `LAB-W13-R2-0001-RECEIPT-15`, fecha sintética 2027-01-09, descripción y confirmación de recepción. El log real acreditó autorización PIN. La respuesta fue redirección **302** con éxito, sin error.

Movimiento inverso **2** referencia `reverses_movement_id=1`; ledger **49**. Asignación inversa **2** referencia `reverses_allocation_id=1` y devuelve **3→5** al lote **27**. El lote posterior 28 permanece en 5. Cantidad/valor de retorno: **+2 / +C$40**, con costo histórico 20,000000, sin usar el promedio actual 38,750000 ni elegir origen desde el cliente.

La venta queda `anulada` y persiste evidencia versión 1 con actor/supervisor, verificación, fuentes/inversas y asientos vinculados. **`refund_disbursed=false`**. PIN correcto, declaración de recepción, evidencia persistida y reversa contable se distinguen expresamente; la declaración sintética no acredita recepción empresarial ni un reembolso efectivamente desembolsado.

Cálculo verificado por observador independiente tras commit:

```text
Cantidad: 8 + 2 = 10
Valor:    310,00 + 40,00 = 350,00
Promedio: 350,00 / 10 = 35,000000
Lotes:    3 + 2 / 5 = 5 / 5
Mayor:    310,00 + reversa CMV 40,00 = 350,00
Kárdex − mayor = 0,00
```

Se conservaron pagos, detalle, ledger original, movimientos/asignaciones fuente y asientos originales. La lectura final revalidó sus filas por PK, además de verificar los espejos.

## 6. Asientos originales e inversos

Sin cuentas nuevas, ajustes puente ni cambio de AC-05. Cuentas existentes: **1.1.4** Inventario de Productos (id 3), **1.1.1** Caja (id 9), **4.4** Venta de Productos (id 13), **5.1** Costo de Productos Vendidos (id 16); compras contra CxP del circuito vigente.

| Asiento | ID | Debe | Haber |
| --- | ---: | --- | --- |
| ING-00015 | **77** | Caja 200 | Venta de productos 200 |
| CMV-00015 | **78** | Costo de productos 40 | Inventario 40 |
| REV-ING-00015 | **80** | Venta de productos 200 | Caja 200 |
| REV-CMV-00015 | **81** | Inventario 40 | Costo de productos 40 |

Los validadores contables reales se ejecutaron dentro del flujo. El observador final comprobó cuenta, moneda e importe por línea intercambiando debe/haber, unicidad del espejo y cuadre exacto en centavos, tanto para la venta 15 como para la concurrente 21. La reversa de Caja no se presenta como prueba de desembolso: F1c continúa fuera del alcance.

## 7. Negativos ejecutados

Se prepararon ventas propias 16/17. Cada negativo se ejecutó bajo transacción controlada; las alteraciones temporales necesarias afectaron únicamente sus fuentes R2 y se revirtieron. Se compararon snapshot escritor antes/después del intento, invisibilidad para observador y snapshot íntegro tras rollback. No se alteraron documentos W01–R1B ni se relajaron constraints.

| Negativo | Resultado real |
| --- | --- |
| Heredada sin marcador, venta 17 | Rechazo F1a con mensaje de dominio; sin restitución |
| Asignación de cobertura insuficiente, venta 16 | Rechazo por cobertura/unicidad del origen |
| Fuente/ledger/asignación temporalmente a −30 frente a CMV original 40 | Rechazo «CMV y valor histórico de unidades no concilian»; restauración por rollback |
| Referencia física vacía | ValidationException sobre `verification_reference` |
| PIN inválido | ValidationException sobre `pin_supervisor` |
| Segunda anulación de 15 | Rechazo original «ya está anulada» |
| Cliente envía `lote_id`, `cost`, `amount` | ValidationException; no selección libre de origen/valor |
| Capacidad cerrada | Excepción de dominio; sin fallback |
| Capacidad ligada a otro objeto Connection | Error controlado del controlador; sin efectos |
| Carrito con segunda partida y estilista fuera del contrato | **422**, rechazo total de partidas mixtas/participantes |
| CHECK de asignación con delta cero | **SQLSTATE HY000 / 3819**, `f1b_allocation_sign` |
| FK de asignación cruzada a otro artículo | **23000 / 1452**, `f1b_allocation_movement_fk` |
| Duplicación de fuente unitario/ledger | **23000 / 1062**, `stock_unit_movements_stock_ledger_entry_id_unique` |

**13 negativos ejecutados, todos rechazados sin residuos.** Los códigos anteriores son esperados, no fallos de la intervención. El ensayo UNIQUE provoca la restricción de fuente; no se afirma haber provocado individualmente todas las restricciones de inversa, aunque sus definiciones y el rechazo de reaplicación se verificaron.

**Comisión pagada no ejecutada:** estos productos ordinarios no generan una comisión pagada. Crear nómina o fabricar ese estado excedería la preparación legítima focalizada. La guarda funcional permanece intacta; no se declara cobertura SQL nueva de ese impedimento.

## 8. Rollback InnoDB después de escrituras

Ventas nuevas **18, 19 y 20**, cada una con artículo/compra propios. Instrumentación solo en listeners del arnés, sin sustituir servicios ni introducir transacción exterior que oculte commits.

| Punto | Instrumentación real | Evidencia anterior al rollback |
| --- | --- | --- |
| **A**, venta 18 | Listener después de INSERT en `stock_unit_lot_allocations` durante la restitución | Inversa física/asignación visible al escritor, invisible al observador |
| **B**, venta 19 | Evento `TransactionCommitted` del nivel contable anidado, cuando vuelve a nivel 1 con PDO aún en transacción | Dos REV con líneas, más inversa física, sin commit del PDO exterior |
| **C**, venta 20 | `TransactionCommitting` a nivel 1, antes del commit exterior | Estado `anulada`, evidencia de recepción, inversas y REV visibles al escritor |

En los tres puntos se lanzó **W13R2Sentinel**, el controlador devolvió error y revirtió la operación. Se comprobó: escritor cambiado y observador idéntico al estado previo, **Laravel nivel 1 / PDO escritor activo** en el punto; snapshot completo de ambos PDO idéntico al inicial después del fallo; venta pagada, cuotas de lote y saldos originales, fuentes preservadas, sin inversas/REV/evidencia persistidos; Laravel y ambos PDO finalmente fuera de transacción.

El evento B indica liberación de un nivel anidado del servicio existente, **no un commit físico ni un commit agregado por el arnés**. Los snapshots de cada punto y los eventos begin/commit/rollback se guardan en la evidencia. Posibles huecos de AUTO_INCREMENT por intentos rechazados/rollback son normales en InnoDB; no se equiparan contadores de secuencia con filas confirmadas ni se reconstruyen IDs.

## 9. Concurrencia compra contra anulación

Se adaptó el patrón W04 sin ejecutarlo sobre sus fixtures: barreras de archivos propias, listeners sobre el **SELECT FOR UPDATE real del servicio**, monitor runtime y observador independiente. Ningún bloqueo SQL artificial sustituyó el del artículo. Actores distintos evitan convertir el ensayo en una espera previa por el mismo usuario.

Fixture: artículo **28**, compra **34** de cinco a 20, venta prospectiva **21** de dos. Existencia antes: **3 / C$60**. Orden fijado: **anulación A primero**, compra B posterior de cinco a 50. Expectativa: tras A **5 / C$100**; tras B **10 / C$350 / promedio 35**, lotes 5/5.

| Proceso | PID | Connection ID | Operación |
| --- | ---: | ---: | --- |
| A | **2908** | **55** | Anular venta 21, actor/supervisor 13201 |
| B | **11368** | **54** | Compra 35, actor 13202 |
| Monitor / observador | Proceso coordinador | **52 / 53** | Sin transacción exterior |

A adquirió el mutex de `items.id=28` y se detuvo en la barrera con nivel 1. B intentó el mismo lock y todavía no lo había adquirido cuando el monitor guardó:

```sql
select * from `items`
where `items`.`id` = 28 and `items`.`deleted_at` is null
limit 1 for update
```

SHOW FULL PROCESSLIST lo vinculó a connection **54**, usuario runtime y esquema autorizado, simultáneamente con **Innodb_row_lock_current_waits=1** y la barrera A sin commit. El observador mantuvo su snapshot anterior. Solo entonces se liberó A. B adquirió después el lock y se pausó para que el observador confirmara exclusivamente el primer commit: **5 unidades**, venta anulada. Se liberó B y terminó la compra.

Resultado: ambas operaciones confirmadas, compra **35** / asiento **106**, artículo 28 con **10 / C$350 / promedio 35**, mayor atribuible C$350, lotes 5/5 y una sola inversa enlazada. La lectura final verificó ING/CMV **102/103** y REV **104/105** por cuenta, moneda e importe. La espera global pasó de 0 a 1 y volvió a 0; el tiempo acumulado registrado fue **2046 ms**. Las trazas conservan intentos/adquisiciones de locks y eventos transaccionales. No hubo reintentos comerciales.

Barriers con plazos de 15 segundos; coordinación con deadlines y locks con timeout de 10 segundos; workers con límite de 40 segundos. El coordinador solo puede terminar handles de los procesos que creó. **Ambos salieron normalmente, sin terminación forzada y sin stderr**; cero transacciones abiertas. No se usó KILL ni se actuó sobre procesos externos. Las pausas de sondeo no son la prueba: lo son las barreras, la consulta bloqueada y los contadores InnoDB.

Cobertura de concurrencia: **un orden y un artículo**. No se afirma ausencia universal de deadlocks, validación del orden inverso ni idempotencia universal tras commit incierto.

## 10. Observador, preservación y resultado final

Conexiones escritor/observador por fase: **44/45** preflight; **46/47** principal; **48/49** negativos; **50/51** rollback; monitor/observador **52/53** y workers **55/54** en carrera; **56/57** lectura final. Todas las consultas se limitaron a `salon_lab_core` y metadata/estado del servidor de laboratorio. No se consultaron bases protegidas.

La lectura final comparó el estado con el último snapshot y las filas por PK de todas las etapas anteriores, además del baseline W01–R1B. Los **125 hashes protegidos** se mantuvieron, incluyendo evidencias/manifiestos/marcadores W13/R1/R1B y código funcional F1a/F1b. El esquema siguió idéntico al preflight. Al final hay **ocho movimientos y ocho asignaciones unitarias** confirmados, exclusivamente R2; los intentos fallidos no dejaron filas parciales.

W11 fue comprobado de nuevo sin modificarlo: artículo 20 / venta 12, kárdex **C$387,50**, mayor atribuible **C$350**, diferencia **C$37,50**. No hubo reparación, backfill ni asignación retrospectiva. Los usuarios históricos conservaron su proyección segura; no se exportaron contraseñas/hashes. Todos los PIN temporales quedaron NULL. Runtime y observador conservan exactamente sus grants y roles iniciales.

No se ejecutaron DDL, migraciones, seeders, restauraciones, suites generales ni operaciones Git. No se modificó código funcional, configuración de Laragon, AC-05 o puertas H03/H04-B/H06. No se registró proveedor en la aplicación normal ni se editó el `enabled=false` del archivo de configuración.

## 11. Comprobaciones y archivos de arnés

| Etapa | Aprobadas | Fallidas |
| --- | ---: | ---: |
| Preflight/capacidad | **43** | **0** |
| Flujo principal | **354** | **0** |
| Negativos | **125** | **0** |
| Rollback A/B/C | **94** | **0** |
| Carrera focalizada | **43** | **0** |
| Lectura final | **159** | **0** |
| **Total** | **818** | **0** |

Son comprobaciones de escenarios focalizados, con muchas comparaciones repetidas de filas y preservación, no 818 escenarios independientes. Se llamó directamente a controladores/servicios reales; **no se ejercitó kernel/middleware HTTP ni interfaz**. Todos los resultados anteriores proceden de MySQL/PDO reales, no mocks. No hubo errores SQL inesperados. Los ajustes de preparación del arnés se limitaron al campo contractual `pin_supervisor`, fechas sintéticas coherentes y el evento real del nivel contable para B; no se cambiaron reglas o servicios para obtener resultados positivos.

Archivos nuevos de soporte en `tests/LabWindows/`: `W13R2Support.php`, `LabUnitInventoryAuthorization.php`, `bootstrap-w13-r2.php`, `w13-r2.php`, `w13-r2-negatives.php`, `w13-r2-rollback.php`, `W13R2Race.php`, `w13-r2-race.php`, `w13-r2-race-worker.php`, `w13-r2-final.php` y sus launchers `run-w13-r2*.ps1`. Evidencia nueva en `docs/lab-w13-r2/` y `E:\salon-lab-w01\evidence\w13-r2-*.json`; IPC propio en `E:\salon-lab-w01\run\LAB-W13-R2-race`. No se eliminaron directorios o marcadores.

## 12. Límites y siguientes decisiones

R2 acredita esta restitución completa de reventa ordinaria NIO, una asignación original por detalle, costo histórico y transacciones/constraints ensayados. Quedan fuera devoluciones parciales, varios lotes/líneas en SQL, servicios prestados, fraccionables, USD, comisiones pagadas, reembolsos efectivos F1c y aprobación productiva. Repartos de centavos y más órdenes concurrentes requieren regresiones específicas; la aprobación de este caso no sustituye su evidencia.

La capacidad temporal cerró al terminar los procesos. La adopción interna DEC-03/DEC-04 respalda el prototipo; no se atribuye aprobación al contador o propietario. **La intervención termina en R2**, conservando evidencia para una futura autorización independiente, sin iniciar F1c, H03 o H06.
