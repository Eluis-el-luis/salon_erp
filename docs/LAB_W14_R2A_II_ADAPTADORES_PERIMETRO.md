# LAB-W14-R2A-II — Adaptadores y perímetro F1c

Fecha: 04/12/2026. Resultado: **identidad SQL y coordinador acreditados en el ensayo; capacidad operativa F1c denegada**. No se realizaron operaciones comerciales, DML, DDL, cambios de grants ni creación de cuentas. No se inicia R2B.

## 1. Identidad y preservación

Se ejecutaron `Assert-LabServer` y `LabIdentity`, sin arrancar ni detener MySQL. Evidencias nuevas: [preflight](lab-w14-r2a-ii/preflight.json), [coordinador](lab-w14-r2a-ii/coordinator.json) y [verificación final](lab-w14-r2a-ii/final.json).

| Dato | Valor efectivo |
|---|---|
| Instancia | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:/salon-lab-w01/data/` |
| Proceso / lanzador | 10156 / 7548; parentesco y listener loopback comprobados nuevamente |
| Ejecutable | `E:/laragon/bin/mysql/mysql-8.4.3-winx64/bin/mysqld.exe` |
| SHA-256 binario | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:/salon-lab-w01/my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PHP CLI | 8.3.30; binario efectivo contrastado con el hash capturado por PowerShell |
| Transporte | Sin PDO persistente, local infile, named pipe, shared memory o reconexión autorizada |
| Motor / roles | InnoDB / `CURRENT_ROLE()=NONE` |

SQL mode exacto: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`.

Los grants de cada cuenta `@127.0.0.1` coinciden con R1B: runtime `SELECT/INSERT/UPDATE/DELETE` del esquema; observador solo `SELECT`; provisionador `SELECT/INSERT/CREATE/REFERENCES` del esquema y los tres `ALTER` previamente existentes en `periodos_contables`, `providers` y `purchase_invoices`. Solo `USAGE` global; no roles ni grants adicionales. No se leyó el secreto administrativo ni se abrió una conexión root. Los secretos de las otras tres cuentas viajaron por stdin anónimo desde DPAPI, nunca por argv, variables de entorno o evidencia.

Se contrastaron INFORMATION_SCHEMA y SHOW CREATE con R1B y el contrato completo de 30 operaciones: **44 tablas InnoDB**, F1b intacto y F1c con **9 FK / 15 columnas referenciantes, 9 UNIQUE, 4 CHECK exigibles y 2 PK nuevas**. Las dos tablas F1c siguen vacías; no hay backfill ni nuevas atribuciones en ventas/pagos/sesiones. Las **742 filas de 42 tablas** conservan PK y proyección del baseline anterior. La proyección segura de usuarios no incluye contraseñas; no se afirma una comparación de secretos. W11 mantiene kárdex 38750 centavos, mayor 35000 y diferencia **3750 centavos**.

La evidencia final sella 1037 archivos de fuentes, pruebas, documentos, migraciones y evidencia anterior. También verifica las 32 huellas de artefactos de R2A-I. Solo se revisaron dos archivos propios del arnés tras el preflight; sus hashes anteriores/nuevos constan en `harness_revisions`. No se modificaron archivos funcionales, migraciones, políticas ni evidencias anteriores.

## 2. Adaptadores implementados

Todos residen en [LabCashDemoAdapters.php](../tests/LabWindows/LabCashDemoAdapters.php), sin registro en proveedores de la aplicación:

- `LabCashDemoIdentity`: fija el objeto Laravel Connection, PDO de escritura, PDO de lectura nulo o idéntico y CONNECTION_ID. Revalida identidad/grants, huellas de fuentes y metadata completa mediante el verificador del arnés. Instala un reconector que rechaza sustituciones.
- `LabCashDemoCoordinator`: GET_LOCK/IS_USED_LOCK/RELEASE_LOCK con nombre fijo derivado del UUID; timeout 0–5 segundos, adquisición antes de transacciones, sin adquisición recursiva ni liberación anterior al cierre transaccional exterior.
- `LabCashDemoAuthority`: implementación **parcial y cerrada** de la interfaz existente. Consulta evidencia real de sesiones: cero candidatos atribuidos. `scope`, transiciones, consultas y modelos rechazan. No fabrica sesión cero, propietario, estado armado o exclusión de escritores a partir de parámetros.
- `LabCashRefundAuthorization`: adaptador no operativo que delega en esa acreditación cerrada. Tanto `assertFor` como `assertFund` rechazan; no se usa como capacidad comercial.
- `LabCashDemoQueryContract`: evaluador aislado de igualdad exacta de SQL, bindings con tipos y fuente fijada por hash. Es una herramienta de evaluación; **no está conectado a una autorización operativa** y un hash de archivo no acredita por sí mismo el callsite real.

El arnés valida además el sobre OS obtenido por `Assert-LabServer` y el ejecutable PHP. Los nombres exclusivos de archivos identifican el ensayo; no constituyen una identidad durable de negocio o permiso para armar. Esto prueba hechos técnicos, no un propietario de fondo ni un perímetro empresarial. No se creó una aplicación empresarial ni se cargaron dotenv, TestCase o bootstraps históricos.

## 3. Contrato de consultas y modelos

[query-contract.json](lab-w14-r2a-ii/query-contract.json) compila, sin PDO ni ejecución, cinco formas Laravel derivadas de `CashRefundFunds`: selección de sesión, turnos abiertos del actor, pagos y reembolsos de la sesión y venta fuente. Incluye SQL, bindings simbólicos, tabla, columnas, método PHP, hash y requisitos de actor/documento/contexto/transacción/conexión.

**Todas están `execute=false`, PENDING_ACREDITATION; no constituyen permiso comercial.** Son formas de builder: debe completarse también el efecto de terminales como `firstOrFail`/LIMIT antes de autorizar consultas reales. Los IDs 901/701/801 son símbolos de compilación; no identifican ni autorizan documentos existentes.

El grafo de escrituras de apertura, venta, pagos/vuelto, restitución, contabilidad, comprobante y cierre no está acreditado. `assertQuery` y `assertModel` deniegan todo desde la autoridad parcial, incluso si una tabla pertenece a F1c. No hay allowlist general por tabla. El evaluador aislado rechaza cambios de SQL, fuentes y bindings; su registro de plantillas no sustituye una prueba de procedencia de llamada. Ningún cliente puede convertirlo en un permiso de la autoridad.

Para una implementación posterior se deberán fijar operación, evento de modelo y delta de atributos, fuente/callsite, actor autorizado, IDs obtenidos del servidor, sesión/venta/comprobante, dueño privado de transacción, Connection/PDO y versión/hash. Deben rechazarse múltiples sentencias, SQL ajeno, lotes/importes elegidos por cliente y cualquier escritura no representada, sin ampliar permisos durante el ensayo.

## 4. Coordinador real entre procesos

Nombre: `f1c-demo:9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b:core:v1`.

| Participante | PID PHP | CONNECTION_ID | Función |
|---|---:|---:|---|
| A | 13804 | 33 | Adquiere y conserva el named lock |
| B | 13876 | 36 | Intenta adquirirlo desde otro proceso/PDO |
| Observador | mismo arnés A | 34 | Comprueba IS_USED_LOCK y preservación |
| Provisionador | mismo arnés A | 35 | Solo identidad/grants; no aprovisiona |

Las conexiones independientes verifican UUID, versión, schema, cuenta y grants. Dos capturas reales de PROCESSLIST muestran B en **`User lock`**, con IS_USED_LOCK señalando a A/33. No se usaron pausas como prueba: el sondeo de IPC solo coordina eventos; la evidencia decisiva es el estado MySQL y su propietario.

1. A adquiere antes de BEGIN. Commit y rollback de transacciones **vacías** no liberan el named lock; se verificó su posesión después de ambos.
2. B intenta timeout de 2 segundos: no adquiere; duración del adaptador **2207,6447 ms**, incluida verificación de identidad.
3. B inicia un segundo intento acotado de 5 segundos. Se observa otra espera `User lock` antes de liberar A.
4. A ejecuta RELEASE_LOCK; B adquiere, verifica posesión y libera explícitamente. Su duración de adaptador fue **659,4139 ms**.
5. B termina con código 0 y stderr vacío. Los PDO y Laravel quedan sin transacciones; IS_USED_LOCK del nombre propio devuelve NULL.

Son **esperas de named lock**, no esperas de fila InnoDB. No demuestran serialización de ventas/reembolsos, protección de escritores no cooperantes ni ausencia universal de deadlocks. No se usó KILL SQL o RELEASE_ALL_LOCKS.

## 5. Estado durable: ausente

`cash_sessions.estado` representa abierta/cerrada; no equivale a armed/draining/closed del coordinador. `fund_evidence` contiene evidencia de apertura, pero no hay una sesión F1c ni un protocolo durable aplicado. El estado privado de `CashDemoBoundary`, los archivos de resultados y la posesión de GET_LOCK **no sustituyen ese estado**.

Propuesta para autorización separada: persistir una versión de control con sesión, propietario, corrida, huella del contrato, estado, generación, fecha y resultado de cierre; transiciones con mutex previo, lock de fila y comparación de generación. Tras interrupción, fallar cerrado y reconciliar fuentes/estado antes de admitir otra operación. No inferir CLOSED porque desaparezca un named lock.

Las columnas JSON existentes permiten estudiar una evidencia ampliada, pero no definen validaciones, CAS ni atomicidad de las transiciones. Existe además una dependencia de bootstrap: la apertura necesita contexto armado y el armado necesita un ancla durable anterior a crear la sesión. Se debe autorizar y diseñar explícitamente ese bootstrap/ancla, o un almacén de control independiente; no inventar una sesión ni escribir el estado como parte de esta fase de lectura. No se propone ejecutar DML o DDL con esta autorización.

## 6. Perímetro observado y escritores residuales

| Categoría | Canal | Evidencia / límite |
|---|---|---|
| A | Procesos propios A/B y conexiones técnicas enumeradas | Scripts y ejecutables fijados; B ejecutó solo identidad, metadata y funciones de coordinación. El provisionador de A fue lector. Esto acredita la ejecución observada, no todas las futuras utilizaciones de esas credenciales. |
| B | Cuenta observadora | Grants exactos solo SELECT: excluida de DML por permisos efectivos. |
| B | Worker propio finalizado | Salida 0, conexión liberada; no sigue siendo escritor del ensayo. |
| C | Runtime desde otro proceso o PDO directo | DML de esquema sigue concedido. Los hooks PHP no interceptan `$pdo->exec`, conexiones no adjuntas o procesos externos. No se intentó escribir para demostrarlo. |
| C | Credenciales provisionador/admin | Existen contenedores DPAPI. No se demuestra exclusión de usos externos; no se inspeccionó ni usó el secreto admin. No se asumen grants administrativos concretos no consultados. |
| C | HTTP, workers, tareas, integraciones y otros usuarios del host | No existe un mecanismo de denegación/drenaje continuo acreditado. Una fotografía vacía no es exclusión. |

PowerShell inspeccionó PID, ejecutable, parentesco, creación y, cuando hay procesos observables, GetOwner, sin capturar argumentos. La fotografía anterior a la corrida final del coordinador no tenía PHP visible; no prueba que ningún proceso pueda iniciarse después. Los PID A/B y sus conexiones se registraron en el protocolo propio. El usuario Windows efectivo de esos dos procesos no quedó observado mediante GetOwner durante esa corrida: no se presenta como acreditado.

PROCESSLIST se consultó con permisos existentes, sin PROCESS global y sin publicar INFO. Su visibilidad es limitada; la captura final del arnés filtra DB=salon_lab_core. No excluye conexiones de otros usuarios o con DB NULL capaces de escribir con nombres calificados. No se inventa un censo absoluto ni se infiere vínculo proceso/socket solo por una hora coincidente.

El inventario R2A de 28 grupos y las guardas de 19 C de R2A-I permanecen sellados y con regresión aislada. Sus límites de PDO externo/no adjunto siguen vigentes. **Ningún control efectivo demostrado excluye todos los C: la capacidad queda invalidada.**

## 7. Rechazos y pruebas

Rechazos reales del adaptador sobre conexiones del laboratorio, antes de escrituras:

- Scope/fondo no acreditado y autorización de reembolso cerrada.
- Otra Connection que comparte PDO; PDO alternativo de lectura; sustitución del PDO de escritura.
- Reconexión, adquisición recursiva, coordinador liberado y adquisición tardía dentro de una transacción vacía.
- Timeout real entre procesos; sin reintentos comerciales.

Pruebas aisladas nuevas: **42 casos / 57 aserciones**. Ejercitan gramática Laravel real sin transporte, contrato exacto SQL/bindings/fuente, contexto sin dueño/transacción/fondo y otros PDO/conexiones; el validador real `LabIdentity::grants` con transporte doble; y el guard de identidad real de `CashDemoBoundary` con UUID/host/puerto/schema/datadir/hash incompatibles. Los grants negativos incluyen faltantes, excedentes, otro usuario/host/schema, roles, privilegio global y GRANT OPTION. No se alteraron grants reales ni se conectó a destinos incompatibles.

| Archivo o grupo | Casos | Aserciones | Evidencia |
|---|---:|---:|---|
| MirrorTest | 18 | 56 | isolated-final.xml |
| BoundaryTest | 36 | 177 | isolated-final.xml |
| CashRefundBoundaryFlowTest | 22 | 93 | isolated-final.xml |
| TraditionalSessionTest | 1 | 3 | isolated-final.xml |
| F1b UnitInventoryTest | 32 | 154 | isolated-final.xml |
| F1a H04LegacyContainmentTest | 22 | 158 | isolated-final.xml |
| AdapterContractTest nuevo | 26 | 28 | isolated-final.xml |
| V2 routing, proceso separado | 4 | 30 | v2.xml |
| IdentityGuardTest nuevo | 16 | 29 | identity-guards.xml |
| **Total final** | **177** | **728** | **0 fallos finales** |

Se ejecutaron explícitamente esos archivos con PHP `-n`, solo extensión mbstring, `--no-configuration`, bootstrap aislado F1a, sin drivers PDO y sin caché PHPUnit. No se ejecutó suite general. Dobles de persistencia, grant transport y routing V2 están identificados como tales: no prueban negocio SQL, exclusividad física o persistencia F1c.

Las verificaciones SQL técnicas registraron 391 comprobaciones en preflight, 1446 en coordinador y 1429 en final, todas satisfactorias. Incluyen comprobaciones repetidas de metadata y hashes; **no son casos comerciales adicionales**.

## 8. Incidencias conservadas

[incidents.json](lab-w14-r2a-ii/incidents.json) separa observaciones y diagnóstico:

- Primer intento de coordinador: dependencia incorrecta de stdout pipe no bloqueante en Windows. Se verificó y terminó solo el worker propio 8984, hijo de 1644; el lanzador ocultó stderr como exige el contrato existente. No hubo resultado final válido de esa tentativa. La recuperación usa archivos nuevos de eventos/comandos sin secretos y tiempos acotados; no se sobrescribió evidencia previa. El ensayo posterior comprobó el lock inicialmente libre y la preservación.
- Primera invocación PHPUnit conjunta: error de preparación V2, cuyo archivo exige proceso separado por alias de clases. Se conservó `isolated.xml`; no se contaron esos cuatro casos como aprobados allí. Las ejecuciones finales `isolated-final.xml`, `v2.xml` e `identity-guards.xml` pasan sin errores.
- La política de ejecución de Windows rechazó la invocación inicial. Bypass se aplicó solo a procesos PowerShell aprobados; no se cambió política permanente.

No hubo SQLSTATE inesperado registrado en la ejecución técnica satisfactoria. No se cambió lógica empresarial para obtener resultados positivos.

## 9. Archivos propios y reproducción

Nuevos archivos de implementación: `tests/LabWindows/LabCashDemoAdapters.php`, `W14R2AIISupport.php`, `w14-r2aii.php`, `w14-r2aii-worker.php`, `run-w14-r2aii.ps1`, `w14-r2aii-contract.php`; pruebas nuevas bajo `tests/Isolated/H04CashDemoII/`; este informe y `docs/lab-w14-r2a-ii/`.

El lanzador acepta preflight/coordinator/final y rechaza sobrescribir resultados. Las evidencias externas nuevas usan `E:/salon-lab-w01/evidence/w14-r2aii-*`. No debe borrarse evidencia para repetirlo: otra intervención deberá autorizar un identificador/archivos nuevos y volver a revisar fuentes y estado. Los hashes y revisiones de esta corrida quedan fijados; no se presenta como un launcher comercial reutilizable.

Las únicas consultas SQL de control fueron las de `LabIdentity`, INFORMATION_SCHEMA/SHOW CREATE, grants y conservación de fixtures, CONNECTION_ID/PROCESSLIST y las funciones de named lock. Las transacciones abiertas para probar orden/commit/rollback no contenían DML. No se accedió a bases protegidas, cargaron configuraciones empresariales, modificaron permisos ni operó Git.

## 10. Estado final y entrada para una intervención posterior

Los PDO finales nuevos 37/38/39 verificaron identidad, grants originales y preservación. Laravel terminó en nivel cero; todos los PDO propios fuera de transacción; named lock propio libre. Tablas de comprobantes vacías, W11 intacto y cero movimientos comerciales nuevos.

`config/salon.php` conserva `cash_refund.enabled=false`; `demo_boundary_enabled` continúa ausente con fallback false. No se registró proveedor empresarial ni se habilitaron F1b, F1c, H03/H04-B/H06. La configuración efectiva de una aplicación empresarial no fue arrancada ni inferida de sus credenciales/cachés.

Antes de autorizar integración comercial se requiere, mediante intervenciones separadas:

1. Resolver y autorizar el bootstrap/ancla durable, propietario y fondo nuevo; transiciones atómicas, generación y recuperación tras interrupción.
2. Acreditar exclusión continua de procesos/credenciales no cooperantes. Los grants actuales y el censo limitado no bastan; cualquier aislamiento OS, credenciales dedicadas o restricciones SQL necesita alcance propio.
3. Completar el grafo cerrado de consultas y eventos reales por operación, fuente, atributos/bindings e identidad documental; probar bypasses y revocación del contexto. Nada de permitir tablas completas ante una consulta desconocida.
4. Solo entonces convertir las implementaciones parciales en autoridades verificables y probar apertura, cobro/vuelto, restitución, espejo, comprobante, fondos y cierre con fixtures nuevos.
5. Ejecutar después rollbacks comerciales, replay/commit incierto, muerte de proceso y carreras contra cierre/reembolso, distinguiendo named locks de locks InnoDB.

R2A-II concluye con evidencia de identidad/coordinación y bloqueos concretos de acreditación. **No acredita exclusividad física, integración comercial F1c ni habilitación productiva.**
