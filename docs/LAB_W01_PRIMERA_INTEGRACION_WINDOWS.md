# LAB-W01/W03 — Primera integración Windows H01

**Completado el 2026-12-02:** integración real H01 satisfactoria sobre MySQL 8.4.3 independiente: **1 caso positivo, 4 negativos y 50 aserciones**. La persistencia se comprobó desde una segunda conexión restringida. Se detuvieron los escenarios después de H01 conforme a la autorización; no se ejecutaron compras, mermas, H05, H06 ni suites generales.

Evidencia: [resultado completo](lab-w01/h01-result.json), [ACL/DPAPI/listener](lab-w01/artifact-verification.json), [DDL aplicado](../tests/LabWindows/schema.sql), [runner explícito](../tests/LabWindows/h01.php) y [bootstrap independiente](../tests/LabWindows/bootstrap.php). Se usaron aserciones de un runner PHP; no se presenta como una suite PHPUnit.

## 1. Identidad efectiva

| Elemento | Valor comprobado |
| --- | --- |
| Binario, reutilizado solo como ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 del binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Versión SQL | `8.4.3` |
| Configuración exclusiva | `E:\salon-lab-w01\my.ini` |
| Datadir confirmado por SQL | `E:\salon-lab-w01\data\` |
| UUID nuevo, fijado desde auto.cnf y confirmado por SQL | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Conexión/esquema | `127.0.0.1:3317 / salon_lab_core` |
| Procesos Windows actuales | Monitor PID `12736`, hijo servidor PID `12468` |
| Listener | Únicamente `127.0.0.1:3317` para ambos procesos |
| Rutas SQL efectivas | Logs, temporales y PID exclusivamente bajo `E:\salon-lab-w01` |
| SHA-256 configuración efectiva | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PHP / Laravel efectivos | CLI `8.3.30` / `13.23.0` |
| Herramientas disponibles | Composer `2.9.4`, PHPUnit `12.5.33`; sin instalar dependencias |

SQL mode exacto: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Motor InnoDB y roles activos `NONE`. `partial_revokes=1` evita interpretar los guiones bajos del esquema como comodines de grants.

La raíz no existía y E: tenía 56.761.028.608 bytes libres. Se repitieron hash, rutas, ausencia de reparse points/junctions, servicios, procesos y puerto antes de crearla. El reconocimiento no encontró servicios/procesos MySQL/MariaDB activos ni listeners en 3306/3307/3317. Se inicializó una sola vez con `--initialize`, nunca sin autenticación.

La instancia queda **en ejecución manual**, sin servicio Windows ni arranque automático. X Plugin, named pipe, shared memory, binlog y LOCAL INFILE desactivados; `secure_file_priv=NULL`. No se configuraron canales de replicación y su inicio está deshabilitado. No se modificó firewall ni se abrió acceso remoto.

Frente a Laragon se comparten solamente los binarios: configuración, puerto, proceso, datos, logs y temporales son nuevos. Existe el directorio histórico `E:\laragon\data\mysql-8.4`; no se enumeró su contenido. También existe `E:\sga-lab`, que no se reutilizó. No se conocen ni se atribuyen UUID/grants/configuración SQL efectiva a servidores históricos porque no se conectó a ellos. Debian permaneció fuera del alcance.

## 2. Cuentas y secretos

| Cuenta @127.0.0.1 | Grants exclusivamente en salon_lab_core |
| --- | --- |
| lab_w01_provision | SELECT, INSERT, CREATE, REFERENCES |
| lab_w01_runtime | SELECT, INSERT, UPDATE, DELETE |
| lab_w01_observer | SELECT |

Se comprobó `SHOW GRANTS FOR CURRENT_USER()` antes de DDL y pruebas. `USAGE ON *.*` no concede privilegios globales. La guarda exige el conjunto exacto y rechaza grants adicionales, roles activos y GRANT OPTION. Runtime carece de DDL/FILE y de privilegios globales. El administrador inicial de la instancia nueva solo se utilizó para contraseña, esquema y cuentas; nunca para H01.

Secretos aleatorios generados en memoria, almacenados en archivos separados cifrados DPAPI CurrentUser bajo `E:\salon-lab-w01\secrets`. La ACL raíz está protegida con dos entradas, propietario y SYSTEM; se verificaron también los cuatro archivos de secretos. No se imprimieron contraseñas ni se pasaron por argumentos o variables de entorno. PHP recibió secretos por stdin. El runner solo recibe runtime/observer y rechaza claves adicionales.

MySQL escribe necesariamente su contraseña temporal expirada en el log al inicializar: ese archivo estuvo bajo ACL privada desde su creación. Tras rotarla se ocultó el texto obsoleto, con comprobación final, y no se copió el log al repositorio. La cuenta expirada no admite SELECT antes de ALTER USER; para esa primera rotación se fijaron primero PID, ejecutable/hash, comando/configuración, listener loopback, UUID de disco y versión del handshake. Inmediatamente después se verificó identidad SQL antes de crear esquema, cuentas y fixtures.

DPAPI/ACL no proporcionan aislamiento frente al mismo propietario capaz de descifrar sus archivos ni frente a SYSTEM.

## 3. Esquema mínimo y fixture

Nueve tablas InnoDB, nueve PK y once FK. Sin vistas, triggers, rutinas, eventos, tablas de migraciones ni objetos H03/H06.

| Objetos | Función |
| --- | --- |
| items | Persistencia real del artículo |
| providers, users, periodos_contables | Dependencias técnicas FK; vacías |
| lotes, stock_ledger_entries | Comprobar ausencia de stock/kárdex ficticios |
| purchase_invoices, purchase_invoice_lines | Comprobar ausencia de compras ficticias |
| asientos_contables | Comprobar ausencia de asientos ficticios |

DDL derivado estáticamente de las migraciones de items/proveedores/volumen/unidad/soft deletes/lotes, SCM 2026-10-14 y períodos/asientos. **No se ejecutaron migraciones ni seeders.** `users` contiene solo la PK requerida por las FK. El esquema es un recorte técnico para este caso; no reproduce autenticación/RRHH ni habilita fielmente otros casos de uso. Se conservaron precisión legacy, restricciones y FK pertinentes. No se insertaron usuarios, proveedores, períodos, cuentas contables o saldos.

SHA-256 del DDL aplicado: `418bd83b464978c3c25a15cd5d66c68f103701be111b09c2d43935238d2655b9`.

Fixture conservado: ID `1`, código `LAB-W01-0001-EMPTY`, nombre `LAB-W01-0001 synthetic catalogue item`, tipo `producto_interno`, precio C$ `125.00`, fraccionable, capacidad `250.00 ml`, cantidad `0`, volumen abierto `0.00`, costo promedio `0.000000`. La capacidad es metadato, no stock. Etiqueta secuencial determinista por corrida, sin borrar ni resetear.

## 4. Ejecución y aserciones

Se invocó `InventarioController::store` real con Request, macro de validación Laravel original, validador, verificador SQL de presencia/unique, modelo Articulo, Eloquent, PDO/MySQL y fábrica real de respuestas JSON. No se usaron mocks ni simulación de persistencia.

| Caso | Resultado |
| --- | --- |
| Alta sin campos físicos | JSON 200, un INSERT real, artículo persistido |
| Estado inicial | Cantidad 0, volumen abierto 0.00, costo 0.000000 |
| Efectos laterales | Cero lotes/kárdex/compras/líneas/asientos; otras ocho tablas idénticas |
| existencia_actual=7 | ValidationException con estado 422, sin escrituras ni cambios |
| current_volume=12.50 | Mismo rechazo sin efectos |
| existencia_actual=0 | Rechazo aun siendo cero |
| current_volume=NULL | Rechazo aun siendo NULL |

**50 aserciones aprobadas.** PDO runtime y observador coexistieron con IDs MySQL distintos, `15` y `16`, con autocommit activo. No hubo transacción exterior que ocultara commits. Observador leyó la fila después del retorno del controlador y comparó snapshots completos de las nueve tablas después de cada rechazo. Laravel terminó con nivel transaccional cero y PDO sin transacción abierta. El JSON conserva fila, identidad, grants y todas las aserciones.

Reproducción futura desde el mismo propietario Windows y con la instancia activa:

```powershell
powershell.exe -NoProfile -ExecutionPolicy Bypass -File E:/laragon/www/salon-erp/tests/LabWindows/run-h01.ps1
```

Añade un artículo sintético con nueva etiqueta; **no se repitió después del primer éxito**. No requiere argumentos con contraseñas. La excepción ExecutionPolicy afecta solo al proceso, sin cambiar la política del sistema.

Evidencia externa original: `E:\salon-lab-w01\identity.json`, `evidence\provision.json`, `evidence\schema.json`, `evidence\LAB-W01-0001.json` y `evidence\artifact-verification.json`. Las dos copias enlazadas al comienzo no contienen secretos ni datos empresariales.

El inicializador rechaza una raíz existente; el aplicador DDL rechaza esquema no vacío. No volver a ejecutarlos como reset. No hay limpieza automática ni autorización implícita para destruir el laboratorio. `verify-artifacts.ps1` verifica archivos/ACL/listener sin SQL.

## 5. Errores y correcciones exclusivas del laboratorio

1. El sandbox denegó CIM/escrituras externas y lectura de evidencia con ACL privada; se utilizaron las escalaciones exigidas. ExecutionPolicy bloqueó inicialmente scripts: excepción solo por proceso.
2. MySQL Windows creó monitor/hijo. La guarda se detuvo antes de SQL y se corrigió para exigir PID de mysqld.pid, padre aprobado, ambos ejecutables/comandos exactos, configuración/hash y único listener.
3. MySQL **1130**: `skip-name-resolve=ON` impedía resolver root@localhost desde TCP loopback. Se cambió solo el my.ini nuevo a OFF y se reiniciaron sus dos PID verificados, sin reinicializar ni desactivar autenticación. Todavía no había una sesión administrativa válida, por lo que ese reinicio fue por terminación de procesos. Datadir/UUID se conservaron. El [manual MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/data-directory-initialization.html) documenta la limitación.
4. El log abierto requirió lectura con FileShare.ReadWrite. La contraseña temporal se ocultó en posición y con igual longitud, sin truncar ni copiar el log abierto.
5. MySQL devolvió el literal `"NULL"` para secure_file_priv. La guarda esperaba SQL NULL y detuvo el esquema. Se aceptaron únicamente esas representaciones deshabilitadas; nunca cadena vacía/ruta irrestricta. Se reutilizó la contraseña administrativa ya rotada mediante DPAPI.

Ningún error exigió modificar ERP, migraciones, datos existentes o puertas H03/H06/R01. DDL y primera ejecución H01 finalizaron satisfactoriamente.

## 6. Archivos, garantías y límites

Cambios únicamente bajo `tests/LabWindows/` (configuración/manifiesto, inicialización/cuentas, identidad, DDL, bootstrap, runner y helpers), este informe y dos JSON en `docs/lab-w01/`. Fuera del repositorio solo se crearon archivos bajo `E:\salon-lab-w01`.

Verificación final de artefactos: lint de los seis PHP y parser de los ocho PowerShell correctos; JSON de evidencia/manifiesto válidos y hashes de ambas copias de evidencia comprobados. Los archivos son nuevos/sin seguimiento; no se ejecutó Git de escritura.

El bootstrap no carga .env, bootstrap/app.php, configuración cacheada, providers empresariales, tests/bootstrap.php, tests/TestCase.php, XML histórico ni launchers AC-04/AC-05. Solo registra un MySqlConnection sobre PDO verificado, sin réplica, conector alternativo o reconexión. Destino/cuentas están fijados; se deniegan los tres nombres protegidos y manifiestos distintos. Identidad, SQL mode, grants, rutas efectivas y motores se verificaron antes de fixtures y al terminar.

No es HTTP completo: no se ejercitaron kernel, middleware, CSRF, autenticación, servidor web o sesión. Tampoco concurrencia, compras/mermas, cuadre contable ni contratos H03/H06. Los negativos rechazan antes de escribir: no acreditan rollback InnoDB ante fallo posterior a INSERT.

No se seleccionaron ni consultaron salon_erp, salon_erp_test o salon_erp_bootstrap_check. No se conectó a instancias históricas, ni se leyeron credenciales/dumps, ni se hicieron restauraciones, importaciones, migraciones generales, seeders, RefreshDatabase, wipes o Git de escritura. Laragon/configuración/servicios, Debian y evidencia histórica permanecieron intactos. La garantía se basa en destinos fijos y operaciones realizadas, sin comparación SQL de bases protegidas.

Próximo escenario recomendable, **no ejecutado**: compra sintética legacy seguida de merma, con costo real y conciliación items/lotes/kárdex/asiento desde observador; ampliar antes solo dependencias técnicas necesarias, manteniendo H03/H06 cerrados. Corresponde a otra intervención porque el propietario pidió detener esta entrega tras la primera integración H01.
