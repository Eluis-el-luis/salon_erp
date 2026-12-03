# LAB-W05 — Integración SQL real H09: abonos a proveedores

**Completado: 174 aserciones aprobadas, cero fallidas** — 24 en abono/controlador, reenvío y rollback; 150 en cuatro carreras, conservación y rechazo de un reenvío que supera saldo. Se usaron PagoProveedorService, CompraService y ContabilidadService reales sobre MySQL/InnoDB. Se comprobaron cuatro esperas de fila CxP, ambos órdenes pago/anulación y rollback posterior a recibo, saldo, líneas contables y período nuevo. No se modificó código funcional ni se resolvió AC-05.

Evidencia: [preflight](lab-w05/preflight.json), [DDL](lab-w05/schema.json), [fixtures](lab-w05/prepared.json), [secuenciales/rollback](lab-w05/sequential.json), [concurrencia/final](lab-w05/result.json). SHA-256 del resultado final: `F0C27A69548EFC12EEE6B3E8A5A09A0FF7A76D8EE26702D74DEFB606A6ACC6D9`; secuenciales: `9883844A493B991A3DF1BE51415F1A17510DED81FC7C69811AB3A93EB2FE52A5`.

## 1. Preflight y alcance

| Identidad | Valor comprobado |
| --- | --- |
| MySQL | `8.4.3`, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir/UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración/hash | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID/listener | Monitor `12736`, hijo `12468`; único listener `127.0.0.1:3317` para ambos |
| Objetos al comenzar | 16 tablas InnoDB, 24 FK; snapshot completo idéntico a W04 |
| Objetos tras DDL | 17 tablas InnoDB, 26 FK |

Antes de SQL se reutilizó Assert-LabServer: hash, rutas/configuración sin redirección, UUID de disco, comandos y relación padre/hijo, listener. Después se verificaron UUID/datadir/versión/puerto, usuario/esquema, motor, SQL mode estricto y grants exactos. No se reinició ninguna instancia.

Runtime conservó SELECT/INSERT/UPDATE/DELETE del esquema; observador solo SELECT. DDL utilizó el provisionador existente con CREATE/REFERENCES, sin ampliar grants ni utilizar administrador. No se cargaron .env, bootstrap empresarial o launchers históricos. DSN y DatabaseManager permanecieron fijados al laboratorio, sin reconexión/destino alternativo. Secretos DPAPI, privados, enviados por stdin, nunca impresos ni en argumentos.

Se verificaron hashes de resultados locales y externos W01–W04, incluido W04 `8FDAE9579F6940D46DF407ABF2387A458BDF9F67BB506775C2E3013C9BA6EC4A`. Las filas originales de las 16 tablas se compararon completas por PK antes/después de cada escenario y al final: ninguna cambió. Las evidencias anteriores no se editaron.

## 2. Dependencias y ampliación mínima

Referencias técnicas inspeccionadas: [H09-R](H09_R_ABONOS_PROVEEDORES.md), PagoProveedorService::registrar, CuentaPorPagarController::store, CompraService::anularFactura, ContabilidadService::contabilizarPagoProveedor/contabilizarAnulacionCompra/validarCuadre, modelos de CxP/recibos, catálogo y declaraciones SQL. Esta entrega cubre las pruebas SQL que H09-R tenía pendientes; no altera ese documento ni su implementación.

Solo se creó [pagos_proveedor](../tests/LabWindows/w05-schema.sql), equivalente a la declaración original: PK, CxP con FK, fecha DATE, monto DECIMAL(15,2), forma_pago, origen_pago_id nullable sin unicidad, usuario con FK y timestamps. SHA-256 del DDL: `025f217698f1b0eb3b62242e09e36abf6681361fb3096e0e16a812c185d094c5`. Sin ALTER de las 16 tablas, reconstrucción, relajación de FK/índices/precisión, migraciones ni seeders. No se agregó clave idempotente.

El método contable resuelve caja y LAFISE incluso al elegir un solo medio. Por ello se añadieron únicamente tres nodos sintéticos que faltaban, con códigos/tipos/naturalezas del catálogo versionado: `1.1.1` Caja General, `1.1.2` Bancos (no imputable) y `1.1.2.1` LAFISE. Se reutilizaron `2.1.1` y NIO. No se cambiaron cuentas anteriores ni se inventaron saldos iniciales o políticas.

La anulación se limitó a compras nuevas no fraccionables, lotes sin consumo y asiento original verificable: el contrato legacy permite su espejo. No exigió activar H03, restitución V2 H04 o una clasificación AC-05 pendiente.

## 3. Obligaciones y recibos nuevos

Corrida `LAB-W05-0001`, proveedor sintético nuevo y actores técnicos 5001/5002. Cada obligación proviene de CompraService real a crédito, con artículo nuevo vacío creado por InventarioController, entrada documentada a costo C$20, lote y kárdex. C$100 corresponde a 5 unidades; C$200, a 10. Sin IVA/descuento/envío/pago inicial. No se usaron CxP anteriores.

| Caso / factura / CxP | Original | Abonos confirmados | Pendiente final / estado |
| --- | --- | --- | --- |
| Ordinario / 10 / 10 | C$200 | C$80 | C$120 / parcial |
| Dos incompatibles / 11 / 11 | C$100 | C$80 | C$20 / parcial |
| Dos válidos / 12 / 12 | C$200 | C$160 | C$40 / parcial |
| Pago primero / 13 / 13 | C$100 | C$80 | C$20 / parcial |
| Anulación primero / 14 / 14 | C$100 | C$0; obligación revertida | C$0 / anulada |
| Rollback / 15 / 15 | C$200 | C$0 | C$200 / pendiente |
| Reenvío idéntico / 16 / 16 | C$100 | C$20 + C$20 | C$60 / parcial |

Abono ordinario: CuentaPorPagarController::store real, Request/validación reales y PagoProveedorService real. El observador leyó recibo 1, C$80, banco, actor 5001, origen_pago_id NULL, saldo C$120 y estado parcial. Redirección/flash de éxito del controlador comprobados; no se afirma HTTP completo.

| Recibos persistidos | CxP | Importe / método | Asientos |
| --- | --- | --- | --- |
| 1 | 10 | C$80 / banco | PXP-PAGO-1 |
| 2 y 3 | 16 | C$20 cada uno / efectivo | PXP-PAGO-2 y PXP-PAGO-3 |
| 5 | 11 | C$80 / efectivo | PXP-PAGO-5 |
| 6 y 7 | 12 | C$80 cada uno / efectivo | PXP-PAGO-6 y PXP-PAGO-7 |
| 8 | 13 | C$80 / efectivo | PXP-PAGO-8 |

Son siete recibos, C$440 abonados. El ID 4 corresponde a un INSERT revertido, no a un recibo financiero borrado. Los contadores AUTO_INCREMENT no se restauraron.

## 4. Concurrencia efectiva y serialización

Coordinador PHP PID `5928`, monitor SQL `55`, observador SQL `56`. Secuenciales: escritor `53`, observador `54`. Cada carrera lanzó dos intérpretes PHP independientes con PDO distintos:

| Carrera / CxP | A: PID / conexión | B: PID / conexión | Resultado B |
| --- | --- | --- | --- |
| 80/80 sobre 100 / 11 | 12936 / 57 | 11956 / 58 | Rechazado: 80 supera saldo 20 |
| 80/80 sobre 200 / 12 | 12320 / 59 | 11856 / 60 | Commit: segundo pago válido |
| Pago/anulación / 13 | 5272 / 61 | 6620 / 62 | Anulación rechazada por abono/estado |
| Anulación/pago / 14 | 6640 / 63 | 10544 / 64 | Abono rechazado por estado anulado |

Se adaptaron los hooks de W03/W04 al **SELECT FOR UPDATE sobre cuentas_por_pagar.id**, no al artículo ni a un lock artificial. Ambos workers iniciaron su transacción real; A se pausó después de adquirir CxP; B ejecutó ese mismo mutex y quedó esperando. El coordinador guardó consulta activa de B, contador InnoDB positivo, adquisición A y ausencia de progreso B antes de liberar A. El observador seguía viendo el snapshot anterior. Después del commit A, B adquirió CxP y se pausó mientras el observador verificaba el saldo/estado confirmado de A; solo entonces continuó.

| Carrera | Esperas actuales antes/durante/después | Esperas acumuladas | Tiempo global añadido / SELECT B |
| --- | --- | --- | --- |
| Incompatibles | 0 → 1 → 0 | 4 → 5 | 100 ms / 103.32 ms |
| Válidos | 0 → 1 → 0 | 5 → 6 | 84 ms / 88.30 ms |
| Pago primero | 0 → 1 → 0 | 6 → 7 | 143 ms / 144.24 ms |
| Anulación primero | 0 → 1 → 0 | 7 → 8 | 171 ms / 174.49 ms |

Las trazas conservan intentos/adquisiciones, UTC real, reloj monotónico y eventos begin/commit/rollback con niveles. El pago adquirió CxP → recibos actuales por ID → contabilidad; no pidió después la factura. La anulación adquirió factura → CxP → pagos actuales cuando correspondía → inventario/reversión. Se respetó el orden original de los servicios.

Cada worker tuvo un único inicio exterior, terminó en nivel cero/PDO sin transacción y proceso limpio. No hubo reintentos comerciales, SQLSTATE inesperados, deadlocks o timeouts. Los rechazos son de dominio. El polling de 10 ms fue solo IPC: la demostración es la espera InnoDB y consulta en vuelo, no un sleep. No se concedió PROCESS ni se utilizó SQL KILL o un grafo completo de data_lock_waits.

### Ambos órdenes frente a anulación

- **Pago primero:** A confirmó recibo 8 por C$80 y saldo parcial C$20. B había bloqueado factura 13 y esperado CxP 13; al adquirirla rechazó la anulación. El snapshot final de las 17 tablas fue idéntico al del commit A: no cambió stock, lote, kárdex o compra ni hubo asiento de reversión.
- **Anulación primero:** A confirmó factura 14 anulada, CxP anulada/saldo cero, stock cero, lote conservado agotado y salida de kárdex −5/−C$100 con saldo cero, enlazada a la compra. Creó únicamente REINV-COM-0014, espejo real del COM original. B esperó CxP 14, vio anulada y rechazó antes de crear recibo. El snapshot final fue idéntico al del commit A: sin saldo resucitado ni asiento de pago.

Los dos abonos válidos produjeron recibos/asientos diferentes aun en el mismo segundo congelado, total C$160 y saldo C$40. Los dos incompatibles produjeron un solo recibo/asiento y saldo C$20, sin pérdida de actualización o sobrepago.

## 5. Asientos, origen y conciliación

Cada recibo tiene exactamente un asiento `modulo_origen=pagos_proveedor`, `referencia_id=id_recibo`, número `PXP-PAGO-id` y actor correspondiente. Se verificaron líneas, importes, naturaleza/cuenta activa, período abierto, cuadre real y origen_pago_id NULL.

| Método/operación | DEBE | HABER |
| --- | --- | --- |
| Abono efectivo | 2.1.1 por importe del recibo | 1.1.1 por el mismo importe |
| Abono banco, ordinario | 2.1.1 C$80 | 1.1.2.1 C$80 |
| Anulación compra 14 | 2.1.1 C$100 | 1.1.4 C$100 |

Los siete pagos suman DEBE proveedores C$440 / HABER caja C$360 + LAFISE C$80. Compras W05 originales C$1,000 − anulación C$100 − pagos C$440 = **pasivo pendiente W05 C$460**, igual a la suma de sus saldos. En obligaciones pagables se exigió original − recibos = pendiente; la anulada conserva original C$100 y saldo cero por la reversión, sin fingir un pago.

Los abonos no cambiaron posiciones físicas, lotes, kárdex ni documentos de compra: igualdad de snapshots físicos antes/después. La única baja W05 fue la anulación autorizada de su compra propia. Se comprobaron las correspondencias documento/CxP/recibo/asiento, cantidades de filas esperadas y ausencia de huérfanos/duplicados involuntarios.

## 6. Rollback posterior a escrituras reales

La instrumentación fue únicamente un listener QueryExecuted del arnés. Al segundo INSERT real de detalle_asientos lanzó **Error**, no un rechazo de validación. Se invocó PagoProveedorService con CxP 15/C$200 y abono C$80. Se fijó temporalmente una fecha sintética de febrero 2027 para forzar la creación real de un período nuevo bajo la transacción exterior; luego se restauró el reloj del arnés.

Checkpoint antes del Error, nivel 2 y PDO en transacción:

- Escritor veía recibo ID 4, saldo C$120/parcial, asiento y ambas líneas C$80/C$80.
- Escritor veía período ID 2 «Febrero 2027», además del período anterior.
- Observador conservaba el snapshot completo previo, sin recibo, cambio de saldo, asiento/líneas o período nuevos.

Los catch Throwable reales de contabilidad y del servicio cerraron ambos niveles. Después, el observador confirmó **snapshot idéntico de las 17 tablas**, saldo C$200/pendiente, ningún recibo/asiento/línea/período huérfano y nivel final cero. Solo Diciembre 2026 permaneció como período persistido. La evidencia secuencial conserva el snapshot no confirmado y las aserciones de igualdad posterior; no es un rollback simulado ni un rechazo anterior a INSERT.

## 7. Idempotencia: límite confirmado

Se distinguieron explícitamente tres comportamientos:

1. Volver a enviar C$80 a CxP 11 después de quedar en C$20 fue rechazado, sin ninguna fila cambiada: protección por saldo, no deduplicación.
2. Dos pagos distintos válidos de C$80 sobre C$200 confirmaron ambos. No se rechazaron por coincidir importe/fecha/método.
3. Dos invocaciones idénticas CxP 16 + C$20 + efectivo + mismo actor 5001 + misma fecha crearon dos recibos y asientos, saldo C$60. El sistema no dispone de identidad inequívoca del request para distinguir dos pagos legítimos de un reenvío accidental.

Por tanto, **idempotencia universal no soportada**. Los mutex serializan saldo; PXP-PAGO-id distingue recibos. Ninguno identifica el envío HTTP. No se añadió un identificador de operación, columna/índice o heurística sobre importes. Cambiar este contrato necesita decisión empresarial sobre identidad de solicitud, compatibilidad, reutilización/conflictos del token y retención, seguida de autorización de esquema/código independiente. El riesgo residual de doble abono cuando queda saldo suficiente permanece visible.

## 8. Errores, archivos y límites

No se encontraron defectos funcionales en los escenarios ejecutados. El Error centinela y los rechazos por saldo/estado fueron intencionales. No se cambiaron servicios para obtener resultados positivos ni se relajaron FK o precisión. Todos los escenarios pasaron en su primera ejecución comercial; no se repitieron tras el éxito.

La cobertura es de controlador/validación/servicios, PDO real, transacciones anidadas, concurrencia InnoDB y observador; no kernel/middleware HTTP, PIN/RBAC completo, interfaz de navegador, repetición bajo todos los órdenes del scheduler o ausencia universal de deadlocks. Las barreras eligen el primer dueño del mutex. Se mantienen límites de sesión lock_wait de 12 s, barreras 20 s, espera observable 8 s, worker 45 s, coordinador 60 s y watchdog 90 s; terminación excepcional solo de handles propios, no activada.

El contrato H09 vigente **no valida disponibilidad de fondos, no selecciona bóveda/banco dinámico y no crea MovimientoBancario**. No se inventaron fondos ni un movimiento bancario para este ensayo. Se verificó el tratamiento contable existente caja/LAFISE; no se certifica disponibilidad física de efectivo, conciliación bancaria ni una clasificación económica empresarial AC-05.

Archivos añadidos solo en tests/LabWindows: W05Support, bootstrap-w05, preflight, DDL, preparación, secuenciales, worker/coordinador y launchers W05; este informe y cinco JSON bajo docs/lab-w05. Fuera del repositorio, solo archivos/fixtures del laboratorio E:\salon-lab-w01. No se modificaron helpers/evidencia previos, código funcional, Laragon, migraciones, H03/H04/H06/R01, AC-04/AC-05 ni políticas económicas. No se conectó a salon_erp, salon_erp_test o salon_erp_bootstrap_check. Sin backups/restauraciones, resets/wipes, seeders generales, suites completas o Git de escritura.

Verificación final sin SQL: lint de 31 PHP y parser de 24 PowerShell correctos; JSON, 24+150=174 aserciones, hashes W01–W05/DDL y conciliación registrada C$440 abonados/C$460 pendientes comprobados. No se repitieron operaciones después del éxito.

Selecciones realizadas tras preflight/DDL/preparación:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File E:/laragon/www/salon-erp/tests/LabWindows/w05-sequential.ps1
powershell.exe -NoProfile -ExecutionPolicy Bypass -File E:/laragon/www/salon-erp/tests/LabWindows/run-w05.ps1
```

Los launchers rechazan corridas ya completadas; no hay reset o retry automático. JSON originales en E:\salon-lab-w01\evidence\w05-preflight.json, w05-schema.json, w05-prepared.json, w05-sequential.json y LAB-W05-0001.json. La instancia manual y todos los datos sintéticos se conservaron. **Se detuvo el trabajo al finalizar H09; no se inició H05, H06 ni nómina.**
