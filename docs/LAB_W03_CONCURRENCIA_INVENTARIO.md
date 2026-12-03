# LAB-W03 — Concurrencia real InnoDB de inventario

**Completado el 2026-12-02: dos escenarios concurrentes y 81 aserciones aprobadas, cero fallidas.** Se observaron dos esperas reales de fila InnoDB, con dos procesos PHP y dos PDO distintos por escenario. Las mermas conservaron un saldo de **3 unidades/C$60**; los ingresos conservaron ambas compras con **12 unidades/C$260**. W01/W02 permanecieron idénticos. No se ejecutaron escenarios adicionales después del éxito.

Evidencia reproducible: [preflight](lab-w03/preflight.json), [preparación y snapshot](lab-w03/prepared.json), [resultado completo, procesos, trazas y esperas](lab-w03/result.json). SHA-256 del resultado: `3871C2846C06E839D69D07A13770384CC904842E005B76C6794985BF02D0F057`.

## 1. Identidad y protección

| Elemento | Comprobación efectiva |
| --- | --- |
| Binario | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Versión/endpoint/esquema | `8.4.3` / `127.0.0.1:3317` / `salon_lab_core` |
| Datadir | `E:\salon-lab-w01\data\` |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| PID MySQL | Monitor `12736`, servidor hijo `12468` |
| Configuración | `E:\salon-lab-w01\my.ini`, SHA-256 `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Objetos | Las mismas 16 tablas InnoDB y 24 FK; sin DDL |
| Coordinador PHP | PID `11968`, monitor SQL `32`, observador independiente `33` |

Antes de SQL se ejecutó Assert-LabServer de W01: hash, rutas sin reparse points, configuración/hash, UUID de disco, PID padre/hijo, comandos exactos y listener único de loopback. Después se verificaron por SQL UUID/datadir/puerto/versión, usuario/esquema, motor, SQL mode y grants exactos. No fue necesario arrancar ni reiniciar el servidor.

Runtime conserva SELECT/INSERT/UPDATE/DELETE solo en salon_lab_core; observador conserva solo SELECT. No se cargaron credenciales administrativas o de provisión ni se modificaron permisos. No se concedió PROCESS ni acceso adicional a performance_schema. Se reutilizaron las DSN fijadas y el DatabaseManager de W02, que rechaza otras conexiones/reconexión; no se cargaron .env, bootstrap empresarial ni launchers históricos. H03/H06 continuaron cerrados.

Se compararon hashes de evidencia tanto en el repositorio como en el laboratorio: W01 `181C45037636C888AA528675AD43F06F3DD8DB928C4624FD5E86643119B8429E` y W02 `FEA8B3DD5DF2F8EDA9CFD8A93997B1D76B8F10B73C2E702B14D15C182ED1EE15`. El snapshot completo inicial coincidió con W02. Antes/después de cada escenario y al final se compararon todas las columnas de todas las filas originales por PK: artículos, factura/línea, lote, merma, kárdex, CxP, asientos/detalles, cuentas y demás fixtures anteriores.

## 2. Fixtures nuevos y contratos reutilizados

Corrida `LAB-W03-0001`: usuarios técnicos nuevos 3001/3002 y proveedor sintético nuevo. No se cambiaron cuentas ni políticas; se reutilizaron las cuentas técnicas vigentes `1.1.4`, `2.1.1`, `6.8` y NIO de W02. Sin impuestos, descuentos, envío o pagos. Clasificación AC-05 y restitución H04 no se tocaron.

Los artículos se crearon vacíos mediante InventarioController. Toda existencia ingresó mediante CompraService real, nunca por UPDATE directo:

| Artículo/documento nuevo | Preparación |
| --- | --- |
| Artículo 3, LAB-W03-0001-MERMA | Compra registrada ID 3: 8 × C$20 = C$160 |
| Artículo 4, LAB-W03-0001-INCOME | Stock cero; compras retenidas ID 4: 5 × C$10 = C$50, e ID 5: 7 × C$30 = C$210 |

Las compras retenidas todavía no tenían stock/lotes/kárdex/CxP/asientos. La preparación conservó W01/W02 y terminó sin transacción exterior. Los workers ejecutaron MermaController::store o AprobacionService::aprobarCompra → CompraService::aprobarFactura, con InventarioService, StockLedger, FIFO, ContabilidadService y validarCuadre reales.

## 3. Barreras y evidencia de concurrencia

| Escenario | Worker A: PID / conexión | Worker B: PID / conexión |
| --- | --- | --- |
| Dos mermas de 5 sobre 8 | `8672 / 34` | `10980 / 35` |
| Dos aprobaciones sobre artículo 4 | `5156 / 37` | `12816 / 36` |

Se lanzaron mediante proc_open dos intérpretes PHP independientes por escenario. Los PID publicados por cada worker coincidieron con los devueltos al crearlos. Cada worker abrió su PDO runtime propio; ningún worker reutilizó el PDO del coordinador u observador. Secretos únicamente por stdin, sin argumentos/env/archivos de texto plano.

Las barreras son archivos JSON publicados mediante rename bajo `E:\salon-lab-w01\run\LAB-W03-0001`. Se instrumentaron exclusivamente eventos reales Laravel, sin modificar el ERP:

1. TransactionBeginning publica que ambos workers ya están dentro de transacciones reales de nivel 1. Ambos esperan autorización de avance del coordinador.
2. A avanza hasta QueryExecuted del primer SELECT FOR UPDATE sobre el artículo. Publica `locked` y permanece dentro de la transacción, conservando ese lock.
3. B avanza y publica su intento en beforeExecuting del mismo mutex; ejecuta realmente el SELECT y queda bloqueado en MySQL.
4. Antes de liberar A, el coordinador exige simultáneamente: contador InnoDB de esperas mayor que cero, consulta activa de la conexión B sobre items FOR UPDATE, A todavía sin commit y B todavía sin publicar adquisición. El observador confirma además que no cambió el snapshot persistido.
5. Solo tras guardar esa evidencia se libera A. Después de su commit, B adquiere el mutex y se pausa de nuevo. El observador lee el estado confirmado de A antes de permitir que B continúe. Finalmente se observan el resultado y commit/rollback de B.

La pausa ocurre después de adquirir el lock mediante el SQL real del servicio, antes de proseguir sus efectos. No se añadieron locks SQL alternativos. Los ciclos de polling de 10 ms son solo una cadencia de IPC: **no constituyen la prueba de concurrencia**.

| Métrica observada | Mermas | Ingresos |
| --- | --- | --- |
| Innodb_row_lock_current_waits: antes/durante/después | 0 → 1 → 0 | 0 → 1 → 0 |
| Innodb_row_lock_waits acumulado: antes/después | 0 → 1 | 1 → 2 |
| Incremento Innodb_row_lock_time, métrica global | 108 ms | 109 ms |
| Tiempo del SELECT de B registrado por Laravel | 109.79 ms | 109.71 ms |
| Consulta B en vuelo | items.id=3 FOR UPDATE | items.id=4 FOR UPDATE |
| Estado SHOW FULL PROCESSLIST | statistics | statistics |

`statistics` por sí solo no prueba un lock. La evidencia combina esa consulta en vuelo, el contador de fila, los eventos de adquisición/intento y la transacción A retenida sobre el mismo artículo. MySQL documenta [los contadores InnoDB](https://dev.mysql.com/doc/refman/8.4/en/server-status-variables.html) y el [acceso a los threads propios sin PROCESS](https://dev.mysql.com/doc/refman/8.4/en/show-processlist.html). Solo se conservaron las filas de proceso correspondientes a A/B. Los contadores son globales de esta instancia independiente; no se obtuvo un grafo data_lock_waits ni IDs internos de todos los locks.

## 4. Orden de locks y transacciones

Las trazas completas guardan UTC real con microsegundos, reloj monotónico, SQL con placeholders/bindings sintéticos, nivel transaccional, adquisición y duración:

Las fechas comerciales del fixture se fijaron para reproducibilidad; las marcas de las barreras/transacciones y sus límites usan el reloj real, independiente de esa fecha sintética.

- Merma: usuario compartido → artículo exclusivo → relecturas de artículo → lotes FIFO/último kárdex → período/cuentas compartidos. B relee el stock confirmado y rechaza antes de una salida válida adicional.
- Aprobación: factura propia exclusiva → usuario compartido → artículo exclusivo → relecturas → último kárdex → período/cuentas compartidos. Los documentos 4 y 5 son distintos y ambos son válidos.

Son los SELECT de bloqueo explícitos observados, incluidas sus repeticiones; no se presenta como un inventario exhaustivo de locks implícitos de FK/índices InnoDB.

| Transacción exterior | Inicio UTC | Fin UTC | Resultado |
| --- | --- | --- | --- |
| Merma A | 23:23:13.587189 | 23:23:13.910365 | Commit, nivel final 0 |
| Merma B | 23:23:13.587209 | 23:23:14.066385 | Rollback por existencias insuficientes, nivel 0 |
| Ingreso A | 23:23:14.598506 | 23:23:15.154116 | Commit, nivel 0 |
| Ingreso B | 23:23:14.598364 | 23:23:15.365597 | Commit, nivel 0 |

Las transacciones interiores contables alcanzaron nivel 2 y retornaron a 1 antes del commit exterior; esos eventos no se confunden con un commit físico independiente. Ningún PDO quedó en transacción. Cada worker tuvo exactamente un inicio exterior: sin reintentos comerciales automáticos.

## 5. Resultados físicos y monetarios

| Operación | Resultado confirmado |
| --- | --- |
| Merma A | Retira 5 unidades; documento merma ID 4, actor 3001, valor C$100 |
| Merma B | Rechazo coherente: «Existencias insuficientes para LAB-W03-0001-MERMA synthetic resale units.» |
| Saldo artículo 3 | 3 unidades, costo C$20, valor de libro C$60; lote 3 conserva entrada 8/disponible 3 |
| Ingreso A | Compra 4 aprobada por 3001, 5 unidades a C$10 |
| Ingreso B | Compra 5 aprobada por 3002, 7 unidades a C$30 |
| Saldo artículo 4 | 12 unidades, valor C$260, costo promedio `21.666667` = redondeo de 260/12 |

El observador confirmó primero el estado después de A (3 unidades en merma; 5 unidades en ingresos) mientras B seguía retenido por el arnés tras adquirir el mutex. En merma, el snapshot final completo fue idéntico al de ese primer commit: B no dejó ningún efecto persistido. No hubo stock negativo, salida doble, pérdida de actualización ni asiento de la operación rechazada.

| Kárdex nuevo | Origen/documento | Movimiento/valor | Saldo cantidad/valor |
| --- | --- | --- | --- |
| ID 5 | Compra inicial 3 | +8 / +C$160 | 8 / C$160 |
| ID 6 | Merma 4 | −5 / −C$100 | 3 / C$60 |
| ID 7 | Compra 4, worker A | +5 / +C$50 | 5 / C$50 |
| ID 8 | Compra 5, worker B | +7 / +C$210 | 12 / C$260 |

El movimiento inicial quedó inmutable. Los lotes 4 y 5 apuntan a líneas 4 y 5, pertenecientes a compras 4 y 5; disponibles 5 a C$10 y 7 a C$30. El orden de kárdex 7→8 coincide con los commits observados: A se confirmó y se leyó antes de liberar B para escribir.

| Asiento nuevo | DEBE | HABER |
| --- | --- | --- |
| COM-00003, preparación | 1.1.4 C$160 | 2.1.1 C$160 |
| MER-00004, worker merma A | 6.8 C$100 | 1.1.4 C$100 |
| COM-00004, ingreso A | 1.1.4 C$50 | 2.1.1 C$50 |
| COM-00005, ingreso B | 1.1.4 C$210 | 2.1.1 C$210 |

CxP nuevas 3/4/5, vinculadas a compras 3/4/5, mantienen pendientes C$160/C$50/C$210. No se pagaron. Todos los asientos usaron los métodos contables reales y cuadraron; no se inventó un criterio AC-05. Las FK siguieron habilitadas y los snapshots conservan la trazabilidad de cabeceras/líneas/lotes/kárdex/CxP/asientos. No quedaron documentos o lotes huérfanos de la operación rechazada.

## 6. Aserciones, errores y límites

Las **81 aserciones** incluyen procesos/PDO distintos, ambas transacciones iniciadas, lock de A retenido, espera SQL observable de B, aislamiento del observador, resultados de dominio, conservación de entradas/saldos/costos, asientos exactos, documentos anteriores idénticos, nivel final cero, ausencia de reintentos y salida limpia de los cuatro procesos. No hubo SQLSTATE de error detectado, deadlock, timeout ni fallo del arnés durante la ejecución. El rechazo B es de dominio y no un error SQL.

Límites configurados: innodb_lock_wait_timeout y lock_wait_timeout de sesión 12 s; barreras 20 s; observación de espera 8 s; worker PHP 45 s; coordinador PHP 60 s y límite de proceso desde PowerShell 90 s. La terminación excepcional usa únicamente handles/PID de procesos creados por el arnés; no SQL KILL ni procesos ajenos. No fue necesario activar esa terminación. No se cambió configuración global del servidor.

El arnés selecciona deliberadamente A como primer dueño del mutex para obtener una intercalación reproducible. Son operaciones y esperas InnoDB reales, no dos llamadas secuenciales, pero no representan todas las intercalaciones. Dos escenarios aprobados no demuestran ausencia universal de deadlocks. No se probaron múltiples artículos, adquisiciones inversas, sesiones con otros aislamientos, cancelación durante commit, V2/H03, restitución H04, kernel/middleware HTTP o roles/PIN empresariales. El actor autenticado técnico y la sesión array son los de W02.

Archivos nuevos: W03Support.php, w03-preflight.php/.ps1, w03-prepare.php/.ps1, w03-worker.php, w03-coordinator.php y run-w03.ps1 bajo tests/LabWindows; este informe y tres JSON bajo docs/lab-w03. Fuera del repositorio, solo fixtures SQL y archivos IPC/evidencia/log bajo E:\salon-lab-w01. No se modificaron helpers W01/W02 ni código funcional, esquema, permisos, migraciones, Laragon, AC-04/AC-05, H03/H04/H06/R01 o políticas económicas. Sin acceso a las tres bases protegidas, backups, restauraciones, suites generales o Git de escritura.

Verificación final de archivos: lint de los 18 PHP y parser de los 16 PowerShell correctos; JSON/lista de 81 aserciones y hashes W01/W02/W03 comprobados. Después del éxito no se ejecutó más SQL ni se repitieron los escenarios.

Selección ejecutada:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File E:/laragon/www/salon-erp/tests/LabWindows/run-w03.ps1
```

El launcher rechaza repetir una corrida completa y cada worker rechaza reutilizar su identidad de escenario. La preparación también es de aplicación única; no hay resets ni reintentos automáticos. Evidencia original: E:\salon-lab-w01\evidence\w03-preflight.json, w03-prepared.json y LAB-W03-0001.json; IPC en run\LAB-W03-0001. La instancia permanece en ejecución manual y conserva todos los datos sintéticos.

Próxima prueba recomendada, **no ejecutada**: compra/aprobación contra merma sobre un mismo artículo no fraccionable, invirtiendo qué operación adquiere primero el mutex y comprobando el costo de salida en ambos órdenes. Requiere otra intervención; no se inició H05, H06 ni H09.
