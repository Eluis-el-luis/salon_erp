# LAB-W12 — Verificación SQL de contención H04-F1a

**Completado: cinco escenarios focalizados, 93 comprobaciones aprobadas y cero fallidas.** La venta aplicada heredada fue rechazada por el controlador real sin escrituras ni cambios del snapshot; la retenida limpia se anuló mediante commit real. Escritor y observador PDO independientes verificaron ambos resultados sobre MySQL/InnoDB. No se modificó código funcional ni se implementó F1b/F1c.

Evidencia: [arranque](lab-w12/start.json), [preflight](lab-w12/preflight.json), [preparación y snapshot previo](lab-w12/prepared.json), [resultado, transacciones y snapshots](lab-w12/result.json). SHA-256 del resultado: **`60311C3610380A3DF81DA8DB68BB0E59C5F6508066B2E2534B0CBF58C226D1CF`**.

## 1. Identidad y aislamiento

| Comprobación | Identidad efectiva |
| --- | --- |
| MySQL / endpoint / esquema | **8.4.3 / 127.0.0.1:3317 / salon_lab_core** |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración / SHA-256 | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID / listener después del arranque | Monitor **3816**, servidor **6956**, único listener **127.0.0.1:3317** |
| Objetos | **40 tablas InnoDB, 61 FK**, columnas inventariadas; sin DDL |
| Conexiones preflight | Runtime **8**, observador **9** |
| Conexiones preparación | Runtime **10**, observador **11** |
| Conexiones verificación | Escritor **12**, observador **13**, PDO reales distintos |

Se reutilizaron `Assert-LabServer` y `LabIdentity`: hash de binario/configuración, rutas sin redirección, UUID de disco, proceso/argumentos/parentesco y listener antes de SQL; después versión, UUID, datadir, puerto, esquema/usuario efectivos, motor, SQL mode y grants exactos. Roles efectivos `NONE`; aislamiento registrado `REPEATABLE-READ`. SQL mode: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`.

Grants efectivos conservados:

- `lab_w01_runtime@127.0.0.1`: USAGE global y SELECT/INSERT/UPDATE/DELETE exclusivamente sobre `salon_lab_core.*`, sin DDL/globales efectivos.
- `lab_w01_observer@127.0.0.1`: USAGE global y SELECT exclusivamente sobre ese esquema.

No se usó cuenta administrativa ni de provisión. Secretos DPAPI viajaron solo por stdin privado, sin argumentos ni exportación. Laravel utilizó únicamente `lab`, el mismo PDO fijo para lecturas/escrituras, reconexión prohibida y rechazo comprobado de una conexión alternativa. No se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`.

El bootstrap reutilizado pertenece exclusivamente a `tests/LabWindows`; no se cargaron `.env`, `tests/bootstrap.php`, `tests/TestCase.php` ni bootstrap empresarial. H03/H04-B/H06 permanecieron desactivados.

## 2. Arranque e incidencias operativas

Una comprobación inicial encontró los PID anteriores 11684/7736 activos. Al lanzar la fase formal, la guarda detectó que ya no existían; una inspección separada confirmó puerto 3317 sin listener. **La ejecución se detuvo antes de SQL.** No se determinó la causa del apagado ni se alteró otra instancia.

Se reutilizó el procedimiento manual revisado de `w10-start-existing.ps1` mediante [w12-start-existing.ps1](../tests/LabWindows/w12-start-existing.ps1), cambiando solamente nombres nuevos de logs/evidencia y su copia local. Verificó manifiesto, binario/configuración/UUID, puerto libre y ausencia de proceso/servicio del laboratorio antes de iniciar el mismo datadir. Arranque registrado a **2026-12-04T01:18:36.5050535Z**. No inicializó, restauró ni reconstruyó nada; solo actualizó los punteros PID operativos del laboratorio y creó evidencia W12. Los informes/PID históricos W10/W11 se conservaron.

PowerShell tenía scripts deshabilitados; se utilizó una política temporal del proceso lanzador, con autorización del sandbox, sin cambiar la política permanente del sistema. Se repitió el preflight completo después del arranque. No hubo errores SQL inesperados ni SQLSTATE inesperados durante los ensayos.

## 3. Fixtures exclusivamente nuevos

Corrida **LAB-W12-0001**: supervisor **12001** (`alvaro`), cajero **12002** (`recepcion`), sesiones de caja independientes con apertura cero, proveedor **9**, artículo **21** no fraccionable creado vacío por `InventarioController`. Las fechas de dominio siguientes son sintéticas y congeladas; no son la hora real de ejecución.

| Operación real | Documento / referencia | Resultado |
| --- | --- | --- |
| Compra inicial, 05/01/2027 | Factura/línea/CxP **25**, lote **25**, asiento **72 / COM-00025** | 5 × C$20 = C$100 |
| Venta pagada, 05/01/2027 13:00 | Venta/detalle **13**, pago **10**, asientos **73 / ING-00013** y **74 / CMV-00013** | 2 × C$100, descuento cero, pago NIO C$200, costo C$40 |
| Compra posterior, 06/01/2027 | Factura/línea/CxP **26**, lote **26**, asiento **75 / COM-00026** | 5 × C$50 = C$250 |
| Venta retenida, 06/01/2027 12:00 | Venta/detalle **14**, creada con el cajero 12002 | 2 × C$100 propuestos; sin cobro, consumo o asiento |

Se usaron `CompraService::registrarFactura` y `VentaController::store` reales; no se crearon existencias por UPDATE directo. La retención se verificó contra el estado posterior a la segunda compra: artículo, lotes, kárdex, pagos, asientos, líneas contables y comisiones quedaron idénticos. Las notificaciones nuevas que produce la preparación pertenecen al circuito real; ninguna fila histórica se modificó.

Antes de intentar anulaciones: **8 unidades / C$310 / promedio 38,750000**, lotes disponibles **3 a costo etiquetado 20** y **5 a 50**. Kárdex **43: +100; 44: −40; 45: +250**. Mayor atribuible de inventario: 100 − 40 + 250 = **C$310**. La venta 13 conserva su costo histórico C$40. No hubo impuestos, comisiones, nuevas cuentas o políticas AC-05.

## 4. Rechazo real de restitución aplicada

Se instaló un PIN aleatorio efímero únicamente en el supervisor nuevo 12001, con bcrypt real. El actor ejecutor fue ese supervisor; el controlador utilizó el trait real de autorización, sin reemplazar PIN, inventario o contabilidad. La evidencia registra identidad/rol/modo de autorización, nunca el PIN o su hash.

El snapshot de negocio se tomó **después de completar la preparación comercial** y antes de llamar a `VentaController::anular` para la venta 13. Contiene las 40 tablas; en `users` se exportan solo id/rol/activo para excluir secretos.

Resultado HTTP directo del controlador: **redirect 302 con error de dominio**, sin mensaje de éxito:

> La restitución de inventario de esta venta está bloqueada: el mecanismo heredado no acredita los lotes consumidos ni la recepción física. Requiere conciliación y una restitución documentada.

La traza del Laravel real registra `begin → rollback`; las consultas `FOR UPDATE` sobre venta, artículo, pagos y asientos originales y los locks compartidos de usuario fueron ejecutadas por MySQL con PDO dentro de transacción y nivel Laravel 1. Se conserva el orden de bloqueo existente, incluido su reuso al entrar al servicio. No se simuló un bloqueo ni se hizo una carrera adicional; no se midieron esperas concurrentes.

Se registraron **cero intentos de INSERT/UPDATE/DELETE** durante la operación rechazada mediante instrumentación previa a ejecutar consultas. El snapshot del observador y el del escritor después del rechazo fueron idénticos al previo:

- Venta 13 continúa **pagada**; cabecera, detalle, pago 10 y auditoría original intactos.
- Stock 8, lotes 3/5 y promedio 38,750000 intactos.
- Kárdex 43–45 intacto; sin retorno o movimiento nuevo.
- Asientos originales 72–75 y sus líneas intactos; sin `REV-ING-00013` o `REV-CMV-00013`.
- El resto de documentos/tablas permanece igual.
- Nivel Laravel **0** y ambos PDO fuera de transacción al finalizar.

El mensaje demuestra el rechazo manejado por el controlador. La excepción `App\Exceptions\ContabilidadException` se capturó además directamente en el quinto escenario, con el mismo mensaje F1a y sin escrituras.

## 5. Anulación documental permitida y observador

La venta retenida 14 fue anulada por `VentaController::anular` con PIN real. Resultado: **302 con éxito «anulada sin movimientos de devolución»**, transacción **`begin → commit`**.

Única escritura de negocio: UPDATE de esa cabecera. Estado final **anulada**, `anulada_por=12001`, fecha **2027-01-06 18:00:00**, motivo de corrida conservado y `payload_aprobacion=NULL`. Precio, totales y detalle original permanecen. No se registraron pagos, consumo, restitución, comisiones o asientos ficticios; venta 13 y todos los documentos ajenos siguen idénticos.

Un listener exclusivo del arnés sobre `TransactionCommitting` observó el estado **antes del commit exterior**, sin introducir otra transacción o commit:

| Momento | Escritor PDO 12 | Observador PDO 13 |
| --- | --- | --- |
| Antes de commit | Venta 14 anulada; PDO dentro de transacción | Venta 14 pendiente_aprobacion; snapshot completo todavía idéntico al previo; sin transacción propia |
| Después de commit | Venta 14 anulada | Venta 14 anulada y exactamente la misma auditoría persistida |

Se verificó que la única diferencia del snapshot completo fuera el cambio documental esperado de la venta 14. Ambos PDO y Laravel terminaron sin transacción. No hubo una transacción exterior PHPUnit que ocultara commits.

## 6. Negativos adicionales y estado transaccional

| Caso | Resultado real | Transacción / efectos |
| --- | --- | --- |
| Segunda anulación de venta 14 | Error original «La factura #14 ya está anulada» | Begin/rollback; cero escrituras y snapshot intacto |
| PIN incorrecto al intentar anular venta 13 | `Illuminate\Validation\ValidationException` con error `pin_supervisor` | No abrió transacción; cero escrituras y snapshot intacto |
| Llamada directa a `InventarioService::revertirPorVenta` para venta 13 | `App\Exceptions\ContabilidadException` F1a | Transacción real iniciada por arnés; el servicio la dejó en nivel 1/PDO activo; rollback del llamador; cero escrituras, snapshots de ambos PDO intactos |

Finalmente se retiró el PIN del usuario 12001 y el observador comprobó que **ningún usuario conservaba PIN no nulo**. Su hash temporal no entró en la evidencia ni se sobrescribieron credenciales antiguas. Nivel final Laravel 0, PDO escritor/observador fuera de transacción.

## 7. Resultados, preservación y archivos

| Fase | Comprobaciones aprobadas | Fallidas |
| --- | ---: | ---: |
| Preflight | 9 | 0 |
| Preparación comercial | 27 | 0 |
| Verificación de cinco escenarios y cierre | 57 | 0 |
| **Total** | **93** | **0** |

Se verificaron todas las filas originales W01–W11 por PK/columnas contra su evidencia, además de la igualdad completa inicial con el snapshot final W11. **65 hashes** de informes/artefactos previos, documentos canónicos y fuentes funcionales seleccionadas permanecieron idénticos; la comprobación local posterior volvió a confirmar cero diferencias. La cadena de evidencia también contrastó los resultados históricos locales/externos. No se cambiaron expectativas históricas.

Desde el snapshot final del observador se recalculó la posición W11: artículo 20/venta 12 conservan **kárdex C$387,50, mayor atribuible C$350 y diferencia C$37,50**. W11 sigue con su invariante económico fallido. F1a no lo corrige ni produce una restitución nueva correctamente valorada; impide ejecutar otra restitución heredada insegura.

Archivos nuevos: `tests/LabWindows/W12Support.php`, `bootstrap-w12.php`, `w12.php`, `run-w12.ps1`, `w12-start-existing.ps1`; este informe y cuatro JSON de `docs/lab-w12/`. Los tres PHP pasaron sintaxis `php -n -l`; ambos PowerShell pasaron parser. No se ejecutaron suites generales. Los launchers rechazan sobrescritura/repetición de fases; no se borraron marcadores para repetir documentos.

No hubo DDL, migraciones, seeders, restauraciones, reseteo, configuración empresarial, cambios de servicios funcionales, operaciones Git, activación V2 o asientos de ajuste. El hash de `InventarioService.php` durante todo el ensayo fue `BAA615BABD97F5B6122624B2FE3755143F74F9359113EDB44A9F0771832D9A66`, correspondiente a F1a.

## 8. Riesgos y preparación para F1b

Cobertura: controlador/servicios, PIN, PDO, transacciones y observador MySQL reales. No kernel HTTP, middleware/RBAC/CSRF completos, concurrencia adicional, restitución V2, devolución efectiva de dinero o idempotencia universal. La traza registra consultas reales bajo transacción, no una medición independiente del grafo de locks ni ausencia universal de deadlocks.

La contención sigue siendo amplia: ventas aplicadas heredadas sin un contrato completo quedan bloqueadas, aunque sus cantidades/costos coincidan. No se añadieron excepciones. No se prueba ni habilita una nueva anulación sin restitución.

F1b requerirá autorización separada, asignaciones prospectivas de unidades por lote/detalle/movimiento, vínculo único de inversión, valor exacto histórico en centavos, promedio derivado coherente, evidencia física y conciliación de originales/ledger/mayor. Sus regresiones deben usar fixtures nuevos equivalentes a W11, fallos posteriores a escritura y concurrencia autorizada, conservando esta evidencia y el W11 original. F1c resolverá por separado el reembolso documentado/fondos.

**LAB-W12 termina satisfactoriamente en la verificación SQL de F1a. No se inicia F1b.**
