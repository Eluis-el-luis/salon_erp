# LAB-W14 — Reembolso F1c: instalación parcial detenida

Fecha **2026-12-04**. **LAB-W14 no completado.** El preflight SQL pasó y se preparó un manifiesto de treinta sentencias. Se confirmaron **tres DDL**, todos sobre `cash_sessions`; la verificación posterior de la tercera falló en el normalizador de expresiones del arnés. **Quedan 27 sentencias sin ejecutar.** Se detuvo inmediatamente, se revocaron los permisos temporales y se inspeccionó el estado mediante PDO nuevos.

**No se habilitó capacidad F1c ni se ejecutaron fixtures comerciales, reembolsos, negativos, rollback de negocio o concurrencia.** No se modificaron servicios funcionales ni migración. No se borraron columnas, marcadores o evidencia y no se intentó reconstruir o reanudar la instalación.

Evidencia nueva:

- [Preflight SQL](lab-w14/preflight.json): identidades, esquema, parent types, snapshot histórico, hashes y selftest.
- [Instalación detenida](lab-w14/install.json): tres SQL confirmados, punto de fallo, metadata/SHOW CREATE y revocaciones.
- [Inspección posterior de lectura](lab-w14/inspection.json): estado real, grants, valores históricos y expresión generada sin normalizar.
- [Manifiesto DDL cerrado](../tests/LabWindows/w14-ddl-manifest.json): treinta operaciones, hashes, definiciones de columnas, dependencias y privilegios.

## A. Instalación de esquema

### A.1 Identidad y preflight

| Control | Resultado efectivo |
| --- | --- |
| MySQL / endpoint / esquema | **8.4.3 / 127.0.0.1:3317 / salon_lab_core** |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:\salon-lab-w01\data\` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración / SHA-256 | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Proceso / monitor / listener | **6956 / 3816 / 127.0.0.1:3317**, parentesco y argumentos verificados |
| Preflight PDO | Runtime **58**, observador **59**, provisionador **60** |
| DDL / observador | Provisionador **63**, observador **62**, runtime **61**; administrador **64** exclusivamente para grants |
| Inspección final PDO nuevos | Runtime **65**, observador **66**, provisionador **67**; sin administrador |

Se ejecutaron `Assert-LabServer` y `LabIdentity`, verificando rutas sin redirecciones, binario/configuración, UUID de disco y SQL, procesos efectivos/parentesco/listener, versión, datadir, esquema, usuario, InnoDB, modos y permisos. El servidor estaba activo: no se arrancó, reinició, reconstruyó o restauró.

Roles efectivos **NONE**. SQL mode: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Cada PDO tiene DSN fijo al laboratorio; sin bootstrap empresarial, `.env` o TestCase histórico.

La metadata completa coincidió con el esquema F1b final de R1B: **42 tablas InnoDB**, ocho FK F1b / veintitrés columnas referenciantes y restricciones previas intactas. Se verificó ausencia total de columnas/índices/constraints/tablas F1c antes de empezar, además de las **742 filas** de la proyección final W13-R2. Las columnas padre existentes necesarias para las FK propuestas resultaron BIGINT UNSIGNED. La compatibilidad efectiva de los veintisiete DDL pendientes **no llegó a probarse en MySQL**.

### A.2 Manifiesto y selftest offline

Migración inmutable: `database/migrations/2026_12_04_000001_create_cash_refund_trace.php`.

- SHA-256 de migración: **`284a039c92616136619735eb8e57431794166ccec361673a7eba2182562c531d`**.
- SHA-256 lógico del manifiesto: **`2579ddd6e00d042e5a20f287a3998a225eb6f685ce69d9d903cf62b53ffb2fa6`**.
- Hash lógico sobre JSON compacto con `JSON_UNESCAPED_SLASHES`, excluyendo únicamente `manifest_sha256`.

El compilador offline extrae declaraciones Blueprint y literales SQL de la fuente fijada por hash mediante tokens PHP. No invoca `up()`/`down()`, Artisan o una conexión. Su MySqlConnection contiene una closure que lanza excepción si se intenta abrir PDO; la construcción se ejecutó con PHP `-n`, **sin drivers PDO**.

Treinta sentencias reconocidas antes del primer DDL: seis columnas aditivas, nueve UNIQUE, nueve FK, cuatro CHECK y dos CREATE TABLE. El JSON incluye posición, SQL/hash individual, operación/objeto, privilegios, prefijo requerido y declaraciones de columnas. El recognizer solo admite igualdad de tokens contra la sentencia autorizada de esa posición; tolerar identificadores sin backticks no abre un parser SQL general.

**249 comprobaciones offline aprobadas:** reconocimiento de las treinta sentencias, variantes delimitadas/no delimitadas, orden/dependencias, hashes/privilegios y rechazo de SQL alterado, fuera de orden, destructivo o ajeno. Se ensayó comparación de grants como conjuntos por usuario/host/objeto/privilegio y rechazo de faltantes/excesos. El selftest no cubrió correctamente la representación escapada que devolvería INFORMATION_SCHEMA para una expresión con literales: esa es la carencia que causó la parada posterior.

### A.3 DDL confirmado y punto exacto de fallo

Ejecutado por **lab_w01_provision@127.0.0.1**, conexión **63**:

| Posición | Sentencia | SQLSTATE / duración | Verificación |
| ---: | --- | --- | --- |
| **1** | `alter table cash_sessions add cash_refund_version tinyint unsigned null` | **00000 / 313,060 ms** | Definición verificada |
| **2** | `alter table cash_sessions add fund_evidence json null` | **00000 / 338,271 ms** | Definición verificada |
| **3** | `alter table cash_sessions add f1c_open_owner bigint unsigned as (CASE WHEN cash_refund_version = 1 AND estado = 'abierta' THEN user_id ELSE NULL END) stored` | **00000 / 1889,605 ms** | Persistida; tipos/nulabilidad/EXTRA verificados después, pero comparación semántica automática no aprobada |

El manifiesto/evidencia conservan las sentencias exactas con backticks y sus SHA-256. La posición **4**, UNIQUE `cash_sessions_f1c_open_owner_unique`, **no se envió** al servidor. El último SQL intentado sí fue aceptado: el fallo ocurrió al inspeccionar su expresión persistida, no durante su ejecución.

Error: **RuntimeException `Unrecognized DDL token`**, en `W14Contract.php`, llamado por `W14Expression` durante `W14::state` posterior a DDL 3. Sin SQLSTATE/driver error de rechazo; los tres DDL devolvieron 00000.

La fuente contiene:

```sql
CASE WHEN cash_refund_version = 1 AND estado = 'abierta' THEN user_id ELSE NULL END
```

INFORMATION_SCHEMA devolvió la expresión con charset y comillas escapadas:

```text
(case when ((`cash_refund_version` = 1) and (`estado` = _utf8mb4\'abierta\')) then `user_id` else NULL end)
```

En cambio, SHOW CREATE TABLE muestra el literal SQL sin esos escapes de representación:

```sql
`f1c_open_owner` bigint unsigned GENERATED ALWAYS AS
((case when ((`cash_refund_version` = 1) and (`estado` = _utf8mb4'abierta'))
then `user_id` else NULL end)) STORED
```

El normalizador preparado contemplaba un charset seguido inmediatamente de comilla, pero no esa variante escapada. **Causa confirmada del fallo del arnés**, con ambas representaciones guardadas. No se afirma que la columna sea económicamente incorrecta ni se cambia su definición para evitar el parser. La inspección final registra expresamente `generated_expression_semantic_parser_passed=false`.

Se respetó la instrucción de instalación parcial: detenerse inmediatamente y no ejecutar escenarios comerciales. No se corrigió el normalizador para reanudar en esta intervención, no se repitieron las primeras sentencias y no se simuló una fila de migración completa.

### A.4 Permisos temporales

A las **11:25:45 UTC** se concedieron ALTER/INDEX por tabla al provisionador sobre **cash_sessions, sales, pagos y asientos_contables**, todas existentes. CREATE/REFERENCES provenían de sus permisos originales del esquema. No se concedieron permisos sobre tablas inexistentes ni privilegios globales efectivos.

Al fallar, se revocaron los cuatro grants en orden inverso, entre **11:25:48 y 11:25:49 UTC**. Cero errores de revocación. La inspección posterior confirmó exactamente:

- Provisionador: USAGE global, SELECT/INSERT/CREATE/REFERENCES del esquema y los tres ALTER históricos sobre `periodos_contables`, `providers`, `purchase_invoices`.
- Runtime: USAGE global y SELECT/INSERT/UPDATE/DELETE únicamente sobre `salon_lab_core.*`; sin DDL.
- Observador: USAGE global y SELECT del esquema.

Administrador exclusivamente para concesiones/revocaciones, nunca runner funcional. Secretos DPAPI por stdin privado; sin argumentos/credenciales en evidencia. Esperas de metadata/filas delimitadas a diez segundos; arnés de instalación con límite temporal de 180 segundos y registro propio antes/después de cada DDL.

### A.5 Estado estructural final

| Elemento | Estado real |
| --- | --- |
| Tablas | **42 InnoDB**, ninguna tabla F1c nueva |
| Nuevas columnas | Solo `cash_sessions.cash_refund_version`, `fund_evidence`, `f1c_open_owner` |
| Tipos / nulabilidad / default | TINYINT UNSIGNED, JSON, BIGINT UNSIGNED; todas nullable y default NULL; tercera STORED GENERATED |
| Valores | Las tres columnas NULL en todas las sesiones anteriores |
| UNIQUE `f1c_open_owner` | **Ausente** |
| Otras columnas F1c en sales/pagos | **Ausentes** |
| CHECK / FK / índices F1c | **Ninguno instalado** |
| `cash_refunds`, `cash_refund_payments` | **Ausentes** |
| Satisfechas / pendientes | **3 / 27**, posiciones pendientes **4–30** del manifiesto original |

Después de retirar únicamente esas tres columnas de la metadata comparada en memoria, el esquema previo coincide exactamente con el preflight. No se debe invocar `up()` ni volver a ejecutar el manifiesto completo sobre este estado.

## B. Validación de capacidad

**No iniciada.** La dependencia estructural falló; no se implementó ni registró un proveedor que autorice F1c y no se abrieron las puertas F1b/F1c/H03/H04-B/H06.

La lectura focalizada detectó además un impedimento independiente que debe resolverse antes de autorizar un fondo:

- `CashRefundFunds::position` calcula apertura más pagos vinculados menos reembolsos registrados. No conoce salidas generales de Caja sin sesión.
- `FondosService::resolver` y `efectivoNioDisponible` rechazan una sesión F1c para los flujos heredados que pasan por ellos.
- **PagoProveedorService::registrar** admite efectivo, bloquea CxP y emite pago/asiento sin identificar sesión de origen ni pasar por ese rechazo. `ContabilidadService::contabilizarPagoProveedor` acredita **1.1.1** cuando el método es efectivo.
- **RetiroController::store** registra efectivo y llama a la contabilidad sin fondo/sesión ni mutex compartido con F1c. No se ejecutó un retiro para demostrarlo.
- Runtime conserva DML a nivel de esquema; esos grants no constituyen una restricción exclusiva por sesión. La migración F1c agrega relaciones e identidad de reembolso, pero no atribuye automáticamente tales salidas a un fondo físico.

**Confirmado por código:** existen escritores no atribuidos a sesión y la proyección no los integra. **No probado por SQL:** que un retiro o abono concreto haya consumido el efectivo del futuro fondo F1c. Precisamente falta información para excluir o acreditar esa pertenencia. No se presentará la ausencia de invocaciones desde el arnés, un nombre, un booleano o el saldo global del mayor como prueba de exclusividad.

La consulta de TRIGGERS del preflight devolvió cero objetos visibles al observador; con sus permisos mínimos eso no certifica por sí solo inexistencia de toda protección adicional. No se elevó a prueba de exclusividad. Se conserva el requisito de demostrar restricciones/rutas efectivas mediante una intervención específica, sin modificar servicios o políticas silenciosamente.

## C. Ejecución de negocio

**No ejecutada.** No se crearon supervisor, cajero, sesión, compra, venta, cobro, vuelto, recepción o comprobante LAB-W14. No se probó el escenario 250 − 50 − 200 = 0 en MySQL. No se afirma restitución F1b/F1c, REV-ING único, arqueo conciliado o entrega de dinero. La evidencia aislada F1c anterior se conserva, pero no sustituye esa prueba SQL.

## D. Negativos

**No ejecutados en SQL.** Caja cerrada, fondo distinto/insuficiente, USD/mixto, cobro incompleto, PIN/evidencia, UUID/replay, espejo incompatible, CHECK/FK/UNIQUE, otra conexión y escritor no autorizado quedan pendientes. No se fabricaron movimientos o datos históricos para conseguir un rechazo.

Las comprobaciones offline del manifiesto y de conjuntos de grants son pruebas del arnés, no negativos de operaciones comerciales ni validación efectiva de constraints pendientes.

## E. Rollback

**Rollback de negocio no ejecutado.** No hubo escrituras físicas, contables, de reembolso o salida de fondos LAB-W14. La revocación de permisos fue limpieza administrativa, no prueba de rollback comercial. Los tres DDL son durables y permanecen: no se les atribuye rollback transaccional.

Las tres conexiones nuevas de inspección terminaron fuera de transacción. Los puntos posteriores a restitución, comprobante y salida/evidencia siguen pendientes.

## F. Concurrencia y regresiones

**Concurrencia no iniciada.** Siguen pendientes la carrera entre dos reembolsos, devolución contra cierre, compra contra anulación, replay tras commit incierto y orden inverso de locks. No se lanzaron workers ni se declara ausencia de deadlocks.

No se repitieron las pruebas funcionales históricas F1a/F1b o sesiones tradicionales, por detenerse en instalación. Su código/evidencia anterior permanece preservado; eso no equivale a una regresión funcional SQL nueva. Ninguna sesión tradicional recibió un marcador F1c y no se transformaron fondos históricos.

## G. Preservación, comprobaciones y recuperación necesaria

La inspección final mediante runtime **65**, observador **66** y provisionador **67** verificó:

- **742 filas / 42 tablas** idénticas a la proyección W13-R2 por PK/conteo; usuarios en su proyección segura, sin exportar credenciales.
- **179 hashes** protegidos de documentación, evidencia, marcadores y fuentes idénticos al preflight. Los cambios funcionales autorizados de F1c ya estaban presentes al tomar ese baseline; no se confundieron con los hashes anteriores de F1b.
- Datos nuevos de columnas exclusivamente NULL, sin backfill o reinterpretación.
- W11 intacto: kárdex **C$387,50**, mayor atribuible **C$350,00**, diferencia **C$37,50**, consultados únicamente en la instancia del laboratorio.
- Grants/roles originales y ninguna transacción abierta.

| Ejecución | Aprobadas | Fallidas | Alcance |
| --- | ---: | ---: | --- |
| Selftest offline | **249** | 0 | Treinta SQL reconocidos; sin PDO/SQL |
| Preflight real | **123** | 0 | Identidad, estructura inicial y preservación |
| Instalación detenida | **310** | **1** | Tres SQL confirmados; error de parser posterior |
| Inspección final | **83** | 0 | Solo lectura del estado parcial y preservación |

Las comprobaciones se repiten por sentencia y no se suman para anunciar escenarios funcionales aprobados. Las verificaciones de sintaxis PHP del soporte/runner pasaron. No se ejecutaron suites generales, migraciones generales, restauraciones, seeders, Git, acceso a bases protegidas o cambios a Laragon.

Archivos nuevos: `tests/LabWindows/W14Contract.php`, `W14Support.php`, `w14-build.php`, `w14-ddl-manifest.json`, `w14.php`, `run-w14.ps1`, `w14-inspect.php`, `inspect-w14.ps1`, este informe y los tres JSON enlazados. Marcadores externos propios `E:\salon-lab-w01\evidence\w14-*.json`; los anteriores no se sobrescribieron.

Para continuar hará falta **recuperación explícita desde este estado parcial**, con un manifiesto nuevo que excluya las tres operaciones satisfechas y una prueba del normalizador sobre las representaciones reales de INFORMATION_SCHEMA y SHOW CREATE antes de cualquier otro DDL. No se debe ampliar el reconocimiento de sentencias para admitir SQL arbitrario ni eliminar marcadores para reintentar. El arnés actual rechaza replay cuando existe progreso.

Después deberán verificarse íntegramente los veintisiete objetos/operaciones pendientes y revocaciones. Solo entonces podrá evaluarse una capacidad por PDO/fondo que realmente descarte escritores no atribuidos. Resolver esa dependencia puede requerir contención o atribución operativa adicional bajo autorización separada; no se implementa aquí.

**La intervención termina con esquema parcial preservado y F1c cerrado.** No se anuncia aprobación funcional, habilitación empresarial ni inicio de F2/H03 o F3/H06.
