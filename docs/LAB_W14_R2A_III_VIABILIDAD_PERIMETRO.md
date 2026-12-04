# LAB-W14-R2A-III — Viabilidad de perímetro cerrado y estado durable F1c

Fecha: 04/12/2026. Autoridad: diseño y pruebas no destructivas R2A-III; DEC-12 permanece sin cambios ni aprobación externa atribuida.

**Dictamen: GO condicionado para implementar una demostración en un entorno descartable segregado; NO-GO para armar F1c con el perímetro actual.** Es viable evitar la reestructuración de todos los módulos financieros si se excluyen sus ejecutores mediante aislamiento externo y se conserva la contención cooperativa. Una cuenta nueva en el mismo esquema no excluye al runtime anterior.

Esta fase no conectó a MySQL, leyó secretos, ejecutó DML/DDL, cambió grants, terminó procesos o repitió GET_LOCK. Los datos SQL citados son la evidencia sellada R2A-II, **no un preflight nuevo**. No se habilita ninguna autoridad ni se inicia R2B.

## 1. Fuentes y modelo de amenaza

Se revisaron AGENTS.md, [R2A-II](LAB_W14_R2A_II_ADAPTADORES_PERIMETRO.md), [R2A-I](LAB_W14_R2A_I_CONTENCION_IMPLEMENTADA.md), [R2A](LAB_W14_R2A_FRONTERA_FONDOS.md), [R1B](LAB_W14_R1B_FINALIZACION_ESQUEMA.md), [F1c](H04_F1C_REEMBOLSO_DOCUMENTADO_IMPLEMENTADO.md), [F1b SQL](LAB_W13_R2_INTEGRACION_FUNCIONAL_F1B.md), [decisiones](DECISIONES_PROVISIONALES_PROTOTIPO.md), [matriz](MATRIZ_DECISIONES_IMPLEMENTACION.md), catálogo de 28 escritores y fuentes de apertura/cierre, venta, PIN, libro de pagos, F1b, fondos y contabilidad. Se incluyeron dependencias de `AccountIntegrityService`, `ComisionService`, `CarritoVentaService` y agenda con lista de citas vacía.

Activos: identidad de instancia/esquema, credenciales, control durable, pagos, comprobantes, inventario y originales contables. Garantía buscada: los únicos ejecutores que pueden escribir en el destino del ensayo son procesos acreditados que aceptan un contrato cerrado; todo efecto comercial tiene un propietario transaccional y resultado durable.

| Actor/canal | Tratamiento de amenaza |
|---|---|
| Launcher y CLI acreditados | Ejecutables, scripts, vendor, extensiones, configuración y contratos inmutables durante el ensayo; operaciones finitas, PDO ligado y sin reconexión. Deben fallar cerrado ante deriva. |
| Componente accidental/no cooperante | Puede ignorar flags o GET_LOCK. Debe carecer de credencial/acceso al destino o ser rechazado por entradas y sumideros reales. No basta pedirle que coopere. |
| PDO directo, Connection no adjunta | Los hooks Laravel no los interceptan. Una credencial DML permite SQL dentro de sus grants; el secreto y la ejecución del proceso pasan a ser parte de la frontera de confianza. |
| HTTP, workers, CLI ajenos, tareas | No se consideran excluidos por una fotografía. En el destino seleccionado no deben existir endpoints ni canales de lanzamiento utilizables por ellos. |
| Observador | Solo lectura, sin DML ni autoridad para cambiar estados. Puede detectar discrepancias; no autoriza al escritor. |
| Mantenimiento/administrador legítimo | Fuera del intervalo armado. Entrar en mantenimiento invalida el ensayo; se drena antes. No necesita compartir sus credenciales con el runner. |
| Administrador hostil, hipervisor/host comprometido, código acreditado deliberadamente malicioso | Fuera de la garantía. No se promete resistencia a quien puede sustituir código, extraer secretos, alterar memoria o reconfigurar el servidor. Tampoco seguridad absoluta del OS. |
| Caída, timeout, resultado de commit incierto | Amenazas incluidas: revocación del contexto, estado durable, generación, journal de operación y resolución sin repetir el negocio. |

No se afirma separación física del efectivo empresarial. La entrega seguirá siendo sintética y `business_verified=false`.

## 2. Credenciales y procesos acreditados hasta R2A-II

Última identidad SQL acreditada: MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core`, `E:/salon-lab-w01/data/`, UUID `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b`. R2A-II verificó 44 tablas, F1b/F1c, 742 filas previas y W11 con diferencia 3750 centavos. No se extrapola que esa fotografía siga vigente al ejecutar otra intervención.

| Cuenta/canal actual | Grants/hechos registrados | Consecuencia |
|---|---|---|
| runtime `@127.0.0.1` | SELECT/INSERT/UPDATE/DELETE sobre `salon_lab_core.*`, USAGE global, rol NONE | Otro proceso con la misma credencial puede escribir sin coordinador. Crear otro usuario no elimina este acceso. |
| observador `@127.0.0.1` | SELECT del esquema, USAGE, sin roles | Excluido de DML por permisos efectivos; no excluido de lecturas/posibles esperas compartidas. |
| provisionador `@127.0.0.1` | SELECT/INSERT/CREATE/REFERENCES del esquema y ALTER en tres tablas documentadas | No debe ser runner comercial ni permanecer como escritor utilizable durante el armado. |
| canal administrativo | Existencia del contenedor DPAPI; no se leyó su secreto ni se consultaron grants root en R2A-II | Capacidad residual no excluida. No se inventa una lista de privilegios no observados. |
| CLI propios anteriores | PID A/B 13804/13876, conexiones 33/36, timeout y liberación probados; ya finalizaron | Acredita esa ejecución, no una autorización continua o PID actual. Los PID pueden reutilizarse. |
| otros ejecutores | Censo PHP previo vacío y PROCESSLIST de visibilidad limitada | No excluye procesos nuevos, otros usuarios, DB NULL, HTTP/tareas o credenciales reutilizadas. |

DPAPI por usuario protege normalmente mediante la identidad de inicio de sesión; no separa automáticamente dos PHP del mismo usuario que puedan leer el contenedor. Hace falta aislamiento de principal/ACL y custodia, además de cifrado. [Contrato de CryptProtectData](https://learn.microsoft.com/en-us/windows/win32/api/dpapi/nf-dpapi-cryptprotectdata).

## 3. Alternativas y selección

| Alternativa | Prevención efectiva | Límites, costo y decisión |
|---|---|---|
| A. Instancia actual, credenciales existentes y procesos controlados | Solo lo demostrado por los ejecutores conocidos | Runtime/provisionador compartidos siguen accediendo a las mismas filas. PROCESSLIST no es barrera. **NO-GO** con los hechos actuales. |
| B. Cuenta dedicada en `salon_lab_core` | Reduce acciones de esa cuenta | No revoca ni filtra a runtime anterior; MySQL no añade aislamiento por fila/fondo al cambiar usuario. La credencial nueva también sirve para PDO directo. **Insuficiente por sí sola**. |
| C1. Otro esquema en la misma instancia, nuevas cuentas y principal OS separado | Los grants antiguos acotados al esquema no darían acceso al nuevo, si se verifica ausencia de roles/grants adicionales | Sigue compartiendo servidor, mantenimiento y canales administrativos; necesita probar custodia de secretos y ausencia de accesos globales. Viable condicional, no seleccionado como garantía principal. Sin copiar datos ni cambiar los grants actuales. |
| C2. Instancia nueva dentro de VM descartable, sin red publicada ni secretos compartidos | Separa credenciales, conectividad, procesos, esquema y mantenimiento de Laragon y del laboratorio conservado | Requiere autorización explícita de creación/recursos/cuentas y preparación de datos sintéticos. Mayor costo de infraestructura, menor superficie compartida. **Alternativa principal**. |
| D. Hooks Laravel y GET_LOCK + aislamiento externo | El aislamiento impide ejecutores externos; las guardas restringen los componentes internos y coordinan los admitidos | GET_LOCK es cooperativo, no un filtro DML. Complemento necesario de C2, nunca sustituto de C2. |

**Selección: C2 + cuenta dedicada de B + controles cooperativos de D.** No se necesita incorporar proveedores, retiros, nómina, gastos, divisas y bancos al libro F1c. Se mantienen sus guardas y se evita que sus ejecutores/cuentas puedan entrar al destino de demostración. Si no se puede acreditar ese aislamiento, el resultado continúa siendo NO-GO, sin fallback a A.

No se crea la VM, otra instancia o esquema ahora. “Descartable” tampoco autoriza eliminarlos automáticamente. El laboratorio actual y su historia quedan conservados.

Los guards actuales fijan UUID, esquema, puerto y rutas del laboratorio Windows. **El destino nuevo será rechazado por ellos.** La intervención futura deberá extraer un manifiesto tipado de destino, aprobado por hash y contrastado contra identidad real, ejecutable, OS y grants. No copiar UUID, falsear nombres, aceptar valores del cliente ni permitir destinos arbitrarios. La aplicación normal seguirá sin proveedor/opt-in.

## 4. Exclusión externa y condiciones de parada

Perfil mínimo propuesto para C2:

1. Guest sin vNIC accesible/puertos publicados, carpetas compartidas, `.env` empresariales ni credenciales actuales. Fuente/vendor se entrega en medio de solo lectura o ACL no modificable por el principal runner. MySQL solo loopback interno y cuentas nuevas, sin reutilizar contraseñas.
2. Un launcher confiable inicia CLI de scripts fijados, sin servidor HTTP, colas, scheduler o consola interactiva del runner. Principal OS dedicado, sin derechos de inicio de sesión ajenos al launcher y sin acceso al secreto administrativo/provisionador. El control de procesos debe impedir lanzamientos no aprobados; un Job Object por sí solo solo agrupa/limita procesos, no acredita sus scripts.
3. Los actores concurrentes son iniciados por el launcher como procesos conocidos. Evitar creación libre de hijos desde el código de negocio mediante política de ejecución/procesos del entorno. Credenciales por stdin privado, nunca heredadas en argv/env, archivos compartidos o logs. Congelar fuentes/configuración mientras dure el ensayo.
4. Provisionar y preparar compras a crédito/actores/artículos **antes del armado**, con servicios reales y cuenta de preparación separada. Finalizar esos procesos y conexiones y bloquear/retirar sus accesos conforme a una autorización futura. No basta `unset` de un secreto en un proceso que sigue vivo.
5. Durante el armado solo writer dedicado y observadores acreditados. Verificar identidad en cada conexión y epoch antes de las escrituras. Datos de PID incluyen creación, padre, ejecutable/hash y principal; CONNECTION_ID se vincula por canal de creación confiable, no por coincidencia horaria.

| Control | Previene | Solo detecta / no garantiza |
|---|---|---|
| Grants acotados y observador SELECT | Escrituras fuera de objetos concedidos / DML del observador | No distingue una consulta legítima de PDO directo con la misma cuenta writer. |
| Principal, ACL, secretos y ausencia de canal de lanzamiento/red | Reutilización accidental externa bajo los supuestos verificados del perfil | No protege contra admin hostil o compromiso del launcher/runner. |
| Hooks + contrato exacto | Escrituras no reconocidas por conexiones/modelos interceptados | No intercepta PDO externo/no adjunto; el censo R2A no es exhaustivo frente a código desconocido. |
| Named lock anterior a locks de negocio | Solapamiento de participantes cooperantes | No revoca credenciales, no persiste estado y no bloquea SQL que lo ignore. |
| Lista/censo de conexiones, hashes y verificación continua | Permite rechazar antes de escribir si falla una prueba | Es detección, con ventana temporal; no reemplaza el aislamiento preventivo. Sin PROCESS, la visibilidad de hilos es limitada. [Privilegios MySQL](https://dev.mysql.com/doc/refman/8.4/en/privileges-provided.html). |

Escritor desconocido, acceso de mantenimiento, cambio de fuente/target/grants/roles, pérdida de conexión/coordinador o prueba de exclusión caducada invalidan el contexto. Antes de la siguiente escritura: rechazo y, si hay transacción propia, rollback. Registrar RECOVERY_REQUIRED bajo coordinación cuando sea seguro. **No se promete deshacer un commit anterior al descubrimiento**: preservar y clasificar sus efectos. No terminar conexiones o procesos ajenos para fabricar exclusión.

## 5. Matriz exacta propuesta de permisos

Perfil restringido: CLI de controladores/servicios reales; producto ordinario NIO, sin cliente/cita/estilista, sin comisiones nuevas, sin retención/aprobación diferida, sin USD y sin H03/H04-B/H06. Actor que el contrato vigente admita para apertura y venta inmediata; PIN/supervisor siguen reales. Periodos pueden autogenerarse como hoy. No se incluye UI, kernel HTTP, sesión web o tablas de cache: sus adaptadores de ensayo deberán fijarse sin conexiones SQL laterales, conservando el control PIN/rate limit en un almacén propio acreditado.

S=SELECT; I=INSERT; U=UPDATE. **L=UPDATE técnico de tabla para permitir FOR UPDATE, sin ninguna actualización de negocio autorizada en esas fuentes.** Es el mínimo propuesto por verbo a granularidad de tabla para el código inspeccionado intacto; no es una afirmación de mínimo absoluto por columna.

| Tabla del destino futuro | Grants writer | Uso / delta admisible por contrato |
|---|---|---|
| cash_demo_runs, cash_demo_operations (propuestas) | S,I,U | Preparación, claim/CAS, resultados y recuperación tipados |
| cash_sessions | S,I,U | Apertura nueva; cierre/evidencia solo de la sesión vinculada |
| sales | S,I,U | Creación/marcadores nuevos; estado/evidencia de esa venta |
| sale_details | S,I | Partidas nuevas; originales con lectura compartida, sin borrar/editar |
| pagos | S,I,L | Cobro/vuelto nuevos vinculados; originales nunca reescritos |
| items | S,U | existencia_actual, costo_promedio, updated_at |
| lotes | S,U | cantidad_disponible, updated_at; sin costo/adquisición modificados |
| stock_ledger_entries | S,I,L | Salida/retorno nuevos; ninguna actualización histórica autorizada |
| stock_unit_movements | S,I,L | Fuente/inversa nuevas; ninguna actualización histórica |
| stock_unit_lot_allocations | S,I,L | Asignaciones/inversas nuevas; ninguna actualización histórica |
| asientos_contables, detalle_asientos | S,I,L | ING/CMV/reversas nuevos y lectura bloqueante de originales |
| comisiones_generadas | S,U | Comprobación y update estado/updated_at de pendientes, incluso si no hay filas; sin INSERT |
| cash_refunds | S,I,U | prepared→recorded, delta/evidencia exactos del comprobante |
| cash_refund_payments | S,I | Vínculos nuevos a pagos originales |
| users | S,L | Identidad/roles/PIN y mutex de apertura; sin cambio de credenciales/rol |
| cuentas_contables, monedas | S | Resolución y lecturas compartidas; sin cambios de políticas |
| periodos_contables | S,I | Resolver/autogenerar periodo abierto; sin cerrar/alterar periodos |
| Cualquier otra tabla | NINGUNO | Rechazar/analizar cualquier dependencia adicional, no ampliar en ejecución |

Son **20 tablas**, 18 existentes en la metadata sellada y 2 propuestas. El [archivo verificable de matriz](lab-w14-r2a-iii/permission-matrix.json) enumera cada una, los deltas comprobados contra columnas y los permisos que solo sirven para locks. Observador futuro: S sobre esas mismas tablas; ninguna escritura. Cuenta técnica DDL de preparación: solo permisos sobre los objetos aprobados, fuera del intervalo armado; nunca en el runner. No se concede ningún permiso ahora.

**Hallazgo material de privilegios:** MySQL 8.4 exige SELECT más UPDATE, DELETE o LOCK TABLES para FOR UPDATE; FOR SHARE requiere SELECT. El código bloquea también usuarios, pagos, kárdex, trazas y originales contables. Una matriz “solo SELECT/INSERT en fuentes inmutables” no basta para ese código. [Locking Reads, MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html).

L concede capacidad SQL real de UPDATE: **la inmutabilidad no queda impuesta por los grants**. Se mantiene mediante fuente confiable, aislamiento y rechazo de UPDATE en el contrato, no mediante una etiqueta L. Optimizar por columnas o cambiar lecturas de fuentes a FOR SHARE requerirá comprobación adicional; no se supone que un grant de columna arbitrario satisfaga el locking read. LOCK TABLES o DELETE no son las alternativas seleccionadas.

Sin DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES, FILE, EXECUTE, PROCESS, GRANT OPTION ni roles para el writer. REFERENCES corresponde a crear FK, no a ejecutar el DML ordinario propuesto sobre constraints ya instalados. Las FK compuestas y transacciones no necesitan relajarse por esta matriz. **Compatibilidad estática favorable; ejecución con esos grants todavía no probada.** Una consulta legítima fuera del perfil, cache SQL, fallback sin ledger, relación dinámica o privilegio adicional descubierto detiene la habilitación. No se autoriza SQL por pertenencia a una tabla.

## 6. Bootstrap sin ID de sesión inventado

`fund_evidence` no resuelve el arranque: antes de abrir no existe su fila; `cash_sessions.estado` solo distingue abierta/cerrada. Tampoco conserva por sí solo generaciones, claims previos y operaciones revertidas sin sobrescribir una evidencia JSON creciente. Propuesta mínima: **dos tablas de control**, más el índice compuesto necesario para identidad de sesión/propietario. No son otro libro de dinero.

### Estructura propuesta, no instalada

- `cash_demo_runs`: PK BIGINT, run_uuid UNIQUE generado por MySQL al preparar; instancia/target_hash, owner_id FK users, version=1, contract_hash de 64 caracteres, state, generation BIGINT no negativa acotada al entero seguro de la implementación; cash_session_id nullable, pending_operation_id nullable, preparación/actualización/cierre y close_result JSON. Estado y coherencia de nulabilidad exigibles por CHECK. PREPARED/FAILED sin sesión; ARMED/DRAINING/CLOSED con sesión; RECOVERY_REQUIRED conserva el enlace conocido.
- Un `active_slot` generado UNIQUE para estados PREPARED/ARMED/DRAINING/RECOVERY_REQUIRED limita inicialmente a **una corrida activa por destino**, sin depender solo del named lock. CLOSED/FAILED liberan el slot; filas se conservan.
- Añadir UNIQUE `(id,user_id)` a cash_sessions para FK compuesta `(cash_session_id,owner_id)` de la corrida. Owner siempre FK y no cliente arbitrario. La FK nullable permite PREPARED sin sesión; no fabrica un ID 0.
- `cash_demo_operations`: PK y operation_uuid UNIQUE de servidor, run_id FK, claim_generation y UNIQUE `(run_id,claim_generation)`, kind finito, intent_hash canónico, contrato/target, state CLAIMED/COMMITTED/ROLLED_BACK/UNCERTAIN, IDs/resultados reales nullable y timestamps. Resultado JSON mínimo sin PIN/secretos. Conservar todas las identidades consumidas; no sobrescribir solo “última operación”. Los enlaces finales a venta/comprobante serán FK de los tipos reales.
- `pending_operation_id` se añade después de crear ambas tablas y debe referenciar una operación de esa misma corrida mediante clave compuesta. Evitar un ciclo obligatorio de INSERT usando nullable inicial. FK restrictivas, sin cascadas destructivas; tipos compatibles con metadata. Los CHECK no reemplazan validaciones entre filas o la transacción propietaria.

El UUID identifica, no autoriza ni tiene que ser un secreto. Se genera en sentencia de servidor, no desde parámetros HTTP. Preparación devuelve identidad solo después de confirmar. No se exige AUTO_INCREMENT sin huecos ni se depende de que un ID numérico revertido jamás reaparezca: UUID/claim durables y estados terminales impiden reutilizar la identidad autorizada.

### Protocolo de apertura

1. **PREPARE**: con destino/perímetro/fuentes acreditados y sin locks de negocio previos, adquirir coordinador; transacción propia crea corrida PREPARED, owner acreditado y generación 0; commit. Sin sesión ni dinero. Si se pierde la respuesta antes de conocer un UUID confirmado, inspeccionar antes de emitir otro; no asumir rollback.
2. **CLAIM OPEN**: misma disciplina de coordinación; transacción corta fija la corrida con FOR UPDATE y CAS de generación. Inserta operación OPEN con UUID del servidor, huella del intento y generación siguiente; la deja CLAIMED y vinculada a PREPARED; commit. Sigue sin sesión. Solo un claim pendiente por corrida.
3. Emitir un contexto tipado **BootstrapOpen** ligado a esa corrida/claim/PDO/coordinador. Solo permite la apertura del contrato cerrado; no ventas, pagos, reembolsos o posición de un fondo inexistente. Las interfaces actuales deberán distinguirlo del contexto ArmedFund: no fingir ARMED con sessionId=0.
4. `CajaController::open`/`CashRefundFunds::open` reales abren su transacción y crean la sesión. El hook de registro toma el **ID devuelto por persistencia**, verifica actor/owner/evidencia, enlaza corrida y sesión y cambia PREPARED→ARMED mediante CAS. Operación COMMITTED y resultado quedan en la **misma transacción exterior de apertura**.
5. Solo después de commit y contraste del resultado se publica un scope ArmedFund con sesión real/generación actual. Si hay rollback, no queda sesión acreditada y el contexto provisional se descarta. El claim durable anterior no desaparece: recuperación lo consume y marca FAILED/ROLLED_BACK cuando se prueba ausencia de efectos, o RECOVERY_REQUIRED si no se puede probar.

No se reutiliza el claim OPEN revertido, ni se reconstruye una sesión a partir de su ID intentado. Un nuevo intento autorizado tras fallo probado utiliza nueva corrida/UUID. Un OPEN confirmado con respuesta perdida se resuelve por su operación/resultados, no se vuelve a abrir.

## 7. Transiciones, locks y atomicidad

```mermaid
stateDiagram-v2
    [*] --> PREPARED: preparación confirmada
    PREPARED --> ARMED: apertura + enlace + resultado en un commit
    PREPARED --> FAILED: apertura revertida acreditada
    ARMED --> DRAINING: denegar nuevos claims de negocio
    DRAINING --> CLOSED: sesión cerrada exactamente + resultado en un commit
    PREPARED --> RECOVERY_REQUIRED: interrupción no resuelta
    ARMED --> RECOVERY_REQUIRED: interrupción o perímetro inválido
    DRAINING --> RECOVERY_REQUIRED: cierre incierto
    RECOVERY_REQUIRED --> DRAINING: recuperación explícita con sesión acreditada
    RECOVERY_REQUIRED --> FAILED: sin sesión ni efectos, probado
```

| Transición | Precondición/autoridad y locks | Persistencia y dueño | Caída, reintento y recuperación |
|---|---|---|---|
| inexistente→PREPARED | Control-plane acreditado; coordinador previo; owner y target válidos | Transacción técnica Tprepare, corrida única, g=0; sin sesión | Antes del commit no hay identidad publicada; después existe PREPARED. Inspeccionar resultado perdido antes de emitir otro. |
| claim | Estado permite kind, ningún pendiente, contrato/intención y g exactos | Tclaim corta; lock corrida, operación CLAIMED y pending; g→g+1 | Claim confirmado sin ejecución sobrevive a la caída; no habilita replay automático. CAS obsoleto falla sin escritura. |
| PREPARED→ARMED | Solo BootstrapOpen; mismos PDO/claim/coordinador; sesión nueva con owner correcto | Transacción exterior real Topen: sesión, enlace, evidencia, estado y resultado COMMITTED; g+1 | Rollback conserva PREPARED+claim anterior; sesión provisional no publicada. Commit incierto se resuelve con lectura fresca de corrida/operación/sesión. |
| ARMED→ARMED, operación | Kind finito, scope/actor/fuentes y generación vigentes | Tsale/Trefund propietaria: efectos del servicio y operación COMMITTED/resultados, pending=NULL, g+1 | Nunca marcar COMMITTED desde afterCommit o un JSON de archivo. Respuesta perdida retorna resultado confirmado solo con la misma huella; intención distinta rechazada. |
| ARMED→DRAINING | Sin claim pendiente; coordinador; prohibición de nuevas ventas/reembolsos | Tdrain corta con lock corrida/CAS; g+1 | Persiste aunque caiga el launcher. Solo Close/consulta de recuperación; no volver a ARMED por reinicio. |
| DRAINING→CLOSED | Claim CLOSE; sesión atribuida; ningún comprobante prepared; físico=proyección exacta | Tclose real: estado/montos de sesión y corrida CLOSED/resultados/operación juntos; g+1 | Si falla, sesión permanece abierta y corrida DRAINING+claim. Si confirmó, resolver resultado sin segundo cierre. Sin ARQ compensatorio. |
| activo→RECOVERY_REQUIRED | Pérdida de prueba, resultado no resuelto o pending abandonado | Trec solo tras adquirir coordinación y confirmar terminación/rollback del escritor propio; CAS/g+1 y diagnóstico | Si otro PDO aún puede confirmar, no declarar rollback ni tomar control por TTL. Revocar acceso local y detener el ensayo. Sin prueba segura, conservar bloqueo. |
| recuperación→FAILED/DRAINING | Autoridad de recuperación separada; evidencia fresca y explícita | Trec marca operación ROLLED_BACK/UNCERTAIN sin borrar; invalida epoch anterior | Sin sesión/efectos: FAILED. Con sesión íntegra: DRAINING para cierre controlado. Si COMMITTED coherente ya existe, devolver resultado y conservar su estado; no repetir. |

Cada transición compara estado, generación, pending, instancia, propietario y contrato; UPDATE/CAS debe afectar exactamente una fila. Generación solo crece en commits confirmados; los incrementos de una transacción revertida no son epochs publicados. No se usa PID, fecha de heartbeat, TTL o named lock como evidencia de commit ni para tomar el control de un escritor vivo.

Orden externo propuesto: **coordinador → fila corrida/control → locks reales del caso de uso**. El journal de operación se reclama antes de negocio. Apertura conserva usuario→sesión; venta F1c fija usuarios/sesión antes de artículos y documentos nuevos; devolución fija usuarios/sesión→venta/detalles/pagos→artículos/lotes/kárdex/trazas→originales/reversas, según métodos existentes. No se introduce un mutex tardío ni se afirma un orden interno uniforme que el código no tenga. Toda nueva operación de control debe adquirir el coordinador antes de tocar filas de negocio; las compras preparatorias terminan antes de PREPARE.

**Integración técnica futura mínima:** adaptador de conexión de laboratorio o hook explícito anterior al commit exterior, con fuente fijada, que finalice operación/resultados antes de `parent::commit()` cuando `transactionLevel()==1`. No añadir una transacción exterior que oculte los commits actuales ni actuar en un callback afterCommit. Nested commits contables siguen siendo niveles internos; no finalizan el journal. El hook debe fallar/rollback si faltan postcondiciones o no conoce el caso. El enlace inicial se valida dentro de `recordOpenedSession`; la finalización y CAS ocurren antes del mismo commit.

El control-plane tendrá contratos SQL privados finitos para prepare/claim/CAS/recovery, separados de SQL comercial, pero usará el mismo PDO cuando deba confirmar junto al negocio. Sus callbacks no se autorizan mediante un bypass genérico de PDO. Este adaptador/hook todavía **no existe ni se ha probado con Laravel/MySQL**; se especifica como cambio futuro imprescindible.

## 8. Grafo mínimo de consultas y modelos

Grafo derivado de fuentes reales, no permiso ejecutable. Todos los nodos necesitan source/hash, operación, actor, scope privado, versión/target, PDO/CID y dueño transaccional. R=lectura; LS/ LX=lectura compartida/exclusiva; I/U=escritura condicionada.

| Nodo / fuentes | Lecturas y efectos mínimos |
|---|---|
| Preparar/claim/control propuestos | Identidad SQL/target; owner R/LS; corrida/operación LX; I control y U/CAS exacto. Aún sin modelo empresarial nuevo. |
| Apertura — CajaController.open, CashRefundFunds.open, AutorizaPinSupervisor | Candidatos PIN/rol R, usuario LX, sesiones abiertas LX; I SesionCaja con evidencia; enlace/CAS dentro de Topen. PIN no se registra en traza. |
| Venta — VentaController.store, CarritoVentaService.preparar, AprobacionService | exists de sesión antes de BEGIN; validaciones de carrito/artículo R; sin citas/cliente/variantes. Al iniciar transacción: lock fondo/usuarios y artículos; I Venta/DetalleVenta; U marcadores prospectivos. La rama retenida debe rechazarse por contrato, no cambiar el umbral para hacerla pasar. |
| Consumo — InventarioService.descontarPorVenta, UnitInventoryService.consume | Venta LX, detalles LS, pagos LX, artículos/lotes/último ledger LX; ausencia de traza/ledger LX y cuenta S/LS. I StockLedger/UnitStockMovement/UnitStockAllocation; U artículo/lotes; suma exacta y fuentes completas. |
| Cobro/vuelto — LibroPagosService.registrar | Revalidar fondo y actor; I Pago original y vuelto; lectura de pagos LX; valor neto conforme a fuentes de servidor. Sin divisas ni saldo_moneda. |
| Emisión — ContabilidadService.contabilizarVenta/validarCuadre, AccountIntegrityService.posting | Periodo R/I si falta; moneda/cuentas R/LS; ledger R; I ING/CMV y detalles; lectura SUM, líneas/cuentas y periodo LS. Costo viene de ledger: fallback sin fuente no habilita ampliar el grafo. |
| Devolución — VentaController.anular, CashRefundService.annul | PIN R antes de BEGIN; hint venta R solo para descubrir sesión; usuarios/sesión LX según contrato, venta/pagos/recibos/op_UUID LX; fuentes compartidas de posición. Actor, fondo, estado y replay se releen bloqueados. |
| Restitución — UnitInventoryService.annul/originalJournals/verifyMirrors | Fuentes/asignaciones/inversas y originales contables LX; cobertura y CMV históricos. I ledger/movimientos/asignaciones inversas; U artículos/lotes/comisiones pendientes y estado/evidencia de Venta. Ninguna edición de fuentes. |
| Reversas — ContabilidadService.reversarVenta | Originales y sus líneas LX; periodo/moneda/cuentas; I REV-ING/REV-CMV y detalles espejo, validar cuadre/origen. Un solo efecto de Caja. |
| Comprobante — CashRefundService.mirror/annul | ING/REV, líneas y pagos LX; multiconjunto, moneda y netos exactos. I CashRefund prepared + CashRefundPayment; U receipt recorded/delta/evidencia y Venta. Journal de operación enlaza IDs reales antes del commit. |
| Disponibilidad — CashRefundFunds.lock/position | Sesión acreditada; pagos y recibos LS, ventas fuente LS. apertura + pagos − vuelto − refund_delta contado una vez, todo en centavos. Preparados/incompatibles rechazan. |
| Cierre — CajaController.close, CashRefundFunds, ContabilidadService.contabilizarArqueo | Usuario/sesión LX y posición actual; prepared ausente. U SesionCaja con diferencia cero, control/journal CLOSED. Arqueo retorna sin asiento si diferencia=0. |

No confundir I de pagos durante venta con un caso de uso independiente `/cobrar`: ese cobro heredado sigue excluido. Tampoco consultas auxiliares de Caja.index/UI son necesarias para la demostración CLI; ampliar UI requiere otro perfil.

**Contrato exacto pendiente:** los cinco builders R2A-II no capturan terminales LIMIT, validadores exists, eager loading, atributos/timestamps generados, cache del servicio o todas las ramas de emisión. No se pueden convertir en una whitelist operativa sin observación adicional.

Instrumentación no destructiva propuesta para la implementación: usar gramática/relaciones/modelos reales con transporte de persistencia doble; capturar `beforeExecuting` y eventos de modelo junto al callsite verificado, SQL y bindings tipados, dirty/original, operación/contexto y tx level. El doble debe devolver IDs/costos solo como fixtures explícitos, recorrer también negativos y prohibir transportes PDO/HTTP/archivos no acreditados. Compilar todo el grafo y su hash **antes** del ensayo SQL comercial. Un SQL de negocio desconocido en MySQL se rechaza antes de transporte y se registra para revisión; no hay modo “observar y permitir” en la corrida. Los valores sensibles (PIN/hash) nunca entran a la traza.

## 9. Intervenciones restantes, sin nuevas auditorías encadenadas

| Intervención autorizable | Alcance concreto / dependencias | Entrada, aceptación y detención |
|---|---|---|
| **I. Implementación coherente de frontera durable + perfil de destino** | Nuevos contratos/contextos BootstrapOpen/ArmedFund y servicios/control models; migraciones aditivas de las dos tablas/índice **como archivos**; adaptador/hook de commit exterior de laboratorio; cambios mínimos de CashDemoBoundary/Gate/registro de apertura para estados tipados; no reescribir módulos C. Perfil de aislamiento, matriz de permisos y captura offline completa. | Entrada: aprobación de C2 y del diseño/amenaza, identidad de target aún no fingida. Aceptación: tests aislados de lifecycle/claim/commit/rollback, query/model graph cerrado y source hash, comportamiento histórico intacto/flags false. Detener si una rama o sumidero no puede cerrarse, si se necesita alterar valoración/DEC-12 o si el hook no garantiza atomicidad. |
| **II. Aprovisionamiento aislado y prueba SQL F1c por etapas** | Autorización explícita de VM, instancia, rutas/puerto/UUID nuevos, cuentas/grants, DDL revisado e instalación de control. Fixtures propios mediante servicios reales: usuarios/PIN, catálogo provisional, producto y compra a crédito antes de armado, periodo/sesión/cobro/vuelto nuevos. No dumps, backups o fixtures del laboratorio anterior. | Entrada: I aprobada, exclusión preventiva verificada y provisionadores desconectados; esquema/permisos exactos probados antes de negocio. Primero prepare/open/control y negativos sin negocio, luego venta/refund/cierre, rollback y carreras. Detener ante cualquier escritor no excluido, consulta/grant no previsto, estado incierto o divergencia; conservar evidencia sin ajustar saldos. |

Cada intervención necesita aprobación propia: esta fase no la concede. Se evita repetir un ciclo de reconocimiento general o dividir cada sentencia/guard en otra auditoría. I agrupa el cambio funcional y su prueba; II separa la autorización de infraestructura y ejecución SQL de su implementación offline.

Frente a C2, asegurar la instancia compartida contra cualquier escritor con DML exigiría retirar/atribuir credenciales antiguas, cerrar canales OS y posiblemente imponer una API de escritura/privilegios por procedimiento o rediseñar todos los sumideros. Ese costo y riesgo transversal excede la demostración. C2 reutiliza servicios y DDL revisados, pero añade un entorno y preparación nuevos: no es una forma de declarar corregida la arquitectura empresarial.

## 10. Pruebas no destructivas y preservación

Se agregó solo un **modelo de referencia de diseño** en `tests/Support/CashDemoDurableDesign.php`, su prueba explícita `tests/Isolated/H04CashDemoIII/DurableDesignTest.php` y el revisor offline `tests/LabWindows/w14-r2aiii-review.php`. No son CashDemoAuthority, CashRefundAuthorization, una migración o persistencia SQL.

**25 casos / 67 aserciones aprobadas**, 0 fallos, en [durable-design-final.xml](lab-w14-r2a-iii/durable-design-final.xml). Una primera ejecución de 21/59 también pasó y se conserva; se añadieron cuatro casos de intención conflictiva y pérdida de prueba después del claim. No se suman ambas ejecuciones como cobertura distinta.

Casos: PREPARED sin sesión, identidad de sesión obtenida del store doble, enlace atómico, owner/hash/conexión/coordinador/exclusión/generación incompatibles, operación desconocida, venta anterior a abrir, cierre anterior a drenar, rollback en apertura/finalización, resultado perdido resuelto sin repetir, operación incierta, cierre con diferencia/prepared/rollback, generación no reciclada, corrida activa duplicada, claim pendiente y huella de intención diferente. La recuperación usa pruebas booleanas **dobladas**; una autoridad real deberá derivarlas de SQL/estado/terminación, nunca recibirlas del cliente.

Comando ejecutado con PHP `-n`, mbstring, `--no-configuration`, `--do-not-cache-result`, bootstrap aislado F1a que exige cero drivers PDO, y solo ese archivo de prueba. No se ejecutaron suite general, GET_LOCK, MySQL ni regresiones comerciales. La atomicidad se simuló copiando/revirtiendo arrays: **no acredita rollback InnoDB, FK, aislamiento OS, emisor real o commit hook**.

El revisor offline contrasta la matriz/deltas con metadata sellada, verifica hashes de R2A-II y compara todas las fuentes/evidencias previas con un baseline de esta fase. Resultados: [review.json](lab-w14-r2a-iii/review.json), [baseline.json](lab-w14-r2a-iii/baseline.json) y [permission-matrix.json](lab-w14-r2a-iii/permission-matrix.json). Los tipos/FK reales de una instalación futura deberán comprobarse nuevamente antes de aplicar permisos/DDL.

Se conservaron código funcional, configuración, políticas, migraciones y evidencias W01–W14-R2A-II. **No se revalidaron ahora las 742 filas por SQL**: se preserva su evidencia anterior y no se ejecutó ningún canal capaz de modificarlas. Tampoco se consultaron o tocaron las bases protegidas o Laragon, leyó secretos, operó Git, modificó permisos, creó infraestructura o terminó procesos. `cash_refund.enabled=false` y fallback `demo_boundary_enabled=false` siguen en las fuentes normales; autoridades cerradas.

## 11. Riesgos residuales y dictamen final

- Los grants propuestos soportan locking reads, pero permiten modificaciones SQL más amplias que el contrato de aplicación; no son una barrera contra un runner comprometido. Una matriz por columnas más estricta no está acreditada y no se supone equivalente.
- C2 necesita pruebas reales de principal/ACL/lanzamiento/canales/credenciales y negación de escritores externos. Un nombre de VM, caja, UUID o ausencia de hilos no las sustituye.
- El bootstrap tipado, store durable y hook de commit son **diseño**, no capacidad instalada. Falta observar/cerrar el grafo comercial y comprobarlo con grants mínimos y MySQL en el destino nuevo.
- La recuperación debe resolver commits inciertos sin reconstruir fuentes, reutilizar operaciones revertidas, borrar evidencia ni acreditar una entrega física empresarial. Mantenimiento y pérdida de prueba detienen el ensayo.
- Los guards de destino requieren adaptación explícita al nuevo manifiesto real. Se mantienen F1a, FIFO/promedio/CMV históricos, fuentes/reversas, PIN y puertas H03/H04-B/H06, sin cambiar DEC-12 o cuentas.

**GO condicionado para implementar I con el perfil C2+D y controles descritos. NO-GO para armar/ejecutar F1c ahora, tanto en el laboratorio actual como en un entorno nuevo todavía no acreditado.** Si no se autoriza o no se demuestra el aislamiento externo y el contrato cerrado, conservar NO-GO en lugar de ampliar la autorización PHP. Finaliza R2A-III sin iniciar I, II/R2B, H03 o H06.
