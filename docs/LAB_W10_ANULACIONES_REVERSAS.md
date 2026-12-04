# LAB-W10 — Anulaciones de ventas y reversas documentadas H04

**Completado: 113 aserciones aprobadas, cero fallidas en la integración SQL.** Se anuló una retención sin efectos y una venta aplicada de producto no fraccionable, con restitución sintética declarada, PIN real y reversas exactas. El rollback posterior a stock, kárdex y asientos restauró el estado previo. Esta entrega no implementa, habilita ni valida H04-B/V2.

Evidencia: [arranque existente](lab-w10/start.json), [preflight](lab-w10/preflight.json), [DDL](lab-w10/schema.json), [fixtures/declaraciones](lab-w10/prepared.json), [resultado y snapshots](lab-w10/result.json). SHA-256 del resultado: `881A77E414136FA5D2638DFF711361FFE95447CC40F771A41129F2012E381965`.

## 1. Identidad, incidencia de arranque y aislamiento

| Comprobación | Valor efectivo |
| --- | --- |
| Instancia | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID actuales / listener | Monitor 11684, hijo 7736; único listener `127.0.0.1:3317` |
| Esquema | Inicio 39 tablas InnoDB / 59 FK; final 40 tablas / 61 FK |
| Conexiones del ensayo | Escritor 14; observador restringido 15, PDO independientes |

El primer preflight se detuvo **antes de SQL** porque los PID históricos 12736/12468 ya no identificaban un servidor activo. La inspección de procesos/listener confirmó ausencia de mysqld y puerto 3317 libre. Se verificaron binario, hash de configuración y UUID de disco; [w10-start-existing.ps1](../tests/LabWindows/w10-start-existing.ps1) reprodujo únicamente el segmento manual de arranque W01 sobre el datadir existente. No inicializó datos, recreó cuentas ni ejecutó provision.ps1/finish-provision. Actualizó los punteros PID operativos del laboratorio y conservó los informes anteriores con sus PID históricos. Arranque registrado: `2026-12-03T23:07:29Z`.

Después pasó el preflight completo: rutas sin redirección, procesos/argumentos/parentesco, listener e identidad SQL, usuario, esquema, motor, SQL mode estricto y grants exactos. El snapshot coincidió íntegramente con W09; no se restauró ni reconstruyó nada. Runtime mantiene SELECT/INSERT/UPDATE/DELETE del esquema; observador solo SELECT, ambos sin DDL ni privilegios globales efectivos. Laravel usa solo `lab`, PDO fijo, reconexión prohibida y rechazo probado de destino alternativo.

No se accedió a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`, ni se cargaron .env, bootstrap empresarial o TestCase. No se inició Laragon u otro servidor. Secretos DPAPI por stdin privado; administrador separado de preparación/runner.

## 2. Caminos H04 realmente utilizados

Se inspeccionaron [H04-A](H04_A_ANULACIONES_SIN_EFECTOS.md), [H04-B](H04_B_REVERSIBILIDAD.md), VentaController::anular, AutorizaPinSupervisor, InventarioService::bloquearEfectosVenta/revertirPorVenta, lotes/StockLedger, LibroPagosService y ContabilidadService::reversarVenta. La sección 13 de H04-B documenta una implementación V2 previa en otro alcance; W10 no la modificó ni activó. Las puertas H03/H06 siguen cerradas y no se añadió annulment_evidence al esquema parcial.

| Modalidad | Tratamiento en W10 |
| --- | --- |
| A. Retenida sin efectos | Caso positivo mediante VentaController::anular: cambio documental/auditoría y limpieza de payload, sin compensaciones |
| B. Producto no fraccionable con devolución | Caso heredado positivo, dos unidades declaradas restituidas solo en el fixture sintético |
| C. Sin restitución física | No ejecutada: no hay selector autorizado de esa modalidad en el camino heredado con V2 inactivo |
| D. Servicio efectivamente prestado | No ejecutado; no se interpreta una anulación como autorización para devolver materiales consumidos |
| E. Fraccionable V2 | No ejecutado ni habilitado; el retorno heredado no representa su contrato de asignaciones/continuidad |

H04-A contrasta cantidades con salidas originales documentadas y bloquea repeticiones. El retorno heredado conserva dos límites: **devuelve al lote más reciente y valora al promedio vigente**. No existe en este esquema un vínculo de asignación histórica que pruebe el lote físico consumido. Se eligió un lote único y costo constante C$20: el valor devuelto coincide numéricamente con el original, sin demostrar reversibilidad histórica con varios lotes/costos cambiantes.

## 3. DDL mínimo y autorización del supervisor

[w10-schema.sql](../tests/LabWindows/w10-schema.sql), SHA-256 `827e0a93c593eebbf1cc2f34e450ca65839c8ac8bc56f485167f921cea37ce36`, añadió únicamente:

- `users.pin_seguridad VARCHAR(255) NULL`. Los usuarios previos conservaron NULL; sus columnas originales permanecieron idénticas.
- `comisiones_generadas`, con campos/precisiones, enum, FK a users/sales y trazabilidad nullable de nómina de las declaraciones pertinentes. Es dependencia obligatoria de las consultas de guardia del controlador; **permanece vacía**, sin originar comisiones ni incorporar dependencias H06.

El administrador otorgó/revocó ALTER temporal exclusivamente sobre `salon_lab_core.users` al provisionador; este ejecutó el DDL y se verificaron sus grants originales después. No hubo privilegios globales nuevos, migraciones, seeders, DROP/TRUNCATE, relajación de constraints o modificación de otras tablas existentes. El administrador no llegó al runner.

Se ejecutó **AutorizaPinSupervisor real**, sin sobrescribir su método. Actor/supervisor nuevo 10001, rol alvaro; cajero nuevo 10002, recepcion. El PIN de seis dígitos se generó aleatoriamente dentro del proceso, usando bcrypt real con su default de 12 rondas. Solo su hash temporal se escribió en el usuario nuevo. Hash y RateLimiter de Laravel fueron reales; el limitador utilizó una caché ArrayStore aislada.

PIN y hash no se escribieron en scripts, argumentos, logs o evidencia. Los snapshots proyectan users a id/role/is_active para excluir credenciales; por separado se comprobó que todos los usuarios previos conservaran PIN NULL. Al terminar se limpió el hash del usuario nuevo y se verificó SQL que **todos los PIN quedaban NULL**. El arnés también dispone de limpieza en finally. El log de autorización identifica actor/supervisor y sucede antes de la transacción: no se usa como prueba de commit.

Esto prueba la identidad/PIN en la llamada directa, no middleware, rutas, CSRF, permisos HTTP completos, bloqueo distribuido o resistencia a intentos de PIN.

## 4. Fixtures exclusivos W10

Corrida `LAB-W10-0001`, proveedor nuevo 7, dos cajas nuevas. Reloj de dominio: `31/12/2026 17:00:00`, America/Managua. CompraService real ingresó cinco unidades a C$20 por artículo, inicialmente vacío y creado por InventarioController. VentaController::store real preparó dos unidades a C$100, descuento C$20, neto C$180 en NIO.

| Caso | Artículo / compra-CxP | Venta y estado preparado | Stock antes de anular |
| --- | --- | --- | --- |
| Retenida | 17 / 20 | 9, pendiente_aprobacion, cajero 10002 | 5 |
| Restitución aplicada | 18 / 21 | 10, pagada, actor 10001 | 3 |
| Rollback | 19 / 22 | 11, pagada, actor 10001 | 3 |

Los casos aplicada/rollback incluyen `physical_return_fixture`: referencia propia, unidades 2, declaración expresa de restitución **solo sintética**, sin atribuir identidad histórica de lote ni activar H04-B. No son evidencia empresarial de recepción física. El motivo de anulación identifica la declaración; no se simuló un protocolo de evidencia V2 que el camino heredado no ejecuta.

La retención creó seis notificaciones internas nuevas 3–8, vinculadas exclusivamente a venta 9, por el broadcast real a supervisores sintéticos activos (incluye usuarios de labs anteriores). No modificó sus usuarios ni notificaciones anteriores 1–2. VentaController::anular conserva esas seis alertas sin marcarlas leídas; se documenta ese comportamiento y no se afirma saneamiento de la cola de interfaz.

## 5. Escenario A: retención sin efectos

Venta **9** pasó de pendiente_aprobacion a **anulada**, con motivo, anulada_por 10001, anulada_at y payload_aprobacion NULL. Cabecera comercial y detalle quedaron conservados. La respuesta fue redirect 302 con éxito: «anulada sin movimientos de devolución».

Artículo 17 mantuvo cinco unidades, lote y kárdex de compra originales. No existía pago ejecutado: el payload de C$180 era una propuesta, no un cobro. No se crearon devolución, entrada ficticia, asiento original inexistente o reversa. Las otras 39 tablas permanecieron idénticas al snapshot anterior. Nivel transaccional final cero.

## 6. Escenario B: aplicada con restitución sintética

Venta **10** se conserva como **anulada**, con los mismos bruto 200, descuento 20, neto 180, detalle y pago histórico **7**. Actor autenticado y único candidato PIN: 10001. El motivo/auditoría son los únicos cambios autorizados en su cabecera; los asientos originales siguen intactos y contabilizados.

| Movimiento del artículo 18 | Kárdex | Cantidad / valor | Saldo |
| --- | --- | --- | --- |
| Compra 21 | 33 | +5 / +100 | 5 / 100 |
| Venta 10 | 34 | −2 / −40 | 3 / 60 |
| Reversión venta 10 | 37 | +2 / +40 | 5 / 100 |

El lote **21** pasó de disponible 3 a 5, conservando entrada 5, costo C$20 y enlace a línea de compra. No se creó un lote nuevo. Es el único y, por ello, el más reciente: esto acredita el destino observado, **no una asignación histórica reconstruida**. El costo promedio quedó C$20.000000, volumen abierto cero y precio C$100. Las dos filas de kárdex originales no se editaron; la nueva referencia al documento es venta 10, origen reversion_venta.

| Asiento | Debe | Haber |
| --- | --- | --- |
| 57 / ING-00010 original | Caja 1.1.1: 180; descuento 4.5: 20 | Productos 4.4: 200 |
| 62 / REV-ING-00010 | Productos 4.4: 200 | Caja 1.1.1: 180; descuento 4.5: 20 |
| 58 / CMV-00010 original | Costo 5.1: 40 | Inventario 1.1.4: 40 |
| 63 / REV-CMV-00010 | Inventario 1.1.4: 40 | Costo 5.1: 40 |

Se comprobó inversión exacta debe/haber por cuenta contra las líneas originales y cuadre en centavos; el emisor ejecutó AccountIntegrityService/validarCuadre reales con referencia al asiento fuente. Ambas reversas conservan modulo_origen `ventas`, tal como implementa el emisor, incluso la reversa de CMV.

**Tratamiento económico observado:** pagos permanece idéntico, sin borrar el cobro ni crear una fila de reembolso. Para NIO, la devolución se representa contablemente en el HABER de caja por 180 del REV-ING. No se probó entrega física de dinero, recibo de reembolso, disponibilidad de fondos o una nueva operación de LibroPagosService. USD/divisas quedaron fuera del caso.

## 7. Negativos y casos no ejecutados

| Caso | Resultado SQL/controlador |
| --- | --- |
| Falta de PIN | ValidationException real del trait, antes de abrir transacción; sin cambios |
| Segunda anulación de retenida 9 | Rechazo de dominio «ya está anulada», sin compensaciones |
| Segunda anulación de aplicada 10 | Mismo rechazo, snapshot completo idéntico, sin duplicar stock/pago/asientos |
| Reversa sin originales sobre la retención limpia | ContabilidadService::reversarVenta real devolvió **0**, no rechazó; no creó asientos ni otras filas y terminó en nivel cero |

No se interpreta el retorno 0 como protección universal de una venta aplicada con contabilidad ausente. El controlador llama al emisor solo si encuentra originales; no se fabricó una aplicada corrupta borrando asientos, cambiando estados arbitrarios o construyendo una reversa inválida para presentar un falso caso positivo.

El impedimento por comisión pagada está implementado y se inspeccionó, pero **no se ejecutó su rama positiva**: necesitaría un origen legítimo de comisión y nómina pagada. La tabla técnica vacía solo permite ejercer las consultas normales del caso sin estilista. No se marcó manualmente una comisión como pagada ni se amplió W10 hacia comisiones/nómina. Ese negativo queda pendiente, no aprobado.

## 8. Rollback posterior a efectos reales

Para venta **11**, el arnés lanzó un centinela en el evento real TransactionCommitting, solo en la conexión escritora y nivel exterior 1, después de completar efectos/validaciones. El escritor observó estado anulada y auditoría, artículo 19 con cinco unidades, lote 22 disponible 5, nueva entrada de kárdex **38** por +2/+40 y saldo 100, más **64 / REV-ING-00011** y **65 / REV-CMV-00011**, con sus cinco líneas espejo completas. Los pagos originales seguían intactos.

El observador 15 veía todavía exactamente el estado anterior. La excepción centinela fue capturada por el controlador, que ejecutó rollback y devolvió redirect 302 con error de sesión; **no fue una respuesta HTTP 500**. No se modificó el servicio para insertar ese fallo ni se introdujeron commits adicionales o transacción exterior PHPUnit.

Después coincidieron exactamente las **40 proyecciones de tabla sin secretos**, tanto escritor como observador: venta 11 pagada con su contenido original, stock/lote 3, kárdex original y asientos originales intactos; sin entrada 38 o reversas 64/65 persistidas. Nivel Laravel cero y ambos PDO fuera de transacción. Los huecos AUTO_INCREMENT no son filas huérfanas. El PIN, constante durante cada caso, se limpió por separado al cierre y no forma parte de los snapshots exportados.

## 9. Preservación, archivos y límites

Se conservaron todas las filas W01–W09 por PK/columnas y **43 hashes** de sus JSON e informes. La columna nueva de PIN quedó NULL en todos los usuarios anteriores y al cierre también en los nuevos. Durante la integración, las 34 tablas ajenas a ventas/stock/kárdex/asientos coincidieron con la preparación; no cambiaron compras, CxP, catálogo, pagos o notificaciones. Solo persistieron dos anulaciones documentales, una entrada de retorno y dos reversas del caso aplicado.

La incidencia operativa fue el servidor detenido, resuelta mediante arranque manual verificado, sin restaurar datos ni reducir guardas. No hubo fallos inesperados en los ensayos; PIN ausente, repetición y centinela son resultados previstos, con cero aserciones fallidas. No se modificó código funcional para obtener resultados positivos.

Archivos nuevos: `tests/LabWindows/W10Support.php`, `bootstrap-w10.php`, `w10-start-existing.ps1`, `w10-preflight.php/.ps1`, `w10-schema.php/.ps1/.sql`, `w10-prepare.php/.ps1`, `w10-integration.php`, `run-w10.ps1`; este informe y cinco JSON en `docs/lab-w10/`. Solo se administraron además los archivos/datos propios del laboratorio. Se verificó sintaxis de seis PHP/cinco PowerShell, JSON, hashes y conteo de aserciones; evidencia sin PIN ni hash bcrypt. Sin suites generales u operaciones Git de escritura. Los launchers rechazan repetir la corrida; no debe vaciarse o reutilizarse para reproducirla.

Límites: llamadas directas con Laravel/MySQL reales, sin kernel HTTP o interfaz; un producto, un lote, NIO, costo constante, sin cita/estilista. No se acredita devolución histórica exacta de lote o costo cuando cambia el promedio; tampoco se ensayaron comisiones pagadas, una aplicada inconsistente sin originales, varias partidas, concurrencia de anulación, sin restitución, servicios prestados o fraccionables V2. AC-05 sigue pendiente. La declaración física sintética no acredita recepción empresarial y el asiento de caja no acredita por sí mismo entrega de efectivo.

Próximo ensayo focalizado recomendable, sujeto a alcance separado: caracterizar una devolución heredada tras un ingreso posterior de costo distinto, comparando retorno al lote reciente/promedio vigente con el costo original, sin corregir FIFO o implementar identidad histórica para hacerla pasar. LAB-W10 se detiene aquí, sin activar H03/H06 u otros módulos ni declarar habilitación empresarial.
