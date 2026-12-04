# LAB-W14-R1 — Recuperación estructural F1c detenida por privilegio insuficiente

Fecha **2026-12-04**. **R1 incompleto: ocho de las veintisiete sentencias pendientes fueron confirmadas.** El normalizador se corrigió y validó contra las expresiones archivadas y el servidor real. MySQL rechazó la novena sentencia R1, `ALTER TABLE asientos_contables ADD UNIQUE`, porque el arnés había concedido únicamente INDEX a esa tabla y faltaba ALTER.

Estado durable: **11 de 30 operaciones satisfechas** (tres W14 + ocho R1), **19 pendientes**, posiciones originales **12–30**. Todos los permisos temporales se revocaron. La inspección posterior confirma **742 filas preservadas / 42 tablas InnoDB**. **El criterio de aceptación estructural no está cumplido.** No se habilitó F1c/F1b, no se creó proveedor de fondos, ni se inició R2A/R2B/F2/F3 o negocio.

Evidencia nueva, sin sobrescribir W14:

- [Ready: identidad, inventario parcial, expresiones reales y selftests](lab-w14-r1/ready.json).
- [Instalación detenida: SQL confirmado, error y revocaciones](lab-w14-r1/install.json).
- [Inspección posterior con conexiones nuevas](lab-w14-r1/inspection.json).
- [Manifiesto exclusivo R1](../tests/LabWindows/w14-r1-remaining-ddl.json). Conserva su contenido original; ahora sus posiciones 1–8 también están satisfechas y **no debe repetirse completo**.

## 1. Identidad efectiva

| Control | Resultado |
| --- | --- |
| MySQL / endpoint / esquema | **8.4.3 / 127.0.0.1:3317 / salon_lab_core** |
| UUID | `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Datadir | `E:\salon-lab-w01\data\` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración / SHA-256 | `E:\salon-lab-w01\my.ini` / `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| Proceso / monitor / listener | Servidor **6956**, monitor **3816**, parentesco y argumentos verificados; único listener **127.0.0.1:3317** |
| Ready PDO | Runtime **68**, observador **69**, provisionador **70** |
| Instalación PDO | Runtime **71**, observador **72**, provisionador DDL **73**, administrador de grants **74** |
| Inspección posterior PDO nuevos | Runtime **75**, observador **76**, provisionador **77**, sin administrador |

Se repitieron `Assert-LabServer` y `LabIdentity`: hashes reales, rutas sin redirecciones, UUID de disco/SQL, procesos/parentesco/listener actuales y usuario/esquema de cada conexión. El servidor estaba activo y no se arrancó ni reinició. Roles efectivos **NONE**. InnoDB y SQL mode exactos: `ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`.

Solo se usó DSN fijo al laboratorio. Sin `.env`, bootstrap empresarial, TestCase histórico o conexiones a las tres bases protegidas. Credenciales DPAPI por stdin privado; no se documentan contraseñas ni se usan credenciales administrativas como runner funcional.

## 2. Estado inicial comprobado

INFORMATION_SCHEMA completo y SHOW CREATE de las cuarenta y dos tablas coincidieron exactamente con la inspección W14. El verificador del prefijo original comprobó las tres columnas y ausencia de las veintisiete operaciones pendientes:

1. `cash_sessions.cash_refund_version`, TINYINT UNSIGNED nullable, default NULL.
2. `cash_sessions.fund_evidence`, JSON nullable, default NULL.
3. `cash_sessions.f1c_open_owner`, BIGINT UNSIGNED nullable, default NULL, STORED GENERATED, expresión del contrato original.

Todas sus filas eran NULL. No existían el UNIQUE del owner, columnas F1c en sales/pagos, tablas de reembolso o CHECK/FK/UNIQUE F1c adicionales. El resto del esquema, incluyendo todas las definiciones F1b, coincidía con el baseline original W14/R1B.

El nuevo normalizador acreditó antes de cualquier DDL la equivalencia del campo generado desde INFORMATION_SCHEMA y SHOW CREATE frente a la migración. No se repitieron las tres sentencias previas, no se ejecutó `up()` y no se modificó la migración.

## 3. Normalizador: reproducción y corrección

Archivos de arnés: `W14R1Expression.php` y adaptaciones de verificación en `W14Support.php`. El reconocedor cerrado de sentencias `W14Contract` conserva su restricción de SQL permitido; **no se amplió para ejecutar SQL general**.

Se usaron como fixtures los textos reales de `docs/lab-w14/inspection.json` y la declaración fijada por hash. El selftest primero reprodujo el rechazo del lexer anterior sobre la expresión archivada. Después comprobó que las tres fuentes producen el mismo AST:

- Migración: `CASE WHEN cash_refund_version = 1 AND estado = 'abierta' THEN user_id ELSE NULL END`.
- INFORMATION_SCHEMA: palabras/identificadores y literal con `_utf8mb4` y escapes adicionales de representación.
- SHOW CREATE: expresión SQL con `_utf8mb4'abierta'`, paréntesis y formato normalizados por MySQL.

La procedencia se indica explícitamente como **`sql`** o **`information_schema`**. Primero se intenta leer SQL real. Solo para metadata etiquetada, si eso falla, se decodifica **una capa canónica** de representación de comillas/backslash y se exige que su recodificación reproduzca exactamente el texto recibido. El resultado vuelve al parser limitado. No se usa `stripslashes`, sustitución global de literales o comparación textual simple.

El lexer diferencia identificadores, números, símbolos, palabras SQL y cadenas. Decodifica dentro del literal las comillas SQL duplicadas/escapadas preservando su valor; reconoce el charset explícito admitido sin eliminar contenido del literal. El AST conserva CASE, signos, IS NULL y precedencia AND/OR/comparaciones. Solo aplana asociaciones equivalentes de AND u OR y elimina agrupación redundante; no transforma una condición en otra. Hay límites de longitud, tokens y profundidad.

Negativos: estado `cerrada`, versión distinta de 1, otro resultado/identificador en lugar de user_id, ELSE no NULL, OR por AND, literal con comilla real añadida, precedencia distinta, truncamiento, comentarios/tokens desconocidos y SQL adicional. También se comprueba que una representación escapada no se acepte como SQL real y que `'O''Brien'` y `'O\'Brien'` conserven el mismo valor, sin convertir `'abierta''x'` en `'abiertax'`.

**Antes del DDL:** 88 comprobaciones nuevas y 249 del contrato original, todas aprobadas. Ready volvió a consultar ambas expresiones reales; coincidieron con el AST de la migración y con las definiciones archivadas.

Después de la parada se endureció adicionalmente el arnés para que un literal `'and'`, identificador entre backticks `AND` o `NULL` identificado no se interpreten como operadores/palabras SQL. Son **tres negativos nuevos**, ejecutados solo offline: resultado final **91 nuevas / 249 originales**. La inspección posterior registra los hashes anterior/actual de esos dos archivos de parser/selftest. No se reintentó DDL tras ese endurecimiento ni se atribuye retroactivamente a la versión ejecutora anterior.

## 4. Manifiesto exclusivo R1

Fuente inmutable: `database/migrations/2026_12_04_000001_create_cash_refund_trace.php`.

| Referencia | SHA-256 |
| --- | --- |
| Migración | `284a039c92616136619735eb8e57431794166ccec361673a7eba2182562c531d` |
| Manifiesto W14 lógico, conservado | `2579ddd6e00d042e5a20f287a3998a225eb6f685ce69d9d903cf62b53ffb2fa6` |
| Manifiesto R1 lógico | `407c8b44fba6a1438b04a37ce90a5943ad5833b7bafba25cd6afb5a9036c39f6` |

Hash lógico: JSON compacto con `JSON_UNESCAPED_SLASHES`, excluyendo únicamente `manifest_sha256`. Ready conserva también el hash del archivo físico y el sello de fuentes/evidencias.

El JSON identifica laboratorio, migración, manifiesto/evidencia padres, tres operaciones satisfechas `execute=false`, veintisiete pendientes `execute=true`, SQL/hash individual, posiciones nueva/original, prefijos requeridos, declaraciones de columnas/constraints y AST de referencia. Se regeneró offline desde la fuente y evidencia fijadas, nunca desde suposiciones sobre PID/estado SQL.

El selftest reconoció las veintisiete sentencias cerradas y rechazó SQL ajeno/destructivo/fuera de orden. Los grants se compararon como conjuntos de usuario/host/objeto/privilegio. **Limitación confirmada:** la clasificación heredada de una operación `unique` declaró INDEX, pero no reflejó el requisito ALTER del verbo `ALTER TABLE`; por eso el manifiesto y prueba de privilegios no bastaban para esa sentencia. El registro original se conserva sin corregirlo retrospectivamente.

## 5. DDL realmente confirmado y fallo

Todos los siguientes DDL terminaron con **SQLSTATE 00000**, conexión de provisión **73**, y verificación de definición posterior aprobada:

| Posición R1 | Original W14 | Operación |
| ---: | ---: | --- |
| 1 | **4** | UNIQUE `cash_sessions_f1c_open_owner_unique(f1c_open_owner)` |
| 2 | **5** | Columna `sales.cash_refund_version` |
| 3 | **6** | Columna `sales.refund_cash_session_id` |
| 4 | **7** | FK `sales_refund_cash_session_id_foreign` → cash_sessions(id) |
| 5 | **8** | Columna `pagos.cash_session_id` |
| 6 | **9** | FK `pagos_cash_session_id_foreign` → cash_sessions(id) |
| 7 | **10** | UNIQUE `f1c_payment_identity(id,venta_id,cash_session_id)` |
| 8 | **11** | UNIQUE `f1c_sale_fund_identity(id,refund_cash_session_id)` |

Cada sentencia fue precedida por identidad/grants, manifiesto y prefijo estructural; luego se guardaron SQL/hash, SQLSTATE, duración y SHOW CREATE. `w14-r1-progress.json` es propio de R1 y conserva el intento de la posición 9 y las ocho completadas.

Sentencia R1 **9**, original **12**, **no confirmada**:

```sql
alter table `asientos_contables`
add unique `f1c_income_identity`(`id`, `referencia_id`)
```

Error real **SQLSTATE 42000 / MySQL 1142**:

```text
ALTER command denied to user 'lab_w01_provision'@'localhost'
for table 'asientos_contables'
```

La cuenta efectiva de provisión verificada fue `lab_w01_provision@127.0.0.1`; `localhost` es la representación del host en el mensaje de MySQL, no una conexión alternativa.

**Causa confirmada:** el arnés concedió solo INDEX en asientos_contables, a diferencia de ALTER/INDEX en las otras tres tablas. El SQL empleado es ALTER TABLE, por lo que esa concesión era insuficiente. No es un defecto demostrado de FK, precisión o valoración F1c. Se detuvo inmediatamente, sin conceder ALTER para reintentar ni continuar con otras sentencias. Ninguna operación original 12–30 quedó instalada.

## 6. Privilegios temporales y revocación

A las **11:43:32 UTC**, por tabla existente:

- ALTER, INDEX en cash_sessions, sales y pagos.
- INDEX en asientos_contables; este fue el conjunto insuficiente para la sentencia rechazada.

El administrador solo ejecutó GRANT/REVOKE de esos objetos. El DDL utilizó el provisionador; no se crearon usuarios ni ampliaron grants globales. Las dos tablas futuras no llegaron a existir ni recibieron privilegios.

Los cuatro grants se revocaron a las **11:43:40 UTC**, en orden inverso; **cero errores de revocación**. Tanto el manejador de fallo como las nuevas conexiones 75/76/77 acreditaron exactamente los permisos originales:

- Runtime: USAGE global, SELECT/INSERT/UPDATE/DELETE del esquema, sin DDL.
- Observador: USAGE global y SELECT del esquema.
- Provisionador: USAGE; SELECT/INSERT/CREATE/REFERENCES del esquema; solo los ALTER históricos sobre periodos_contables, providers y purchase_invoices.

Roles NONE. Sin transacciones abiertas al finalizar. El esquema parcial es durable: no se presentó la revocación como rollback DDL o rollback comercial.

## 7. Estado estructural final real

La inspección de lectura comprobó el **prefijo completo original 1–11**, las definiciones de todos sus objetos y la ausencia del resto. La metadata coincide exactamente con el estado capturado al fallar.

| Elemento F1c | Estado |
| --- | --- |
| cash_sessions: tres columnas originales | Conservadas; expresión STORED equivalente al contrato acreditada automáticamente |
| UNIQUE generado por owner | **Instalado**, columna/orden/UNICIDAD verificados |
| sales: versión y sesión nullable | **Instaladas**, TINYINT UNSIGNED y BIGINT UNSIGNED, default NULL |
| pagos: sesión nullable | **Instalada**, BIGINT UNSIGNED, default NULL |
| FK nuevas | **2 constraints / 2 columnas referenciantes**, hacia cash_sessions(id), RESTRICT en UPDATE/DELETE |
| UNIQUE F1c nuevos | **3**, por owner, identidad de pago e identidad venta/fondo |
| CHECK F1c | **0 instalados**; no se declara ENFORCED para objetos ausentes |
| `f1c_income_identity` | **Ausente** |
| cash_refunds / cash_refund_payments | **Ausentes**, sin PK, FK o constraints de esas tablas todavía |
| Tablas del laboratorio | **42 InnoDB**, sin reconstrucciones |
| Operaciones originales satisfechas / pendientes | **11 / 19**, pendientes **12–30** |

No existe backfill: todas las columnas F1c de sesiones, ventas y pagos anteriores siguen NULL. Se conservan todos los objetos F1b previos mediante comparación del esquema original más el delta exacto permitido. No se considera íntegra la instalación por tener algunos nombres/columnas correctos: faltan tablas y las restricciones de estado, importes, UUID, REV-ING y pagos de los comprobantes.

## 8. Preservación, selftests y archivos

El snapshot histórico conserva **742 filas / 42 tablas** por PK/conteo; usuarios en proyección segura, sin exportación de credenciales. Se comprobaron los **179 hashes originales W14** y, adicionalmente, el sello de R1 para todos los archivos preservados. Única variación posterior al intento en ese sello: los dos archivos de parser/selftests endurecidos, autorizados como arnés y registrados con hash antes/después en la inspección. Fuentes funcionales F1a/F1b/F1c, migración, documentos/evidencias W01–W14 y sus marcadores permanecen intactos.

W11 se conservó con lectura limitada al laboratorio: kárdex **C$387,50**, mayor atribuible **C$350**, diferencia **C$37,50**. No se reanuló, reparó ni creó compensación. No hubo acceso a bases protegidas, cambios de Laragon, migraciones generales, seeders, restauraciones, backfill, suites completas u operaciones Git.

| Comprobación | Aprobadas | Fallidas |
| --- | ---: | ---: |
| Selftest nuevo antes de DDL | **88** | 0 |
| Selftest DDL padre | **249** | 0 |
| Ready SQL real, sin DDL | **307** | 0 |
| Instalación detenida | **1283** | **1** |
| Selftest nuevo tras endurecimiento offline | **91** | 0 |
| Inspección SQL final de lectura | **533** | 0 |

Son controles repetidos de arnés/estructura/preservación, no casos comerciales. No se suman para declarar la instalación aprobada. No se ejecutaron negativos DML de CHECK/FK/UNIQUE, pagos, devolución, cierre, rollback comercial o concurrencia.

Archivos nuevos: `tests/LabWindows/W14R1Expression.php`, `W14R1Contract.php`, `W14R1Support.php`, `w14-r1-build.php`, `w14-r1-remaining-ddl.json`, `w14-r1-selftest.php`, `w14-r1.php`, `run-w14-r1.ps1`, `w14-r1-inspect.php`, `inspect-w14-r1.ps1`, este informe y JSON propios en `docs/lab-w14-r1/` / `E:\salon-lab-w01\evidence\w14-r1-*.json`. Único archivo existente modificado: **tests/LabWindows/W14Support.php**, para usar el normalizador nuevo en las lecturas de metadata. No se tocó código empresarial.

## 9. Exclusividad del fondo: hallazgo independiente pendiente

La instalación, aunque se completara, solo acreditaría identidades y documentación estructurada. El UNIQUE por owner limita turnos F1c abiertos por usuario; las FK vinculan venta/sesión, pago y comprobante/reversa; los CHECK propuestos restringen estados y deltas. **Nada de ello acredita por sí solo exclusividad física del efectivo o ausencia de escritores no atribuidos.**

Siguen pendientes los caminos confirmados por inspección anterior: PagoProveedorService::registrar, RetiroController::store y otras salidas de Caja general sin sesión/fondo acreditado. No se modificaron, bloquearon o invocaron aquí. No se creó proveedor CashRefundAuthorization ni se usó una declaración sintética como autorización. La guardia F1c y las puertas ajenas permanecen cerradas.

## 10. Recuperación restante y entrada a LAB-W14-R2A

**R2A no puede empezar con el esquema actual.** Se necesita primero otra recuperación autorizada que:

1. Reconozca el estado real original 1–11 y excluya esas once operaciones de ejecución.
2. Selle un manifiesto nuevo solo para las posiciones **12–30**, conservando W14/R1.
3. Corrija la clasificación de privilegios según el **verbo SQL real**, incluyendo ALTER para ALTER TABLE ADD UNIQUE; pruebe el conjunto requerido y restauración antes de reanudar. No reutilice sin revisión el requisito INDEX del manifiesto actual.
4. Instale/verifique el índice de asientos, CHECK, ambas tablas y sus PK/FK/UNIQUE/tipos/defaults/enforcement; compare totales efectivos con el contrato completo derivado de la migración.
5. Confirme datos sin atribución histórica y grants originales, sin borrar marcadores para evitar las guardas.

Una futura R2A de contención/atribución deberá identificar cada escritor capaz de entregar/retirar efectivo, su fondo y mutex; rechazar los caminos ambiguos o integrarlos con evidencia operativa. Debe acreditar mediante rutas/restricciones reales que no hay salidas ajenas sin atribución y definir cómo se representa esa exclusividad física entre sesiones. Solo después podrá proponerse un proveedor de ensayo ligado al PDO y al fondo, con negativos y concurrencia pertinentes. No se inferirá esa garantía del saldo global, del nombre del turno o de un booleano.

**Se detiene R1 con estado parcial preservado**, conforme a la instrucción de parar ante error. No se declara F1c integrado, fondo seguro o habilitación empresarial y no se inicia R2A/R2B/F2/F3.
