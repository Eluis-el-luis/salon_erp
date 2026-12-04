# LAB-W14-R1B — Finalización estructural F1c

Fecha: **2026-12-04**. Alcance: recuperación aditiva del laboratorio, conforme a la autorización LAB-W14-R1B. **Esquema F1c completo y verificado desde conexiones nuevas. Capacidad F1c cerrada.** No se ejecutaron reembolsos, apertura de fondos, compras, ventas, fixtures comerciales ni proveedores de autorización.

Se confirmaron exclusivamente las **19 sentencias originales 12–30**, todas con **SQLSTATE 00000**, sin repetir las once anteriores. Resultado: **44 tablas InnoDB**, dos tablas F1c vacías, **9 FK F1c / 15 columnas referenciantes**, **9 UNIQUE**, **4 CHECK ENFORCED=YES** y **2 PK nuevas**. Los totales F1c incluyen los objetos conservados de W14/R1 y excluyen los constraints anteriores de otros módulos.

## 1. Identidad efectiva y arranque

| Elemento | Evidencia efectiva |
| --- | --- |
| Servidor | MySQL **8.4.3**, `127.0.0.1:3317`, únicamente loopback |
| Esquema | `salon_lab_core` |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:\salon-lab-w01\data\` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID actual / padre monitor | **10156 / 7548**, ruta, argumentos y parentesco verificados |
| Roles activos | **NONE**, en cada conexión verificada |
| Motor | InnoDB |

SQL mode exacto: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. LabIdentity también comprobó rutas de tmp/log/pid, partial_revokes y transportes/opciones restringidos. No se cargó `.env`, bootstrap empresarial ni TestCase histórico.

Al comenzar no existían proceso MySQL ni listener del laboratorio; los archivos PID conservaban **3816/6956**. Assert-LabServer detuvo el intento antes de SQL. Se reutilizó el procedimiento manual revisado de W12 sobre el datadir existente, con nombres nuevos de evidencia/log de R1B. Se verificaron binario, configuración, UUID de auto.cnf, ausencia de enlaces/redirecciones, puerto libre y ausencia de proceso/servicio del laboratorio antes de arrancarlo. **Sin inicialización, restauración o cambio de configuración.** No se inició Laragon ni otra instancia. [Registro de arranque](lab-w14-r1b/start.json).

La ejecución directa del primer script fue rechazada por ExecutionPolicy antes de SQL. Se usó `powershell.exe -NoProfile -ExecutionPolicy Bypass -File ...`, exclusivamente para el proceso autorizado; no se cambió la política persistente de Windows.

| Etapa | Runtime | Observador | Provisionador | Administrador para grants |
| --- | ---: | ---: | ---: | ---: |
| Preflight | 8 | 9 | 10 | — |
| Intento inicial de validación detenido | 11 | 12 | 13 | 14 |
| Validación aprobada sin DDL | 15 | 16 | 17 | 18 |
| Instalación | 19 | 20 | **21** | 22 |
| Verificación independiente final | 23 | **24** | 25 | — |

Escritor DDL: `lab_w01_provision@127.0.0.1`. Runtime y observador conservaron cuentas separadas; administrador no ejecutó DDL ni negocio. Sus operaciones fueron lecturas de identidad/grants y GRANT/REVOKE de los objetos autorizados. Secretos DPAPI transmitidos por stdin privado, sin contraseñas en argumentos, manifiestos o informes.

## 2. Estado parcial inicial acreditado

INFORMATION_SCHEMA y SHOW CREATE coincidieron íntegramente con [la inspección R1](lab-w14-r1/inspection.json), no solo por nombre. El verificador reconoció el prefijo **1–11**, ausencia exacta de 12–30, y el esquema F1b conservado:

- `cash_sessions.cash_refund_version`: TINYINT UNSIGNED nullable, default NULL.
- `cash_sessions.fund_evidence`: JSON nullable, default NULL.
- `cash_sessions.f1c_open_owner`: BIGINT UNSIGNED, STORED GENERATED, nullable; CASE equivalente a `cash_refund_version = 1 AND estado = 'abierta' → user_id; ELSE NULL`.
- UNIQUE `cash_sessions_f1c_open_owner_unique(f1c_open_owner)`.
- `sales.cash_refund_version`: TINYINT UNSIGNED nullable; `refund_cash_session_id`: BIGINT UNSIGNED nullable, default NULL.
- FK `sales_refund_cash_session_id_foreign` hacia cash_sessions(id), RESTRICT/RESTRICT.
- `pagos.cash_session_id`: BIGINT UNSIGNED nullable, default NULL; FK `pagos_cash_session_id_foreign` con las mismas reglas.
- UNIQUE `f1c_payment_identity(id,venta_id,cash_session_id)` y `f1c_sale_fund_identity(id,refund_cash_session_id)`, orden exacto.

**42 tablas**, ninguna tabla de comprobantes F1c, ningún CHECK F1c, índice de asientos ausente. Todos los atributos prospectivos de documentos anteriores eran NULL. F1b permanecía completo, incluyendo sus ocho FK / veintitrés columnas referenciantes, CHECK, fuentes y asignaciones existentes. No se reinterpretó historia.

## 3. Clasificador de permisos por verbo y objeto

Se introdujo un contrato nuevo exclusivamente en el arnés; los manifiestos anteriores y sus declaraciones de privilegios se conservan como evidencia del intento original.

`W14R1BContract::classify()` primero exige igualdad de tokens con la sentencia fijada en su posición original. Después verifica verbo `ALTER TABLE` o `CREATE TABLE`, tabla, operación y definición. No acepta SQL general, múltiples sentencias o cambios destructivos.

Para **cada ALTER TABLE** se exigen **ALTER, CREATE e INSERT sobre la tabla**, independientemente de que la modificación sea UNIQUE, FK o CHECK. Para un índice explícito se contempla además INDEX. CREATE TABLE exige CREATE; las FK verifican REFERENCES sobre **la tabla padre real**, no solo sobre la tabla modificada. Estos requisitos se contrastaron con [ALTER TABLE de MySQL 8.4](https://dev.mysql.com/doc/refman/8.4/en/alter-table.html), [privilegios de MySQL](https://dev.mysql.com/doc/refman/8.4/en/privileges-provided.html) y [condiciones de FK](https://dev.mysql.com/doc/refman/8.4/en/create-table-foreign-keys.html).

CREATE, INSERT y REFERENCES ya estaban concedidos al provisionador en el esquema. Solo se añadieron temporalmente ALTER/INDEX por tabla. Se verificaron existencia real InnoDB, dependencias, identidad efectiva, conexión fija y conjuntos completos de grants. No se concedieron permisos de tabla inexistente. Las nuevas tablas recibieron ALTER/INDEX solo después de su CREATE verificado y cuando lo requirió la siguiente operación.

Las referencias requieren identidad única previa: las FK compuestas de reembolso dependen de los índices de sales, asientos, pagos y cash_refunds; la compilación offline valida el orden de esas dependencias y el prefijo real se inspecciona antes de cada sentencia. No se desactivaron FK ni se cambiaron definiciones o precisiones para superar un fallo.

## 4. Matriz completa de las diecinueve operaciones

La [matriz sellada](../tests/LabWindows/w14-r1b-remaining-ddl.json) contiene, por posición, **SQL exacto, SHA-256 individual, verbo, tabla, objeto, cuenta/host, permisos requeridos/existentes/temporales, referencias, dependencias, existencia previa y definiciones esperadas**. La [validación SQL](lab-w14-r1b/validation.json) añade las cadenas SHOW GRANTS reales y sus tuplas normalizadas.

Notación de esta tabla: **ACI = ALTER, CREATE, INSERT sobre el destino**; **I = INDEX**; **R(parent) = REFERENCES sobre el padre**. CREATE/INSERT/REFERENCES provienen de los grants originales del esquema; ALTER/INDEX son los únicos permisos temporales. No hay concesión de privilegios globales.

| Pos. original | Destino / objeto | Requeridos | Temporal por tabla | Dependencia |
| ---: | --- | --- | --- | --- |
| 12 | asientos_contables / f1c_income_identity | ACI + I | ALTER, INDEX | Tabla existente |
| 13 | cash_sessions / f1c_session_contract | ACI | ALTER | Columnas 1–3 |
| 14 | sales / f1c_sale_contract | ACI | ALTER | F1b y columnas 5–6 |
| 15 | CREATE cash_refunds | CREATE | Ninguno antes de CREATE | Ausencia acreditada |
| 16 | cash_refunds / cash_refunds_cash_session_id_foreign | ACI + R(cash_sessions) | ALTER, después de 15 | cash_sessions(id) |
| 17 | cash_refunds / cash_refunds_actor_id_foreign | ACI + R(users) | ALTER ya temporal | users(id) |
| 18 | cash_refunds / cash_refunds_supervisor_id_foreign | ACI + R(users) | ALTER ya temporal | users(id) |
| 19 | cash_refunds / f1c_refund_identity | ACI + I | INDEX adicional, ALTER ya temporal | CREATE 15 |
| 20 | cash_refunds / f1c_sale_fund_fk | ACI + R(sales) | ALTER ya temporal | UNIQUE 11 |
| 21 | cash_refunds / f1c_income_reversal_fk | ACI + R(asientos_contables) | ALTER ya temporal | UNIQUE 12 |
| 22 | cash_refunds / cash_refunds_operation_id_unique | ACI + I | Ya temporales | CREATE 15 |
| 23 | cash_refunds / cash_refunds_sale_id_unique | ACI + I | Ya temporales | CREATE 15 |
| 24 | cash_refunds / cash_refunds_income_reversal_id_unique | ACI + I | Ya temporales | CREATE 15 |
| 25 | cash_refunds / f1c_refund_contract | ACI | ALTER ya temporal | Columnas de 15 |
| 26 | CREATE cash_refund_payments | CREATE | Ninguno antes de CREATE | Ausencia acreditada |
| 27 | cash_refund_payments / f1c_refund_payment_fk | ACI + R(cash_refunds) | ALTER, después de 26 | UNIQUE 19 |
| 28 | cash_refund_payments / f1c_original_payment_fk | ACI + R(pagos) | ALTER ya temporal | UNIQUE 10 |
| 29 | cash_refund_payments / cash_refund_payments_payment_id_unique | ACI + I | INDEX adicional, ALTER ya temporal | CREATE 26 |
| 30 | cash_refund_payments / f1c_payment_delta | ACI | ALTER ya temporal | Columna original_delta |

Antes de DDL se verificó que cada permiso faltante estaba dentro de la política limitada y que el administrador tenía autoridad de concesión sobre esos objetos. El plan de las dos tablas futuras se validó offline y se volvió a comprobar contra sus objetos efectivos después de CREATE.

## 5. Prueba real de grants sin DDL e incidencia previa

El primer intento de esta etapa se detuvo por una **validación incorrecta nueva del arnés**, antes de GRANT/REVOKE o DDL: exigía literalmente `GRANT ALL PRIVILEGES ON *.* TO root@localhost WITH GRANT OPTION`. Esa exigencia no era parte del contrato autorizado ni una comparación correcta por conjuntos.

El fallo queda conservado en [grants.json](lab-w14-r1b/grants.json): **358 comprobaciones aprobadas, 1 fallida**, sin sentencias DDL ni eventos de privilegios. No se registraron las cadenas originales SHOW GRANTS en ese resultado fallido; por tanto, no se presenta como comparación forense completa de dos cadenas en aquel instante. En la nueva lectura sí se conservó íntegramente la representación real: lista expandida de privilegios estáticos con GRANT OPTION, además de sus otras líneas, en [validation.json](lab-w14-r1b/validation.json).

Se corrigió únicamente el arnés antes del primer DDL: `grantor()` verifica los privilegios necesarios, cuenta/host, objeto/alcance y GRANT OPTION; contempla revocaciones parciales aplicables y no requiere una concesión global ALL. Se añadieron negativos de privilegio ausente, ausencia de GRANT OPTION, usuario/host distintos y revocación aplicable. Esto no concede nuevos poderes al administrador ni al provisionador.

La validación posterior **1153/0**, sin DDL, conserva los hashes antes/después de los cuatro archivos propios del arnés revisados y exige que los demás sellos del preflight permanezcan iguales. No se sobrescribió el resultado fallido.

Prueba efectiva, conexión administrativa 18 / provisión 17, **20:46:59 UTC**:

| Tabla existente | Concedido | Comprobado | Revocado y restaurado |
| --- | --- | --- | --- |
| asientos_contables | ALTER, INDEX | SHOW GRANTS por conjuntos completos | Sí |
| cash_sessions | ALTER | Igual, sin faltantes/excesos | Sí |
| sales | ALTER | Igual, cuenta/host/alcance exactos | Sí |

Se revocó inmediatamente cada conjunto antes de probar el siguiente. La metadata y SHOW CREATE anteriores/posteriores fueron idénticos. No se confundió un orden textual diferente con un permiso diferente. Roles NONE. No se probaron concesiones sobre tablas futuras antes de crearlas.

## 6. Manifiesto y selftest cerrado

| Fuente o sello | SHA-256 |
| --- | --- |
| Migración inmutable `2026_12_04_000001_create_cash_refund_trace.php` | `284a039c92616136619735eb8e57431794166ccec361673a7eba2182562c531d` |
| Manifiesto W14 lógico conservado | `2579ddd6e00d042e5a20f287a3998a225eb6f685ce69d9d903cf62b53ffb2fa6` |
| Manifiesto R1 lógico conservado | `407c8b44fba6a1438b04a37ce90a5943ad5833b7bafba25cd6afb5a9036c39f6` |
| Manifiesto R1B lógico | `d5b98bb9b6c2893a3a40e0a740ed31c3011a86c4f7ffe5f0742e07e4ff6bea20` |
| Archivo físico R1B | `6238e5e617a403df9f897946c82a5eb710e360169b6aa6596127bfb561242a08` |

Hash lógico: JSON compacto con JSON_UNESCAPED_SLASHES, excluyendo solo manifest_sha256. El manifiesto fija hashes de migración, padres y evidencias; once operaciones `execute=false` y diecinueve `execute=true`. No se invocó up(), se alteró una migración, se insertó una fila ficticia de migraciones o se borró un marcador para repetir una instalación.

Selftests finales offline: **221 comprobaciones nuevas R1B**, **91 del normalizador R1** y **249 del contrato padre**, todas aprobadas. Cubren reconocimiento exacto de las 19 posiciones, delimitadores opcionales, verbos/permisos, dependencias, exclusión de las once satisfechas, SQL/hash, rechazo de sentencias alteradas, destructivas, ajenas o fuera de orden, FK/UNIQUE/CHECK del contrato y comparación de grants por tuplas. El normalizador conserva los fixtures reales y negativos de literales, charset, escapes y precedencia; no se modificó en esta intervención.

## 7. DDL confirmado y progreso

Instalación conexión **21**, terminada **20:48:20 UTC**. **19/19 sentencias confirmadas**, todas **00000**, y definición posterior inspeccionada. No hubo SQLSTATE inesperado ni reintento DDL.

Antes de cada sentencia: identidad vinculada al connection ID, rol, SQL mode, grants efectivos, ausencia de transacción, manifiesto y SQL/hash, prefijo exacto. Después: registro durable, metadata/SHOW CREATE y constraints del nuevo prefijo. [install.json](lab-w14-r1b/install.json) contiene SQL/hash, SQLSTATE, duración individual, conexión y SHOW CREATE posterior. El progreso propio externo es `E:\salon-lab-w01\evidence\w14-r1b-progress.json`.

| Posiciones | Operaciones confirmadas |
| --- | --- |
| 12 | Índice UNIQUE de asientos |
| 13–14 | CHECK de sesión y venta |
| 15 | CREATE cash_refunds, 18 columnas y PK |
| 16–18 | FK de sesión, actor y supervisor |
| 19 | UNIQUE de identidad reembolso/venta/sesión |
| 20–21 | FK compuestas de venta/fondo y reversa de ingreso |
| 22–24 | UNIQUE de UUID, venta y REV-ING |
| 25 | CHECK de importe, moneda y prepared/recorded |
| 26 | CREATE cash_refund_payments, 8 columnas y PK |
| 27–28 | FK compuestas de comprobante y pago original |
| 29 | UNIQUE de pago original |
| 30 | CHECK de delta no cero |

Los DDL son durables individualmente; no se presentó el mecanismo como una transacción comercial ni un rollback DDL. Se mantuvieron timeouts de locks de diez segundos. No se ejecutaron operaciones originales 1–11.

## 8. Esquema final integral

El verificador volvió a comparar **todo el contrato de treinta operaciones** con la migración fijada y el esquema base, desde PDO nuevos. Verificó columnas en orden, tipos, nulabilidad/defaults, EXTRA, AST de expresiones, índices/orden/unicidad, PK, FK/columnas/referencias/reglas y CHECK/enforcement. También comprobó ausencia de objetos inesperados, admitiendo únicamente índices FK compartidos compatibles. SHOW CREATE completo queda en [verify.json](lab-w14-r1b/verify.json).

| Elemento | Resultado |
| --- | --- |
| Tablas | **44 InnoDB**, 42 anteriores y dos F1c |
| Columnas prospectivas anteriores | Tres cash_sessions, dos sales y una pagos, tipos originales y default NULL |
| f1c_open_owner | STORED GENERATED, BIGINT UNSIGNED, expresión equivalente y UNIQUE |
| f1c_income_identity | UNIQUE(id,referencia_id), orden exacto |
| cash_refunds | **18 columnas**, PK(id), vacía |
| cash_refund_payments | **8 columnas**, PK(id), vacía |
| FK F1c | **9 constraints / 15 columnas referenciantes**, RESTRICT en UPDATE y DELETE |
| UNIQUE F1c | **9**, incluyendo owner, identidades compuestas, UUID, venta, REV-ING y pago |
| CHECK F1c | **4, todos ENFORCED=YES** |
| PK nuevas | **2**, ambas id BIGINT UNSIGNED auto_increment |
| Importes | amount, fund_delta y original_delta **DECIMAL(15,2)** |
| Versiones/evidencia | Correspondencia NULL o versión admitida según contrato |

CHECK `f1c_session_contract`: versión/evidencia de apertura coherentes. `f1c_sale_contract`: versión F1c exige F1b=1 y sesión atribuida. `f1c_refund_contract`: amount positivo, currency='nio'; prepared requiere delta/fecha/evidencia NULL; recorded exige delta=-amount, fecha y evidencia no NULL. `f1c_payment_delta`: original_delta distinto de cero. Se verificaron las expresiones originales, sin simplificarlas o añadir reglas.

Las FK enlazan venta/sesión, pago/sesión, comprobante/sesión, actores, venta/fondo, REV-ING/venta y comprobante/pago/venta/sesión. Los estados no equivalen a autorización empresarial o evidencia física real. Esta intervención comprobó definiciones y ENFORCED; **no ejecutó INSERT inválidos, casos comerciales, rollback comercial o concurrencia**.

## 9. Privilegios temporales y restauración

Durante instalación:

| Tabla | Concesión efectiva UTC | Revocación UTC |
| --- | --- | --- |
| asientos_contables | ALTER, INDEX, **20:47:48** | **20:48:18** |
| cash_sessions | ALTER, **20:47:49** | **20:48:18** |
| sales | ALTER, **20:47:51** | **20:48:18** |
| cash_refunds | ALTER **20:47:54**, INDEX **20:48:00**, después de CREATE | **20:48:18** |
| cash_refund_payments | ALTER **20:48:11**, INDEX **20:48:15**, después de CREATE | **20:48:18** |

Revocación en orden inverso, sin errores. Los grants finales desde PDO nuevos coinciden exactamente con los iniciales:

- Provisionador: USAGE; SELECT/INSERT/CREATE/REFERENCES sobre salon_lab_core.*; ALTER históricos solo sobre periodos_contables, providers y purchase_invoices.
- Runtime: USAGE y SELECT/INSERT/UPDATE/DELETE sobre salon_lab_core.*; sin DDL o GRANT OPTION.
- Observador: USAGE y SELECT sobre salon_lab_core.*.

No se añadieron grants globales ni permanentes. Los permisos DML/SELECT ya existentes a nivel de esquema abarcan automáticamente las nuevas tablas; eso **no constituye exclusividad por fondo**. Roles NONE; Laravel no fue arrancado y todos los PDO terminaron fuera de transacción.

## 10. Preservación y resultados

**742 filas / 42 tablas anteriores conservadas por PK, conteo y proyección**, incluyendo los movimientos/asignaciones F1b de R2. Datos nuevos de columnas exclusivamente NULL; ambas tablas F1c vacías. Usuarios se comparan en su proyección segura, sin extraer credenciales. Ningún pago, venta, comprobante o fondo nuevo.

Se comprobaron los **179 hashes originales W14** y el sello ampliado de **508 archivos** de R1B, incluyendo fuentes funcionales, config, migraciones, evidencias y manifiestos anteriores. La revisión del arnés entre el primer preflight y su validación posterior está registrada explícitamente; no se atribuyen aquellos hashes a una ejecución que usó otra versión. Las etapas de instalación y verificación final usaron el mismo sello aprobado.

**W11 intacto**: kárdex **C$387,50**, mayor **C$350,00**, diferencia histórica **C$37,50**. Sin ajuste, backfill, nuevas asignaciones retrospectivas o reanulación.

| Etapa real | Aprobadas | Fallidas | DDL confirmado |
| --- | ---: | ---: | ---: |
| Selftest R1B inicial | 214 | 0 | 0 |
| Preflight SQL | 621 | 0 | 0 |
| Primera validación de grantor detenida | 358 | **1** | 0 |
| Selftest R1B final corregido | **221** | 0 | 0 |
| Normalizador R1 / contrato padre | **91 / 249** | 0 | 0 |
| Validación real de grants sin DDL | **1153** | 0 | 0 |
| Instalación controlada | **7293** | 0 | **19** |
| Verificación desde PDO nuevos | **812** | 0 | 0 |

Son comprobaciones estructurales/de arnés, muchas repetidas por sentencia, no escenarios funcionales independientes. El fallo previo se conserva, aunque la validación corregida fue aprobada antes de instalar. No se suman ejecuciones históricas como nueva cobertura SQL.

No hubo acceso a bases protegidas, código funcional modificado, migraciones generales, seeders, suites generales, DROP/TRUNCATE, restauraciones, resets, backfill o comandos Git. F1a, F1b, F1c y puertas H03/H04-B/H06 permanecen sin cambios.

## 11. Archivos y evidencia

Archivos nuevos exclusivamente del arnés:

- `tests/LabWindows/W14R1BContract.php`: contrato cerrado y clasificación de permisos/autoridad.
- `tests/LabWindows/W14R1BSupport.php`: preflight, identidad vinculada, matriz, preservación y progreso.
- `tests/LabWindows/w14-r1b-build.php`, `w14-r1b-selftest.php`.
- `tests/LabWindows/w14-r1b-remaining-ddl.json`: manifiesto inmutable propio.
- `tests/LabWindows/w14-r1b.php`, `run-w14-r1b.ps1`: fases y revocación ante éxito/error.
- `tests/LabWindows/w14-r1b-start-existing.ps1`: arranque revisado con evidencia/log nuevos.
- Este informe y JSON propios en `docs/lab-w14-r1b/`.

Evidencia local: [preflight](lab-w14-r1b/preflight.json), [intento de grants conservado](lab-w14-r1b/grants.json), [validación aprobada](lab-w14-r1b/validation.json), [instalación](lab-w14-r1b/install.json), [verificación final](lab-w14-r1b/verify.json), [arranque](lab-w14-r1b/start.json). Copias externas `E:\salon-lab-w01\evidence\w14-r1b-*.json`; progreso propio `w14-r1b-progress.json`. Los marcadores y manifiestos W14/R1 no se tocaron. No hubo modificación de archivos existentes de negocio ni de arnés anterior.

## 12. Exclusividad de fondos pendiente

**El esquema completo no demuestra seguridad física del efectivo ni exclusividad de un fondo.** FK/UNIQUE/CHECK acreditan identidades, relaciones, importes/estados y documentación estructurada; no atribuyen a una sesión las salidas existentes de Caja general.

Se conserva el hallazgo de **PagoProveedorService::registrar**, **RetiroController::store** y otros escritores posibles sin fondo/sesión. No se invocaron, modificaron o bloquearon. El permiso runtime de esquema tampoco impide por sí solo un escritor ajeno. No se creó ni registró un proveedor CashRefundAuthorization, no se habilitó F1b/F1c y no se usó saldo global, nombre de turno o booleano como prueba de exclusividad.

## 13. Entrada a una intervención LAB-W14-R2A

La dependencia estructural queda satisfecha; **R2A no se inicia aquí**. Una intervención autorizada independiente deberá:

1. Repetir identidad, grants, esquema completo y preservación, incluyendo las dos tablas nuevas todavía vacías.
2. Identificar las rutas efectivas capaces de ingresar/retirar Caja, con origen, sesión/fondo y cuenta; delimitar el efectivo físico compartido.
3. Definir y comprobar contención o atribución operativa de cada escritor, incluyendo pagos a proveedores y retiros, con mutex compatible con cobro, devolución y cierre.
4. Demostrar rechazo de una salida no atribuida y ausencia de doble conteo entre libro operativo/REV-ING/arqueo; el modelo actual no aporta esa demostración.
5. Solo tras satisfacer esa garantía, proponer capacidad tipada ligada al PDO y al fondo reales, con negativos de identidad, reconexión, escritor ajeno y pruebas de concurrencia/rollback correspondientes.

No hay aprobación empresarial/profesional externa derivada de este resultado. **R1B termina con instalación estructural completa, historia preservada y autorización F1c cerrada**, sin iniciar R2A, R2B, H03 o H06.
