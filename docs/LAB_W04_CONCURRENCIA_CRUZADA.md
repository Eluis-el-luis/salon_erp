# LAB-W04 — Concurrencia cruzada compra/merma

**Completado el 2026-12-02, fecha local: dos órdenes concurrentes, 117 aserciones aprobadas y cero fallidas.** Se observaron esperas de fila InnoDB en ambos órdenes y las cuatro operaciones confirmaron. Merma primero: **7 unidades/C$260**, costo promedio **37.142857**. Compra primero: **7 unidades/C$210**, costo promedio **30.000000**. W01/W02/W03 permanecen idénticos. No se repitieron sus escenarios ni se ejecutó otro módulo.

Evidencia: [preflight](lab-w04/preflight.json), [fixtures/expectativas previas](lab-w04/prepared.json), [resultado completo y trazas](lab-w04/result.json). SHA-256 del resultado: `8FDAE9579F6940D46DF407ABF2387A458BDF9F67BB506775C2E3013C9BA6EC4A`.

## 1. Identidad y aislamiento

| Elemento | Valor comprobado |
| --- | --- |
| Binario | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| MySQL/endpoint/esquema | `8.4.3` / `127.0.0.1:3317` / `salon_lab_core` |
| Datadir/UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Configuración/hash | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID MySQL | Monitor `12736`, servidor hijo `12468` |
| Listener | Solo `127.0.0.1:3317` para esos procesos |
| Objetos | Las mismas 16 tablas InnoDB y 24 FK; sin DDL |
| Coordinador/monitor/observador | PID PHP `11308`, conexiones SQL `42` / `43` |

Se reutilizaron Assert-LabServer y LabIdentity: hash/rutas/configuración/PID/listener antes de SQL; después identidad SQL, motor, SQL mode estricto, usuario/esquema y grants exactos. No hubo reinicio, otra instancia ni conexiones alternativas. Runtime mantuvo SELECT/INSERT/UPDATE/DELETE del esquema; observador solo SELECT; sin cambios de permisos. No se cargaron credenciales administrativas/provisión, .env, bootstrap empresarial o launchers históricos.

Preflight comparó íntegramente el snapshot con el resultado W03. Se verificaron hashes de resultados tanto locales como externos: W01 `181C45037636C888AA528675AD43F06F3DD8DB928C4624FD5E86643119B8429E`, W02 `FEA8B3DD5DF2F8EDA9CFD8A93997B1D76B8F10B73C2E702B14D15C182ED1EE15`, W03 `3871C2846C06E839D69D07A13770384CC904842E005B76C6794985BF02D0F057`. Antes/después de cada orden y al final se compararon todas las columnas de todas las filas anteriores por PK. No cambiaron artículos, facturas/líneas, lotes, kárdex, mermas, CxP, asientos/detalles, cuentas o demás fixtures anteriores.

## 2. Preparación y expectativas fijadas antes de ejecutar

Corrida `LAB-W04-0001`, actores técnicos nuevos 4001/4002 y proveedor sintético nuevo. Dos artículos nuevos no fraccionables, creados vacíos mediante InventarioController. CompraService registró el stock inicial y creó las compras pendientes. Sin UPDATE directo de existencias, impuestos, descuentos, envío o pagos.

| Orden | Artículo | Compra inicial registrada | Compra retenida a aprobar |
| --- | --- | --- | --- |
| A: merma primero | 5, LAB-W04-0001-MERMA_FIRST | Factura 6: 8 × C$20 = C$160 | Factura 7: 4 × C$50 = C$200 |
| B: compra primero | 6, LAB-W04-0001-PURCHASE_FIRST | Factura 8: 8 × C$20 = C$160 | Factura 9: 4 × C$50 = C$200 |

Cada merma solicita 5 unidades. El lote inicial tiene fecha de entrada 2026-12-01; el entrante, 2026-12-02: el orden FIFO es explícito. Los contratos utilizados se revisaron en CompraService::ingresarStock, InventarioService::consumirLotesFIFO/registrarMerma y StockLedger::registrar:

- FIFO determina las unidades físicas retiradas de cada lote.
- La salida monetaria usa el promedio móvil previo del kárdex, no el costo histórico del lote retirado ni el precio de venta.
- La compra capitaliza su costo y recalcula el promedio; la contabilidad usa el valor documental de compra y el valor de merma del servicio.

Las expectativas se guardaron en prepared.json antes de lanzar workers y el runner exigió que coincidieran con W04Support::expectations. No se modificaron para ajustar el resultado:

| Cálculo esperado | Merma primero | Compra primero |
| --- | --- | --- |
| Posición inicial | 8 / C$160 | 8 / C$160 |
| Primer commit | Merma 5 × C$20 = C$100; quedan 3/C$60 | Compra C$200; quedan 12/C$360, promedio C$30 |
| Segundo commit | Compra 4 × C$50 = C$200 | Merma 5 × C$30 = C$150 |
| Posición final | 7/C$260 | 7/C$210 |
| Promedio final | 260/7 → 37.142857 | 210/7 → 30.000000 |

En ambos casos quedan físicamente 3 unidades del lote antiguo y 4 del nuevo. La suma de sus costos históricos de adquisición es C$260 en ambos órdenes. **En compra primero esa suma histórica no es el valor contable C$210**: el contrato vigente valora la salida por promedio móvil. La conciliación monetaria se hizo contra kárdex/mayor, sin revalorizar lotes ni imponer una política FIFO contable nueva. Esta diferencia se predijo antes de ejecutar.

## 3. Procesos, barreras y espera real

| Orden | Worker A, primero | Worker B, espera |
| --- | --- | --- |
| Merma primero | Merma: PID `12260`, conexión `44` | Aprobación: PID `12512`, conexión `45` |
| Compra primero | Aprobación: PID `12712`, conexión `46` | Merma: PID `4548`, conexión `47` |

Se reutilizó el mecanismo W03 adaptado en archivos W04 nuevos: procesos PHP reales, PDO propios, secretos por stdin y barreras JSON atómicas en `E:\salon-lab-w01\run\LAB-W04-0001`. Ambos workers publicaron TransactionBeginning real de nivel 1 antes de avanzar. A adquirió el SELECT FOR UPDATE del artículo y permaneció dentro de su transacción. B publicó el intento y quedó ejecutando ese SELECT en MySQL.

El coordinador solo liberó A después de guardar simultáneamente: contador de espera InnoDB positivo, consulta activa de B sobre el artículo correcto, A sin commit y B sin adquisición completada. El observador mantuvo el snapshot anterior. Tras commit de A, B adquirió el mutex y volvió a pausar; el observador leyó el primer estado confirmado antes de permitir el segundo efecto. No se añadieron locks SQL artificiales ni barreras al código funcional.

| Evidencia | Merma primero | Compra primero |
| --- | --- | --- |
| Artículo del SELECT bloqueado | items.id=5 FOR UPDATE | items.id=6 FOR UPDATE |
| Innodb_row_lock_current_waits | 0 → 1 → 0 | 0 → 1 → 0 |
| Innodb_row_lock_waits acumulado | 2 → 3 | 3 → 4 |
| Incremento global row_lock_time | 105 ms | 196 ms |
| Tiempo del SELECT B en Laravel | 106.48 ms | 196.71 ms |
| SHOW FULL PROCESSLIST de B | statistics, SELECT de items en vuelo | statistics, SELECT de items en vuelo |

El estado statistics aislado no acredita bloqueo; se correlacionó con contador InnoDB, SQL del thread propio y barrera de A sobre la misma fila, como en W03. No se pidió PROCESS/performance_schema ni se leyó un grafo completo de locks. El polling de 10 ms es solo IPC, no la demostración de concurrencia.

Las trazas contienen UTC real con microsegundos, reloj monotónico, SQL/bindings sintéticos, intentos/adquisiciones y eventos de transacción. Las dos transacciones de cada orden se solaparon:

| Operación | Inicio UTC, 2026-12-03 | Commit exterior UTC | Nivel final |
| --- | --- | --- | --- |
| Merma primero: A merma | 00:19:13.010461 | 00:19:13.348116 | 0 |
| Merma primero: B compra | 00:19:12.965554 | 00:19:13.515032 | 0 |
| Compra primero: A compra | 00:19:14.073296 | 00:19:14.747784 | 0 |
| Compra primero: B merma | 00:19:14.125229 | 00:19:14.926223 | 0 |

Se observaron los prefijos reales: aprobación bloquea su factura → usuario compartido → artículo; merma bloquea usuario compartido → artículo, seguido de demanda/FIFO/kárdex. Período y cuentas se validan con sus locks compartidos. Los eventos interiores contables de nivel 2→1 no se interpretaron como commits exteriores. Todos los PDO terminaron sin transacción; una sola operación comercial por worker, sin reintentos.

## 4. Resultados persistidos y trazabilidad

### Merma primero

- Observador tras A: 3 unidades/C$60. Después de B: 7 unidades/C$260, promedio 37.142857.
- Merma ID 6, actor 4001: 5 unidades/C$100. Compra ID 7 registrada, aprobador 4002.
- Lote 6 → línea/factura 6: entrada 8, disponible 3, costo C$20. Lote 8 → línea/factura 7: entrada/disponible 4, costo C$50.
- Kárdex 9: entrada inicial +8/+C$160; 11: merma −5/−C$100, saldo 3/C$60; 12: compra +4/+C$200, saldo 7/C$260. La entrada original permaneció idéntica.
- CxP 8 → compra 7: original/pendiente C$200, estado pendiente.

### Compra primero

- Observador tras A: 12 unidades/C$360. Después de B: 7 unidades/C$210, promedio 30.000000. La merma releyó la posición posterior a la compra.
- Compra ID 9 registrada, aprobador 4001. Merma ID 7, actor 4002: 5 unidades/C$150.
- Lote 7 → línea/factura 8: entrada 8, disponible 3, costo C$20. Lote 9 → línea/factura 9: entrada/disponible 4, costo C$50.
- Kárdex 10: entrada inicial +8/+C$160; 13: compra +4/+C$200, saldo 12/C$360; 14: merma −5/−C$150, saldo 7/C$210. La entrada y el primer commit permanecieron idénticos tras la segunda operación.
- CxP 9 → compra 9: original/pendiente C$200, estado pendiente.

| Asiento nuevo | DEBE | HABER |
| --- | --- | --- |
| COM-00006 / COM-00008, preparación | 1.1.4 C$160 cada uno | 2.1.1 C$160 cada uno |
| MER-00006, merma primero | 6.8 C$100 | 1.1.4 C$100 |
| COM-00007, compra posterior | 1.1.4 C$200 | 2.1.1 C$200 |
| COM-00009, compra primero | 1.1.4 C$200 | 2.1.1 C$200 |
| MER-00007, merma posterior | 6.8 C$150 | 1.1.4 C$150 |

Las CxP iniciales 6/7 conservan C$160 cada una; no se pagaron obligaciones. Las cuentas/NIO son las ya verificadas en W02. ContabilidadService, AccountIntegrityService y validarCuadre se ejecutaron reales. Se comprobaron cabeceras/líneas/lot-FK, movimientos/referencias, CxP y partidas exactas, sin duplicados/huérfanos. No se usó precio de venta C$99 para valorar costo. No hubo actualizaciones perdidas ni stock negativo.

## 5. Errores, conservación y límites

**117 aserciones aprobadas, cero fallidas.** Ningún worker registró SQLSTATE de error, deadlock, timeout o rechazo de negocio. Los cuatro finalizaron con commit y proceso limpio. Se conservaron las filas W01/W02/W03 completas y, después de ambos órdenes, los resultados del primer artículo W04.

Se detectó una limitación del reloj artificial del arnés: preparación fijada a 15:00 y workers heredados de W03 fijados a 14:00. Por ello algunos timestamps comerciales sintéticos retroceden una hora. No se alteraron las filas ni los JSON para corregirlo, y la evidencia original se conserva. El orden de ejecución se acredita con UTC/monotónico reales, barreras, lecturas intermedias e IDs de kárdex, no con esos timestamps congelados. Tras la corrida se normalizó el worker W04 a 15:00 para futuras ejecuciones autorizadas, sin cambiar expectativas, importes o lógica ERP y sin repetir operaciones comerciales. El worker ejecutado antes de ese ajuste tenía SHA-256 `B329DDC3759E4A7FF14A9C3685318C2655F8849F369BC9F7EE7F27EB1BE82D13`.

Se mantuvieron los límites W03: lock waits de sesión 12 s, barreras 20 s, espera observable 8 s, worker PHP 45 s, coordinador 60 s y watchdog PowerShell 90 s. Solo se podrían terminar handles de procesos propios; no fue necesario y no se utilizó SQL KILL.

Cobertura acotada: un artículo no fraccionable por orden y servicios/controlador reales, con pausas deterministas que eligen quién obtiene primero el mutex. No demuestra ausencia universal de deadlocks, todas las intercalaciones, múltiples artículos, integridad temporal de timestamps sintéticos, V2/H03, restitución H04, middleware/kernel HTTP o autorización PIN/RBAC empresarial. AC-05 continúa pendiente; no se crearon decisiones económicas nuevas.

Archivos añadidos únicamente en tests/LabWindows: W04Support.php, w04-preflight.php/.ps1, w04-prepare.php/.ps1, w04-worker.php, w04-coordinator.php y run-w04.ps1; este informe y tres JSON en docs/lab-w04. Fuera del repositorio, solo fixtures/IPC/evidencia/log bajo E:\salon-lab-w01. No se modificaron servicios funcionales, helpers/evidencias W01/W02/W03, esquema, permisos, migraciones, Laragon, H03/H04/H06/R01 o AC-04/AC-05. Sin acceso a las bases protegidas, restauraciones, backups, seeders generales, suites generales o Git de escritura.

Verificación final sin SQL: lint de 23 PHP y parser de 19 PowerShell correctos; JSON/lista de 117 aserciones y hashes W01/W02/W03/W04 comprobados. El ajuste del reloj del worker pasó lint; no se repitió la corrida ni se modificaron sus resultados.

Selección ejecutada:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File E:/laragon/www/salon-erp/tests/LabWindows/run-w04.ps1
```

El launcher rechaza una corrida completa existente y cada worker rechaza reutilizar su identidad; no hay reset ni retry automático. Evidencias originales en E:\salon-lab-w01\evidence\w04-preflight.json, w04-prepared.json y LAB-W04-0001.json; barreras en run\LAB-W04-0001. Se detuvo el trabajo tras LAB-W04. La instancia manual y sus datos se conservaron; no se inició H09 ni otro módulo.
