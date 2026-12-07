# LAB-W14-R2A-IV — Protocolo durable F1c implementado en aislamiento

Fecha: 05/12/2026. Autoridad: R2A-IV y diseño [R2A-III](LAB_W14_R2A_III_VIABILIDAD_PERIMETRO.md); DEC-12 y reglas económicas intactas.

**Protocolo, journal, scopes tipados y hook anterior al commit exterior implementados y probados en aislamiento. NO operativo.** No hay VM, instalación durable, autoridad real de perímetro ni autorización comercial. Perfil `PENDING_PROVISIONING`; contratos SQL pendientes denegados. No se accedió a ninguna base ni se ejecutaron SQL, migraciones, grants, seeders, Git o creación de infraestructura.

## 1. Arquitectura y alcance

Se revisaron AGENTS.md, R2A/R2A-I/R2A-II/R2A-III, R1B, F1c, F1b SQL R2, decisiones y matriz canónicas. Reconocimiento focalizado de Boundary/Authority/Context/Scope, RefundAuthorization/Funds/Service/Gate, Caja/Venta/LibroPagos y `Illuminate\Database\Concerns\ManagesTransactions`. No se repitió el inventario general de escritores.

Se conserva la frontera v1 cerrada y se añade un protocolo técnico **v2**, separado de las versiones económicas F1b/F1c=1. No se reescriben PIN, valoración, lotes, FIFO, promedio, CMV, mirror ni los controladores comerciales.

| Componente nuevo | Responsabilidad |
|---|---|
| `App\Services\CashDemoDurable\Protocol` | Estados/kinds finitos, intención canónica sin floats/secretos, generación entera sin desbordamiento |
| `TargetProfile` | Manifiesto inmutable leído bajo SHA-256 aprobado por el launcher; destino segregado y campos sellados |
| `Store`, `LaravelStore` | Persistencia y CAS afectados=1; backend Query Builder, UUID de servidor, sin commits propios |
| `Journal` | PREPARE, claim, bootstrap, finalización, drain, resolución y recuperación |
| `Claim`, `BootstrapOpen`, `ArmedFund`, `Context` | Identidad durable y contexto privado ligado al Connection/PDO/actor/dueño transaccional |
| `Environment` | Contrato obligatorio de identidad/exclusión/coordinador, propietario, postcondiciones y prueba de recuperación; **sin implementación operativa registrada** |
| `ClosedContract`, `Bridge` | SQL/modelos exactos y puente explícito hacia las guardas existentes |
| `tests/LabWindows/DurableDemoConnection.php` | Adaptador de conexión exclusivo de laboratorio con finalización anterior al commit físico |

Un `Store` de otra Connection es rechazado al construir el Journal. LaravelStore captura el PDO efectivo y rechaza sustituciones o DML sin esa misma transacción. El adaptador no se registra en la aplicación normal. La frontera durable no se arma mediante el `arm()` v1 ni mediante sessionId=0.

## 2. Archivos

**Único archivo existente modificado:** `app/Services/CashDemoBoundary.php`. Constructor con Bridge opcional y delegaciones focalizadas en estado/contexto, enlace de sesión y sumideros. Sin Bridge, conserva el comportamiento anterior, comprobado por regresiones. El Bridge inyectado mantiene la cerca PHP entre operaciones; eso no equivale a una capacidad armada y sin contexto rechaza.

Archivos nuevos:

- `app/Services/CashDemoDurable/`: Protocol, TargetProfile, Environment, Store, LaravelStore, Claim, BootstrapOpen, ArmedFund, Context, Journal, ClosedContract y Bridge.
- `app/Models/CashDemoRun.php`, `CashDemoOperation.php`, con asignación masiva cerrada y casts JSON.
- `database/migrations/lab/2026_12_05_000001_create_cash_demo_durable_control.php`.
- `tests/LabWindows/DurableDemoConnection.php`, `f1c-segregated-target.pending.json`, `w14-r2aiv-compile.php`, `w14-r2aiv-observe.php`.
- `tests/Support/CashDemoDurableMemory.php`, `tests/Isolated/H04CashDemoIV/DurableProtocolTest.php`, `ContractTest.php`.
- Este informe y evidencia nueva en `docs/lab-w14-r2a-iv/`.

No se modificaron migraciones anteriores, contratos v1, servicios financieros, configuración empresarial ni evidencias W01–R2A-III.

## 3. Migración aditiva propuesta

**Archivo sin ejecutar**, bajo `migrations/lab` para requerir selección de ruta explícita y no entrar al glob habitual de migraciones generales. Además rechaza motores distintos de MySQL, esquema distinto de `salon_demo_f1c`, transacción activa o instalación parcial existente. `down()` siempre rechaza eliminar evidencia; no contiene DROP/TRUNCATE, backfill ni cascadas destructivas.

- UNIQUE `(id,user_id)` nuevo en cash_sessions.
- `cash_demo_runs`: identidad UUID, instancia/target/contrato, owner, protocolo=2, estado, generación, sesión y pending nullable, cierre JSON, timestamps y active_slot generado.
- `cash_demo_operations`: UUID, run/owner/sesión, kind, generación de claim, intención, target/contrato, estado, sale_id/refund_id, resultado/postcondiciones JSON y active_claim_run generado.
- **2 PK, 11 UNIQUE incluyendo el índice padre, 7 FK restrictivas y 2 CHECK**, según la declaración; no son constraints comprobadas en MySQL. Los índices incluyen identidad run/owner, run/fondo, operación/run/owner y run/generación.
- active_slot impide dos corridas activas por destino; active_claim_run impide dos claims CLAIMED/UNCERTAIN. Las restricciones siguen siendo necesarias además de los locks.
- Las FK de sesión/owner y pending/operación/run/owner son compuestas. El edge circular pending se agrega al final; los INSERT iniciales usan NULL, sin IDs ficticios.
- CHECK limita estados, protocolo, generación al entero seguro, sesión requerida/ausente según estado, cierre/resultado y campos reales exigibles al confirmar OPEN/SALE/REFUND.

UUID se obtiene mediante `SELECT UUID()` dentro del backend técnico y luego se inserta; ninguna API PREPARE/CLAIM acepta un UUID de creación del cliente. La columna UNIQUE es durable; los UUID no son una autorización. No se depende de secuencias numéricas sin huecos.

La revisión offline tokenizó la migración, contrastó ocho propiedades y tipos `bigint unsigned` de los padres contra metadata **sellada anterior**. No invocó `up()`, Schema o migrador. Definiciones, índices, defaults, CHECK ENFORCED y FK deberán verificarse íntegramente en el destino nuevo antes de autorizarlo.

## 4. Perfil de destino

[f1c-segregated-target.pending.json](../tests/LabWindows/f1c-segregated-target.pending.json) fija protocolo 2, MySQL 8.4.3/InnoDB, loopback interno, puerto candidato 3317, esquema `salon_demo_f1c` y SQL mode previsto. UUID, datadir, ejecutable, cuentas y hashes reales permanecen NULL/pendientes.

TargetProfile requiere hash de archivo aprobado fuera del request. `assertOperational` deniega PENDING, UUID anterior, esquema/datadir históricos, cuenta runtime anterior, motor/endpoint incompatible, roles, grants vacíos o huellas incompletas. Exige identidad de principal/política/launcher y digest coherente de grants. Ese chequeo estructural **no certifica hechos del host**: Environment deberá contrastarlos con SQL, procesos y exclusión reales.

La VM tendrá UUID/rutas/cuentas obtenidos del aprovisionamiento y sellados mediante autorización posterior. No se reutilizan valores reales de salon_lab_core ni se falsifica su identidad. Las identidades imaginarias de fixtures existen solamente en pruebas `-n` sin drivers PDO, con transporte doble; no acreditan una VM.

No se cambian flags: `cash_refund.enabled=false`, fallback `demo_boundary_enabled=false` y puertas H03/H04-B/H06 permanecen en sus fuentes normales. No se registra CashDemoAuthority/CashRefundAuthorization operativo o un Environment que siempre autorice.

## 5. Bootstrap y contexto

1. PREPARE acredita perfil/Environment/owner antes de locks de negocio y confirma corrida PREPARED, generación 0 y evento PREPARE, sin sesión.
2. CLAIM OPEN bloquea corrida, compara estado/generación/pending/target/instancia/contrato/owner, inserta operación CLAIMED de servidor y hace CAS de generación/pending. Este claim se confirma antes de empezar la apertura.
3. `Journal::execute` relee el claim y crea BootstrapOpen con **sessionId=null**. No acepta SALE/REFUND antes de abrir. El driver abre la transacción exterior real y vuelve a validar bajo lock antes de negocio.
4. El registro existente de sesión delega al Bridge/Journal: exige modelo recién creado, ID positivo, misma Connection, owner, marcador F1c y evidencia versionada sintética confirmada. El ID procede del modelo insertado, nunca de un parámetro de asignación original.
5. El resultado/postcondiciones y CAS se escriben antes del commit exterior. Solo tras el commit y lectura del resultado COMMITTED se publica ArmedFund con la sesión real y generación actual.

Los campos mutables del contexto tienen clave privada del Journal; no pueden alterarse con otra clave para inventar sesión, resultado confirmado o estado válido. Los scopes/claims son valores y no permisos portables: toda utilización se relee y se liga al contexto privado, PDO y coordinador.

Si la apertura revierte, el claim previo persiste CLAIMED; sesión provisional y cambios del journal desaparecen conjuntamente. No se publica ArmedFund ni se recicla la identidad por inferencia. Recuperación decide FAILED/ROLLED_BACK o RECOVERY_REQUIRED bajo pruebas separadas.

## 6. Estados, CAS y journal

Estados: PREPARED→ARMED→DRAINING→CLOSED; FAILED para apertura revertida acreditada; RECOVERY_REQUIRED para operación no resuelta. Sin retorno automático a ARMED, TTL o toma de control por PID/ausencia de named lock.

Toda mutación de corrida verifica UUID de instancia, versión, target/contrato, owner, estado, generación, sesión y pending, y exige exactamente una fila afectada. Claim y operación se validan por UUID/run/owner/kind/generación/intención. La generación aumenta por transiciones confirmadas; los incrementos revertidos no son epochs publicados.

PREPARE, DRAIN y RECOVERY son eventos de control confirmados en transacciones técnicas propias **fuera del negocio**. CLAIM es la transición de control que crea la fila OPEN/SALE/REFUND/POSITION/CLOSE en estado CLAIMED; no se inventa una segunda fila CLAIM con la misma generación. El kind CLAIM no es una operación comercial invocable. Los resultados confirmados enlazan sesión, venta y comprobante mediante sus IDs reales y las FK propuestas.

`Protocol::hash` ordena claves de mapas, conserva el orden de listas y tipos escalares, rechaza floats/objetos y campos sensibles como PIN/password/token. Se guarda la huella, no secretos ni el request completo. Resultados y postcondiciones se generan desde el caso/lector confiable; una bandera del request no acredita fuentes.

Replay solo lee resultado COMMITTED con UUID, contrato, target, kind, owner, generación e intención coincidentes. Intención diferente, claim consumido, UNCERTAIN o resultado incompleto rechazan. No hay reejecución comercial automática.

## 7. Atomicidad anterior al commit exterior

Se comprobó en el código Laravel que `commit()` y `transaction(callback)` envían COMMIT por caminos distintos. El adaptador exclusivo de laboratorio cubre ambos:

- Begin exterior valida contexto/claim con la transacción activa, antes de locks comerciales.
- Commit anidado conserva el journal CLAIMED y no publica ArmedFund.
- Con nivel 1, llama `Journal::beforeCommit`: prueba de PDO/Environment/postcondiciones, CAS de corrida y operación COMMITTED en **el mismo Store/Connection/PDO**.
- Solo después ejecuta el commit físico padre. `afterCommit` contrasta filas/resultado antes de publicar el scope; no crea otro commit ni persiste el journal por fuera.
- Excepción anterior al commit: rollback del escritor capturado y de todos los cambios conjuntos. Rollback a savepoint invalida el contexto; no permite confirmar una operación parcialmente rehecha.
- Error durante/después del envío de COMMIT: transporte incierto, contexto invalidado y sin reconexión o repetición. Hace falta otra conexión acreditada para adjudicar el resultado. Los commits de control también quedan inciertos si se pierde su respuesta.
- El adaptador `transaction` admite **un intento** y conserva niveles anidados; no introduce retry comercial.
- Release fallido después del commit conserva el resultado durable, revoca el scope local y propaga error. No afirma rollback de un commit ya confirmado.

El caso de uso conserva su transacción exterior; no se añadió una transacción PHPUnit que esconda commits, ni se usa afterCommit para escribir el journal. Código normal sigue utilizando la conexión Laravel anterior, sin este adaptador.

**Límite explícito:** SQL directo/COMMIT por un PDO externo o código no acreditado no queda interceptado por PHP. El perímetro segregado y fuentes cerradas siguen siendo prerrequisitos. Environment real y la prueba MySQL de atomicidad aún no existen en este destino.

## 8. SQL/modelos y postcondiciones pendientes

[closed-contract.final.pending.json](lab-w14-r2a-iv/closed-contract.final.pending.json) conserva **12 formas** compiladas con gramática Laravel o literales de fuente: UUID, lecturas/locks/INSERT/CAS de control y lecturas de posición. Registra SQL exacto, normalización segura, tipos/bindings simbólicos, fuente/hash/método, contexto documental/transaccional y captura de dirty/original de modelo. No ejecuta esas sentencias.

Todos los entries están **PENDING_SQL_ACREDITATION**: **cero autorizados**. Los INSERT/CAS son formas parciales; faltan todos los campos/predicados, identidades dinámicas, fechas y el grafo comercial completo. `closed-contract.pending.json` conserva el primer borrador; el archivo final es la referencia vigente con hash del backend actual.

Adicionalmente, [control-observed.pending.json](lab-w14-r2a-iv/control-observed.pending.json) registra **12 emisiones del LaravelStore real**: UUID, read/lock/INSERT y CAS de PREPARE/CLAIM/OPEN/DRAIN/finalización/recuperación. Incluye predicados completos de esas muestras, columnas, fechas y bindings realmente generados por el backend, con IDs/valores sintéticos explícitos. Un callback `Connection::beforeExecuting` captura y lanza una excepción antes del transporte. El PDO doble y cero drivers impiden SQL real. Esto mejora la observación de control, pero no acredita otras combinaciones ni autoriza las muestras: todas siguen pendientes.

ClosedContract no permite SQL por tabla. Exige coincidencia exacta de operación, SQL/bindings con tipos, fuente/hash y método real en el stack. Solo recorta espacio exterior al normalizar; no cambia literales/precedencia. Rechaza DDL, múltiples sentencias, comentarios y entradas pendientes. Para modelos compara clase/evento/dirty/original exactos y el transporte transaccional. El driver instala la comprobación antes del transporte; sin contrato, deniega incluso si el perfil se declara sellado.

Control durable usa un authorizer obligatorio adicional en LaravelStore; su clasificación semántica no sustituye el contrato SQL exacto del driver. El Store no tiene un authorizer permisivo por defecto.

El Bridge reconoce el plano técnico solo cuando la misma conexión está dentro de su control transaction privado, el Journal acredita perfil/Environment y el contrato exacto admite SQL/bindings/fuente. Así PREPARE no exige un fondo inexistente ni evade el guard empresarial mediante una bandera aislada. Un test activa simultáneamente el hook del driver y el del Boundary; ambos deben pasar antes de una excepción capturadora que impide alcanzar el transporte.

**Dependencias no acreditadas, mantenidas cerradas:** apertura comercial completa, venta/validadores, cobro/vuelto, consumo F1b, ING/CMV, retorno, REV, recibo, disponibilidad y cierre. Environment deberá leer y comprobar postcondiciones reales de cada operación y obtener los resultados de fuentes de servidor antes del commit. El arnés aislado suministra resultados desde su store doble; todavía no hay colector operativo integrado con los controladores reales. No se presenta el Bridge como integración comercial terminada.

El mirror 250/50 no fue alterado; su método real y emisor con persistencia doble vuelven a pasar. F1a, F1b sin F1c y rutas V2 siguen sus contratos.

## 9. Matriz de permisos revisada

Se conserva como plan, **sin aplicar**, la [matriz de 20 tablas R2A-III](lab-w14-r2a-iii/permission-matrix.json): 18 del circuito y dos de control. Las nuevas tablas necesitan SELECT/INSERT/UPDATE; su Store usa SELECT corriente y FOR UPDATE/CAS. No requiere DELETE, DDL, REFERENCES, FILE, EXECUTE, PROCESS, GRANT OPTION o roles en el writer.

Se mantiene la distinción L: UPDATE técnico para FOR UPDATE sobre usuarios/pagos/fuentes/originales, sin autorización funcional para modificarlos. No se promueve un UPDATE de fuentes al contrato por existir ese grant. FOR SHARE/SELECT y compatibilidad de FK se contrastaron con el diseño anterior y metadata archivada; no con una instancia nueva inexistente. Un grant amplio o una cuenta dedicada solos no prueban exclusión ni append-only SQL.

El aprovisionamiento futuro deberá comparar grants/roles reales por conjuntos y comprobar cada consulta, tabla/columna, lock y constraint. Un permiso o consulta inesperado detiene el ensayo; no se amplía dinámicamente.

## 10. Recuperación

- Claim confirmado sin operación: conservarlo. Recovery exige coordinador, identidad íntegra y prueba de terminación del escritor, no tiempo transcurrido.
- Commit confirmado con respuesta perdida: consulta fresca del journal/fuentes y misma huella; devolver resultado, sin repetir negocio. No reconectar el escritor incierto.
- Rollback probado: operación ROLLED_BACK; sin sesión, corrida FAILED; con sesión, DRAINING para cierre controlado. Claims e IDs autorizados consumidos no se reutilizan automáticamente.
- Resultado no distinguible: UNCERTAIN/RECOVERY_REQUIRED y bloqueo; no fabricar compensación.
- Caída antes del enlace: no publicar sesión; después del commit del enlace: resolver OPEN confirmado.
- Pérdida del named lock, transporte, fuente o exclusión: invalida la prueba; nunca significa por sí sola que hubo rollback.
- Cierre requiere igualdad exacta de centavos y cero prepared. Un cierre fallido conserva el estado anterior y claim; no genera ARQ para salvar el resultado.

La implementación real de `Environment::rollbackProven/assertWriterTerminated` está pendiente de evidencia SQL/OS. Los booleanos de MemoryEnvironment son dobles de pruebas, no parámetros de una API de recuperación ni proveedor real.

## 11. Pruebas ejecutadas e incidencias

Pruebas explícitas con PHP `-n`, mbstring, bootstrap aislado F1a, cero drivers PDO, sin configuración PHPUnit general ni caché. No se cargaron `.env`, TestCase empresarial, launchers históricos o kernel HTTP.

| Ejecución final | Casos | Aserciones | Fallos |
|---|---:|---:|---:|
| DurableProtocolTest + ContractTest nuevos | 55 | 132 | 0 |
| Mirror/Boundary/RefundFlow/Traditional/F1b/F1a seleccionados | 131 | 641 | 0 |
| V2 routing, proceso separado | 4 | 30 | 0 |
| **Total final** | **190** | **803** | **0** |

Evidencia final: [durable-release.xml](lab-w14-r2a-iv/durable-release.xml), [regression.xml](lab-w14-r2a-iv/regression.xml), [v2.xml](lab-w14-r2a-iv/v2.xml). No se suman iteraciones anteriores como casos adicionales. `durable-sealed.xml` y `review-final.json` conservan el corte intermedio anterior al test de ambos hooks; la revisión de entrega es [review-release.json](lab-w14-r2a-iv/review-release.json).

Cobertura nueva: destinos pendientes/incompatibles, bootstrap/ArmedFund, scope privado, mismo Store/PDO, CAS=1, generación/claim, callback/nested commit, rollback antes de commit y savepoint, falta de postcondiciones/resultados, pérdida de ack del control/negocio, adjudicación fresca, replay/conflicto, cierre/diferencia/prepared, owner/operación, grants/roles estructurales, reconexión y release fallido. Se ejercitan Journal/driver/contrato/Bridge/Boundary **reales**, sobre Store/PDO/Environment explícitamente doblados. No se probaron locks, constraints, aislamiento externo o durabilidad MySQL.

Incidencia real del desarrollo: `durable-attempt-3.xml` contiene un fallo al sustituir PDO. Laravel `setPdo()` pone su nivel de transacción en cero; la limpieza dependía de ese contador y dejaba activo el PDO original. Se corrigió el adaptador nuevo para abortar el escritor capturado sin tocar el sustituto, aun si el contador se reinició. La regresión pasó. Se conserva esa evidencia; no hubo SQL ni cambios de servicios para ocultarla.

Las demás iteraciones aprobadas y el primer borrador de contrato se conservan. La revisión de migración es estática/compilación de formas Query Builder; no es ejecución de una migración ni confirmación de CHECK/FK efectivos.

## 12. Preservación y estado técnico

Se sellaron 964 archivos previos al inicio. La revisión final permite solo el cambio focalizado de CashDemoBoundary entre los archivos existentes; todas las demás fuentes, migraciones/evidencias/políticas previas se comparan por hash. Los archivos nuevos y este informe tienen hashes propios. No se operó Git ni se modificaron W01–R2A-III.

Sin conexiones a salon_erp, salon_erp_test, salon_erp_bootstrap_check o salon_lab_core. No se releyeron filas ni se infiere un preflight SQL nuevo: 742 filas/W11 C$37,50 siguen siendo hechos de evidencia anterior conservada, sin ningún canal de escritura utilizado en esta fase. No se leyó DPAPI/secretos ni se alteró Laragon.

**Estado:** implementación aislada del protocolo y orden transaccional demostrados con dobles; backend SQL y migración preparados, no instalados/validados. No constituye finalización comercial F1c, certificación durable MySQL o habilitación de negocio.

## 13. Entrada al aprovisionamiento futuro

Requiere una autorización independiente, concreta y revisable para:

1. Crear VM/instancia/cuentas con rutas/endpoint propios, custodia de secretos/principal/ACL/canales y código inmutable; excluir escritores no atribuidos y mantenimiento durante armado.
2. Obtener identidad/UUID/grants/roles/versiones reales y aprobar un manifiesto sellado nuevo; el archivo PENDING no puede editarse para fingir hechos. Implementar y probar Environment real y capacidades F1b/F1c específicas, sin registro empresarial.
3. Revisar e instalar solo el DDL autorizado de control y dependencias en el destino segregado; reconocer prefijos/constraints completos, sin reconstrucciones, backfill o migraciones generales. Verificar padres e índices compuestos y conservar toda instalación parcial.
4. Completar colector de resultados/postcondiciones y contratos de SQL/modelos de los casos reales. Una plantilla parcial no pasa a SQL_ACCREDITED por tener nombre/hash.
5. Ensayar PREPARE/CLAIM/OPEN, commit/rollback/ack incierto y recuperación con dos PDO reales; luego, solo con permiso comercial explícito, el circuito F1c, espejo, fondos, cierres y concurrencia. Rechazar toda rama no acreditada antes del transporte.

Se detiene R2A-IV con capacidades cerradas. No se crea la VM, inicia integración SQL F1c, H03 ni H06.
