# LAB-W15-P1 — Preparación estructural del destino segregado

Fecha: 2026-12-05. Alcance: revisión de perfil, fuentes, dependencias y compilación **offline**. **No se ejecutó SQL, DDL, DML, GRANT/REVOKE, migrador, bootstrap empresarial ni instalación de paquetes.** La VM permaneció apagada y sin NIC. F1b/F1c y las puertas H03/H04-B/H06 permanecen cerradas.

**Dictamen: NO-GO para promover el perfil o instalar hoy.** El plan estructural queda preparado para revisión: **178 sentencias cerradas, 35 tablas nuevas**, además de la tabla técnica P0 conservada. Faltan aprobación expresa del perfil, adaptación autorizada del contrato de versión/formato y preflight SQL fresco antes de instalar. La futura ejecución comercial tiene bloqueos adicionales de código, plataforma y acreditación de contratos.

## 1. Perfil observado e identidad

Se recalculó el SHA-256 de [f1c-segregated-target.w15-p0.observed.json](../tests/LabWindows/f1c-segregated-target.w15-p0.observed.json):

`7e727f26cb99545e11a83b96612131f709cf94e1c692bb82f6ac23903a44ac91`

Coincide exactamente con la referencia del propietario. Se comprobaron también **los nueve hashes de evidencia enlazados**, la correspondencia de identidad/grants con `guest-final/final-identity.json`, el ejecutable VirtualBox y la ausencia de enlaces/junctions en los directorios nuevos inspeccionados. Resultado: [profile-review.json](lab-w15-p1/profile-review.json).

| Identidad | Resultado / fuente |
| --- | --- |
| VM | `salon-demo-w15-p0`, UUID `54302c6b-b278-4411-aa44-07b6283e9a90`; consulta VirtualBox nueva |
| Estado actual | `poweroff`; ocho slots NIC `none`, UART desactivado, sin compartidos ni puertos publicados |
| Disco | VDI propio `a0b32a29-412d-4054-ab7f-725b0b3de13b`, sin montar ni modificar |
| MySQL | `8.4.13`, UUID `cc899a60-f0a3-11f1-9888-73d7ddcd6aad`; evidencia SQL P0 preservada |
| Destino | `salon_demo_f1c`, `/var/lib/w15-mysql/`, `127.0.0.1:3317` **dentro del namespace privado**; socket `/run/w15-mysql/mysql.sock` |
| Binario/configuración | `/usr/sbin/mysqld`: `a7c4bbd8fe18cc9a2861b4e2a1a25f140e21ac263b16fd7467dc050a726235a2`; `/etc/w15/mysql.cnf`: `f48352054a6fded52502d4e461ad29af546c583997899199a1ef37f7c140d6fc` |
| Principales | `w15-writer` UID 994, `w15-observer` UID 993; fuente P0, sin afirmar PID actual con la VM apagada |
| Autorización | `PENDING_OWNER_HASH_APPROVAL`, `approved_hash=null`, `business_authorized=false` |

La identidad SQL, los hashes internos, procesos y grants del huésped **no se volvieron a consultar en P1**. Se conservaron y verificaron sus evidencias P0; [vm-observed.txt](lab-w15-p1/vm-observed.txt) sí es una observación nueva del hipervisor. No se arrancó la VM para repetir hechos ya documentados. Antes de instalar será obligatorio contrastarlos nuevamente dentro del huésped, sin NAT.

El perfil observado es un documento de infraestructura, no el formato `SEALED` que consume `TargetProfile`. Este último exige literalmente **MySQL 8.4.3**, además de huellas y grants comerciales todavía no acreditados. No se modificó ese código, no se sustituyó la versión y no se editó el perfil `PENDING` original. **Verificar el hash no constituye aprobarlo.**

## 2. Compatibilidad MySQL 8.4.3 → 8.4.13

El manual 8.4 describe los contratos utilizados. Las [notas 8.4.13](https://dev.mysql.com/doc/relnotes/mysql/8.4/en/news-8-4-13.html) y el [formato de versiones](https://dev.mysql.com/doc/refman/8.4/en/mysql-releases.html) no sustituyen las pruebas del esquema. P0 registró `VERSION()=8.4.13` y paquete `8.4.13.1-1debian12`: se conservarán ambos identificadores; una revisión futura deberá capturar también la identidad completa disponible del servidor, sin equipararlos por suposición.

| Contrato | Acreditación disponible | Pendiente en destino |
| --- | --- | --- |
| InnoDB / modo estricto | P0: InnoDB y SQL mode exacto del perfil, incluida `STRICT_TRANS_TABLES` | Relectura antes de cada instalación |
| BIGINT UNSIGNED | Tabla técnica P0 y compilación de tipos FK | Padres/hijos ERP efectivos |
| DECIMAL(15,2), costos (15,6), cantidades (12/15,4) | [Valores exactos DECIMAL](https://dev.mysql.com/doc/refman/8.4/en/fixed-point-types.html); declaraciones originales conservadas | Persistencia, límites y redondeos de los servicios reales |
| JSON / GENERATED STORED | Contrato [JSON](https://dev.mysql.com/doc/refman/8.4/en/json.html) y [columnas generadas](https://dev.mysql.com/doc/refman/8.4/en/create-table-generated-columns.html); expresiones intactas | Metadata real, normalización semántica y rechazo de expresiones distintas |
| CHECK | Contrato [CHECK](https://dev.mysql.com/doc/refman/8.4/en/create-table-check-constraints.html); P0 tiene CHECK técnico | `ENFORCED=YES` y negativos sobre los 13 CHECK previstos; no probados en P1 |
| UNIQUE / FK compuestas | Grafo offline: columnas, orden, tipo entero y **clave padre única exacta** | Restricciones efectivas e índices de soporte de InnoDB |
| FOR UPDATE / FOR SHARE | [Locking reads](https://dev.mysql.com/doc/refman/8.4/en/innodb-locking-reads.html); matriz contempla SELECT+UPDATE para FOR UPDATE y SELECT para FOR SHARE | Bloqueos/esperas con cuentas nuevas sobre tablas ERP |
| Named locks | [GET_LOCK](https://dev.mysql.com/doc/refman/8.4/en/locking-functions.html): propiedad por conexión, independiente de COMMIT/ROLLBACK | No se reejecutó el coordinador Windows ni se atribuye su evidencia a esta VM |
| Transacciones/savepoints | Rollback técnico P0; [savepoints](https://dev.mysql.com/doc/refman/8.4/en/savepoint.html) del contrato 8.4 | Journal + negocio + commit exterior, nested commits y recuperación reales |

MySQL 8.4 restringe las [FK hacia claves no estándar](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html). El plan no desactiva esa restricción ni `FOREIGN_KEY_CHECKS`. No se cambió precisión, FIFO, promedio, CMV o política monetaria. Los cálculos PHP existentes que utilizan `round()` no quedan demostrados por compilar DECIMAL: deberán conservar sus expectativas en la regresión SQL.

**Conclusión:** compatibilidad estructural estática favorable; aceptación SQL y compatibilidad del autorizador pendientes. No se declara equivalencia funcional de versiones.

## 3. Dependencias e inventario mínimo

[Política de fuentes](../tests/LabWindows/w15-p1-source-policy.json): **42 migraciones fijadas por SHA-256**, más la fuente H13 de corrección de la FK de citas, registrada separadamente en [migration-inventory.json](lab-w15-p1/migration-inventory.json). No se cargan clases de migración ni se invoca `up()`/`down()`.

| Grupo | Tablas previstas / motivo |
| --- | --- |
| Identidad | `roles`, `users`: actor, supervisor, PIN y mutex |
| Catálogo / padres documentales | `items`, `providers`, `clients`, `customer_groups`, `services`, `service_categories`, `tax_templates`, `service_variants`, `appointments`: padres de FK conservadas, aunque el ensayo admita solo producto ordinario sin cliente/cita/estilista |
| Venta | `sales`, `sale_details`, `pagos`, `comisiones_generadas`: documentos, cobro/vuelto y guardas de anulación |
| Compra a crédito | `purchase_invoices`, `purchase_invoice_lines`, `cuentas_por_pagar`, `lotes`, `stock_ledger_entries`: circuito real preparatorio, fuera del período armado |
| Contabilidad | `monedas`, `tipos_cambio`, `centros_costo`, `periodos_contables`, `cuentas_contables`, `asientos_contables`, `detalle_asientos`: padres y resoluciones ING/CMV/REV/COM |
| Dependencia estructural H03 | `stock_ledger_lot_allocations` y columnas de representación/snapshot: la migración B2 requiere ese padre. Se conserva su CHECK fraccionable, **sin activación ni datos V2** |
| F1b | `stock_unit_movements`, `stock_unit_lot_allocations`, columnas/índices/CHECK prospectivos |
| F1c | `cash_sessions`, `cash_refunds`, `cash_refund_payments`, enlaces de venta/pago/asiento |
| Durable v2 | `cash_demo_runs`, `cash_demo_operations`, identidad compuesta de sesión y FK circular diferida |

Son **29 tablas base y seis nuevas de F1b/F1c/durable**. La técnica `w15_technical_probe` queda fuera del plan y conserva `(1,42)`; el total previsto tras instalar sería 36 tablas, no las 44 del laboratorio Windows.

Se excluyen nómina, bancos, divisas físicas, gastos, retiros, H06, aperturas de inventario, tablas web/cache/jobs, notificaciones y seeders. Notificaciones no es una dependencia del camino inmediato seleccionado: una rama retenida que intente usarla queda fuera del perfil. `gasto_id` de CxP y `periodo_nomina_id` de comisiones son columnas heredadas **sin FK**; no justifican instalar esos módulos. El candidato estático de fuentes no autoriza rutas adicionales.

### Consolidación segura para un destino vacío

La migración `fix_sales_and_details_schema` contiene DROP; la SCM y catálogos invocan seeders; RBAC y ciclo de vida contienen DML. **Ninguna se ejecutará completa.** El compilador extrae únicamente declaraciones Blueprint/literales revisados y consolida el estado final base en CREATE nuevos.

Las eliminaciones históricas de `appointments.stylist_id` y su FK, y los MODIFY de enums, solo intervienen en el **modelo virtual offline**. H13 aporta el destino final `appointments.service_id → services.id`. No hay DROP/MODIFY en el SQL instalable. La adición antigua de centro de costo se omite porque su guarda `hasColumn` ya está satisfecha por el CREATE original. [Procedencia no ejecutable](lab-w15-p1/folded-history-not-executable.json).

Esta consolidación es exclusiva de un esquema ERP vacío. Conserva tipos, defaults, nulabilidad y acciones FK heredadas, incluidas las CASCADE existentes de base; no autoriza borrados financieros. Todas las nuevas FK prospectivas/durables conservan sus acciones restrictivas. No se inventan filas de `migrations`, saldos ni backfill.

## 4. Manifiesto DDL cerrado

Artefactos de revisión:

- [ddl-manifest.json](lab-w15-p1/ddl-manifest.json): sentencia exacta, SHA-256, posición, fuente/hash/línea, dependencias, privilegios, estado previo/posterior y huellas del prefijo.
- [installation-plan.sql](lab-w15-p1/installation-plan.sql): representación legible, **sin autorización de ejecución**.
- [expected-schema.json](lab-w15-p1/expected-schema.json): columnas y orden, definición SQL, índices, FK y CHECK.
- [fk-index-verification.json](lab-w15-p1/fk-index-verification.json): prefijos de índices de soporte de FK, diferenciados de UNIQUE explícitos.

| Posiciones | Fase | Sentencias |
| --- | --- | ---: |
| 1–29 | CREATE base consolidado | 29 |
| 30–49 | Índices base | 20 |
| 50–97 | FK base, con todos los padres/índices existentes | 48 |
| 98–101 | CHECK estructurales base | 4 |
| 102–126 | F1b original | 25 |
| 127–156 | F1c original | 30 |
| 157–178 | Durable v2, incluida FK circular final | 22 |

Hash lógico del manifiesto: `f20c19ac60b7314ccb9f16774d89dacba33a1806548a221a2dbfcc8b6808b3f3`.

Contrato final **offline**: 35 PK, **72 FK**, **13 CHECK**, **79 índices únicos incluyendo las PK**, seis índices explícitos no únicos; 437 columnas. Estos números excluyen la tabla técnica y los índices secundarios implícitos que InnoDB cree para sus FK. No se presentan como objetos instalados.

Cada definición esperada exige verificar `COLUMNS` con orden/tipo/default/expresión, `STATISTICS`, `KEY_COLUMN_USAGE`, `REFERENTIAL_CONSTRAINTS`, `CHECK_CONSTRAINTS`, `TABLE_CONSTRAINTS` y SHOW CREATE. Los índices de soporte implícitos se comprueban por su prefijo y FK concreta; no permiten ignorar índices ajenos. Se deberá verificar también el charset/collation de esquema `utf8mb4/utf8mb4_unicode_ci` antes de los CREATE prospectivos que heredan el default. El CREATE de base lo fija explícitamente.

El reconocedor exige bytes y hash exactos por posición; no acepta SQL general, DROP, TRUNCATE, DML, objetos extra o cambios de definición. El reductor reconoce un **único prefijo estructural**, con orden de columnas incluido; rechaza huecos, objetos inesperados y estados incompatibles. La normalización de metadata real será parte del instalador posterior: las pruebas actuales usan estados virtuales, no INFORMATION_SCHEMA.

Antes de instalar: perfil aprobado, identidad fresca, solo tabla técnica intacta, ninguna tabla del plan presente, defaults de esquema correctos y grants acreditados. Si ya existe un prefijo, inspeccionarlo sin repetirlo y registrar una recuperación nueva. Después de cada DDL: inspección fresca y journal de confirmación inmutable. Un error detiene la instalación, conserva el prefijo real y revoca permisos temporales; no existe rollback DDL ficticio ni limpieza destructiva automática.

## 5. Matriz de privilegios

[privilege-matrix.json](lab-w15-p1/privilege-matrix.json) contiene **las 178 filas DDL**, el verbo SQL, objeto, padres, concesión/revocación y los perfiles funcionales propuestos.

| Principal | Situación actual P0 / propuesta posterior |
| --- | --- |
| Administrador | Solo mantenimiento confiable: desbloqueo/concesiones mínimas y revocación. Nunca runner funcional |
| `w15_structural@127.0.0.1` | Continúa bloqueado. CREATE de esquema y ALTER/INDEX/REFERENCES solo sobre la tabla técnica; insuficiente para instalar ahora |
| Writer | Actualmente SELECT/INSERT/UPDATE **solo** en tabla técnica. Perfil futuro armado de 20 tablas; preparación fuera de armado usa una propuesta de 25 |
| Observador | Actualmente SELECT solo en técnica; posteriormente SELECT sobre objetos aprobados, sin DML/DDL |

Para CREATE, se requiere CREATE sobre el esquema aprobado. Según [ALTER TABLE de MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/alter-table.html), ALTER requiere **ALTER, CREATE e INSERT**; no basta INDEX. El plan conserva INDEX para operaciones de índice y REFERENCES en cada tabla padre correspondiente. Se concederán permisos de tabla solo después de existir; el CREATE de esquema ya registrado puede cubrir CREATE, pero no los restantes permisos. Concesiones temporales, cuenta/host/objeto y roles se compararán como conjuntos y se restaurarán en `finally`, también ante fallo.

FOR UPDATE necesita SELECT y uno de UPDATE/DELETE/LOCK TABLES: la propuesta selecciona UPDATE. En fuentes inmutables, ese UPDATE es **capacidad SQL real para locks**, no autorización funcional para editar historia; deberá quedar denegado por contrato. FOR SHARE necesita SELECT. No se proponen privilegios globales, DELETE, FILE, PROCESS, GRANT OPTION o DDL para el writer.

No se aplicaron cambios de permisos ni se ensayaron grants nuevos en P1. La matriz no sustituye probarlos sobre el esquema instalado.

## 6. Código, autoload y PHP

Se verificó por lectura el bundle público P0 completo: **7.238 archivos, 86 paquetes runtime**, hash `e4b175af87a0098c14802ef7e349878d5807446ecf64184e0aa2a8b1cb02db81`. Su manifiesto conserva `7308ad8e01452833aa269cde8629d0cba0b2ba6cbecbd848497deca1d929a309`. Las **17 fuentes app** transferidas coinciden con sus copias actuales. [code-review.json](lab-w15-p1/code-review.json).

El paquete P0 contiene principalmente durable/contratos, no el ERP completo. No tiene autoload generado ni los controladores/servicios/modelos/launcher comercial necesarios: se enumeran **27 ausencias representativas** con origen/hash. [future-code-source-candidates.json](lab-w15-p1/future-code-source-candidates.json) identifica 90 fuentes candidatas por referencias estáticas; **no es cierre transitivo acreditado** frente a contenedor, imports agrupados, relaciones dinámicas o helpers.

`composer.lock` fija Laravel **13.23.0**, compatible por declaración con PHP `^8.3`; P0 tiene PHP **8.3.37**. La comparación de requisitos runtime con `php -m` P0 detecta **`ext-gd` ausente**, exigida por `phpoffice/phpspreadsheet 5.10.0`. Se documentan requisitos por paquete, hashes de origen y módulos en [php-platform-review.json](lab-w15-p1/php-platform-review.json). No se instaló ni descargó nada.

Además, el launcher técnico P0 usa `php -n` y carga únicamente mysqlnd/PDO/pdo_mysql/posix. El listado global de módulos no acredita un launcher Laravel futuro. Hará falta transferir el código mínimo revisado, completar plataforma, generar autoload **sin scripts/plugins** y fijar extensiones/configuración/autoridades/adaptadores/lector de postcondiciones y contratos por hash. Los bootstrap Windows históricos no pueden copiarse como launcher operativo sin adaptación de identidad. No usar `composer setup`, `.env` empresarial, package discovery automático o migración general.

Los contratos SQL/modelos de R2A-IV siguen `PENDING_SQL_ACREDITATION`, con cero autorizaciones comerciales. Sus doce muestras de control no acreditan OPEN/SALE/REFUND/CLOSE completos. No se creó proveedor que autorice por tabla o bandera.

## 7. Pruebas y reproducibilidad

Los scripts nuevos operan solo sobre archivos de revisión:

1. `w15-p1-compile.php`: gramática Laravel real, dialecto declarado 8.4.13, transporte que lanza excepción y **cero drivers PDO**. Extrae declaraciones sin cargar migraciones o aplicación.
2. `w15-p1-build.py`: consolidación, orden, verificación estática y manifiesto; **1.264 aserciones aprobadas, cero fallidas** en [selftest.json](lab-w15-p1/selftest.json).
3. `w15-p1-matrices.py`: matrices por verbo y requisitos de código/plataforma; sin concesiones.
4. `w15-p1-review.py`: lectura del bundle público y configuración VirtualBox; requiere permisos de lectura de la ruta externa. No lee `private/`, secretos ni discos de otras VMs.

La compilación se ejecutó con PHP host **8.3.30**, `-n`, únicamente `mbstring` adicional; no se atribuye a PHP del huésped. Los negativos ejercitaron el reconocedor real, prefijos, orden de columnas, tabla extra, posición equivocada, SQL alterado/destructivo, FK con tipo incompatible y ausencia de UNIQUE padre. No se ejecutaron suites ni pruebas comerciales.

Incidencias corregidas exclusivamente en el arnés nuevo: la gramática Laravel intentó consultar la versión al compilar DATE; se introdujo un dialecto offline explícito que no tiene PDO. La redirección inicial de diagnóstico se sustituyó por escritura JSON UTF-8 del compilador. No hubo error SQL, cambios en validadores empresariales o modificación de migraciones para forzar compatibilidad.

## 8. Preservación y límites

[preservation-final.json](lab-w15-p1/preservation-final.json) compara el conjunto de 372 archivos previos sellados en P1: migraciones, manifiestos/perfiles, políticas y evidencias seleccionadas. El inventario de entrega registra también las fuentes nuevas y sus hashes. Los nueve enlaces de evidencia P0 y el bundle público conservaron sus huellas.

La comprobación final se ejecuta mediante [w15-p1-finalize.py](../tests/LabWindows/w15-p1-finalize.py): comprueba hashes del manifiesto/compiladores, correspondencia de la matriz, enlaces del informe, flags cerrados y preservación. [delivery-files.json](lab-w15-p1/delivery-files.json) enumera los archivos nuevos de esta entrega; no se modificaron archivos funcionales anteriores.

No se accedió a bases protegidas, `salon_lab_core`, su datadir o credenciales. No se releyeron las 742 filas Windows ni W11: su diferencia histórica **C$37,50** sigue sustentada por evidencia previa preservada. Tampoco se releyó el contenido SQL técnico de la VM apagada; su estado deberá verificarse al arrancar para instalar. No se cambiaron NIC, Guest Additions, paquetes, MySQL, grants, flags, políticas o código funcional. No se operó Git.

El aislamiento preventivo P0 y su namespace no demuestran por sí solos que el futuro contrato SQL esté cerrado ni que un writer acreditado no pueda usar PDO directo. Host/root de mantenimiento son principales confiables, fuera del período armado; no se promete defensa contra administradores hostiles ni separación física empresarial del dinero.

## 9. Condiciones concretas para continuar

**La preparación P1 termina; no se instala automáticamente.** Para solicitar una instalación estructural se necesita una autorización independiente que abarque:

1. Aprobación expresa del hash observado y adaptación técnica revisada del perfil a la identidad/formato reales de 8.4.13, sin activar capacidad comercial ni aceptar rangos arbitrarios.
2. Aprobación del manifiesto cerrado y de la consolidación base, charset, esquema inicial, permisos temporales y procedimiento de prefijos. Preflight SQL fresco y comparaciones exactas antes del primer DDL.
3. Instalación únicamente de sus 178 sentencias, sin datos comerciales; comprobación real de todos los constraints, restauración de grants y apagado final. Cualquier deriva de fuente/identidad/estado detiene el proceso.

La preparación de código, `ext-gd`, autoload y launcher requiere autorización separada de infraestructura/transferencia; no bloquea diseñar el DDL, pero sí declarar listo Laravel. Más adelante, contratos y autoridades reales, control durable, fondos, ventas y reembolsos exigirán sus pruebas y permisos propios. No se inicia F1c comercial, H03 o H06.
