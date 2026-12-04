# SGA-ERP-F1B — Restitución prospectiva exacta de unidades

Fecha **2026-12-03**. Autoridad: intervención SGA-ERP-F1B y decisiones internas DEC-03/DEC-04 de [SGA-ERP-DEC-01 v1.0](DECISIONES_PROVISIONALES_PROTOTIPO.md). **Implementación prospectiva preparada y verificada en aislamiento; deshabilitada por defecto, sin esquema instalado ni validación SQL nueva.** No constituye aprobación externa ni habilitación empresarial.

Resultado final: **32 casos F1b / 154 aserciones**, más regresiones seleccionadas **F1a 22/158 y encaminamiento V2 4/30**: **58 casos y 342 aserciones aprobadas, cero fallidas**. Sin conexión SQL, migraciones, seeders, suites generales, operaciones Git o modificaciones de datos/evidencias W01–W12. No se inicia LAB-W13, F1c o H03.

## 1. Diseño entregado y alcance exacto

Se implementa conjuntamente asignación FIFO histórica por detalle y reversión del **valor exacto de la salida**, mediante un contrato nuevo marcado desde la creación. La contención `InventarioService::revertirPorVenta` permanece bloqueada; no se reintrodujo el retorno al lote reciente.

Primera versión: venta nueva completa de **reventa ordinaria `producto_venta`**, no fraccionable, unidades enteras, NIO, sin cita, servicios, participantes o fotografía fraccionable. Puede nacer pagada o emitida; un crédito que ya tenga cobros posteriores/COB queda fuera de la anulación v1. El libro de una pagada debe conciliar exactamente cobros menos vuelto con su total. La creación prospectiva no admite cotización, conversión de borrador o retención; las anulaciones documentales limpias del contrato anterior siguen funcionando.

La clasificación inicial se acota a **inventario 1.1.4 y CMV 5.1**, compatible con la venta de reventa ya acreditada. No se habilitan productos internos 1.1.5 por inferencia, cuyo circuito debe revisarse aparte. Si una venta contiene una partida incompatible, falla completa, sin fallback ni éxito parcial. Artículos archivados/no disponibles o con saldos incompatibles se rechazan.

No se admiten devoluciones parciales, historia sin asignaciones, fraccionables V2, USD, servicios prestados, comisiones pagadas, reconstrucción retrospectiva o reparación de W11. No se implementa desembolso de reembolso. Las políticas siguen siendo internas y provisionales.

## 2. Archivos funcionales modificados

| Archivo | Cambio focalizado |
| --- | --- |
| [VentaController](../app/Http/Controllers/VentaController.php) | `store` reconoce la solicitud explícita `unit_inventory_version=1`, valida su alcance bajo transacción, marca únicamente la venta recién creada y contrasta la contabilidad antes del commit. `anular` despacha documentos marcados a la ruta nueva, después del PIN y guardas existentes, con rama excluyente y commit exterior. |
| [InventarioService](../app/Services/InventarioService.php) | `descontarPorVenta` despacha solo una venta marcada al consumo nuevo. La función pública heredada de restitución mantiene íntegra su contención F1a. |
| [CompraService](../app/Services/CompraService.php) | Tras el ingreso ordinario existente, gancho condicionado a la capacidad/configuración nueva para reventa no fraccionable: verifica valor documental frente al ledger y deriva el promedio del artículo del saldo monetario exacto. No cambia factura, costo landed, etiqueta del lote ni política de asiento. |
| [Venta](../app/Models/Venta.php) | Cast JSON de `unit_return_evidence`, sin añadir versión/evidencia al mass assignment de entrada. |
| [config/salon.php](../config/salon.php) | `unit_inventory.enabled=false`, interno, sin variable `.env` nueva. No cambia puertas H03/H04-B/H06. |

Archivos funcionales nuevos:

- [UnitInventoryAuthorization](../app/Contracts/UnitInventoryAuthorization.php): interfaz de capacidad técnica de ensayo; **sin proveedor SQL registrado/entregado** en esta fase.
- [UnitInventoryGate](../app/Services/UnitInventoryGate.php): exige opt-in estricto, `testing`, transacción activa y proveedor tipado ligado a la conexión; rechaza simultaneidad con captura fraccionable V2. Una bandera sola no habilita.
- [UnitInventoryService](../app/Services/UnitInventoryService.php): creación prospectiva, locks, consumo, cobertura, evidencia, inversión, conciliación de CMV/espejos y auditoría documental.
- [UnitInventoryMath](../app/Support/UnitInventoryMath.php): unidades enteras, centavos y aritmética decimal BCMath; posiciones, costo a seis decimales y reparto acumulativo.
- [UnitStockMovement](../app/Models/UnitStockMovement.php) y [UnitStockAllocation](../app/Models/UnitStockAllocation.php): relaciones explícitas con fuentes; atributos permitidos definidos, sin casts monetarios a float.

No se modificaron `StockLedger`, `ContabilidadService`, PIN, `AnulacionVentaService`, `CapturaConsumoService`, `InventarioFraccionableService` o `PrestacionCompartidaService`. Se reutiliza el emisor contable existente; el nuevo servicio comprueba su resultado, sin cambiar cuentas o líneas para compensar diferencias.

## 3. Migración aditiva preparada; no ejecutada

[2026_12_03_000001_create_unit_inventory_trace.php](../database/migrations/2026_12_03_000001_create_unit_inventory_trace.php) exige MySQL y ausencia de transacción, dependencias presentes y ausencia de instalación parcial. No ejecuta backfill, DML de negocio o seeders.

| Objeto | Columnas/garantías principales |
| --- | --- |
| `sales` | `unit_inventory_version` nullable y `unit_return_evidence` JSON nullable; CHECK de versión. Las ventas anteriores permanecen sin marcador/evidencia; no se adoptan retrospectivamente. |
| `stock_unit_movements` | Un enlace por entrada de kárdex, venta, detalle, artículo, delta entero, valor DECIMAL(15,2), cuenta de inventario congelada e inverso opcional. UNIQUE de entrada ledger, origen por detalle mediante columna generada y movimiento original invertido. |
| `stock_unit_lot_allocations` | Movimiento unitario, venta/detalle/artículo/lote, unidades antes/después, delta entero, valor DECIMAL(15,2), asignación original invertida opcional. UNIQUE movimiento/lote e inverso de asignación. |
| Índices de identidad | Tuplas únicas en detalle, ledger y lote para soportar FK compuestas. Reutiliza el índice único lote/artículo si ya existe; no relaja ni reescribe la representación fraccionable. |

**Ocho FK nuevas**, varias compuestas: movimiento→venta/cuenta/ledger/detalle/original; asignación→movimiento/lote/original. Las identidades compuestas evitan cruzar artículo, venta, detalle y lote. Son 23 columnas de referencia en total: no confundir el recuento de columnas de `KEY_COLUMN_USAGE` con ocho constraints.

Los CHECK exigen unidades no cero, límites de entero y coherencia `después − antes = delta`; originales negativos e inversos positivos, con valor del signo correspondiente o cero. La unicidad durable protege el origen incluso ante dos intentos concurrentes. La cobertura agregada y las sumas monetarias entre filas se validan en el servicio bajo locks; **una FK no demuestra por sí sola esas sumas**.

El puente movimiento→detalle conserva la relación aun si el ledger del esquema parcial no tiene `sale_detail_id`. No requiere instalar H03 para inventar volumen/capacidad ni tocar `stock_ledger_lot_allocations`. El ledger mantiene su referencia de venta; las relaciones históricas de la nueva ruta viven en las tablas nuevas.

`down` rechaza si hay movimientos/asignaciones o ventas versionadas/evidencia. Después de uso, retirar un despliegue implica cerrar capacidad y conservar datos/esquema. DDL MySQL puede confirmar implícitamente: una instalación parcial requiere diagnóstico, no reconstrucción o rollback destructivo automático. Compatibilidad efectiva de FK, CHECK, índices compartidos, permisos y `up/down` en esquema vacío **pendiente de MySQL**.

## 4. Consumo prospectivo

1. El cliente solicita versión 1; el servidor valida capacidad y alcance. No acepta convertir un documento antiguo mediante `draft_id` o mass assignment.
2. El controlador crea la venta y `markNew` exige `wasRecentlyCreated` antes de persistir el marcador. No se generan asignaciones para salidas anteriores.
3. `InventarioService` selecciona la ruta solo por el marcador persistido. El servicio relee y bloquea venta y detalles, usuarios, artículos en orden de ID, lotes FIFO por fecha/id y saldo del ledger.
4. Se valida la **venta completa**: tipos, unidades, disponibilidad artículo/lotes/ledger y promedio coherentes; no se mezcla fotografía V2. Se rechaza una venta que ya tenga consumo o traza, en vez de reconstruirla.
5. Por cada detalle se agrega una salida del ledger, un movimiento unitario y asignaciones FIFO con estados antes/después y participaciones monetarias. Varias líneas del mismo artículo tienen fuentes independientes y estados sucesivos coherentes.
6. El emisor contable vigente reconoce el CMV. Antes de confirmar una venta marcada, `verifyAppliedAccounting` contrasta la cobertura y el vector de CMV contra las fuentes exactas. Una discrepancia de centavos provoca rechazo/rollback; no se tolera ni se ajusta.

El precio, descuento, impuesto y etiquetado de adquisición no se recalculan en esta ruta. La participación monetaria asignada a un lote expresa **valoración de salida**, no su costo histórico de compra.

## 5. Restitución física, supervisión y evidencia

`VentaController::anular` conserva validación del motivo, PIN real de supervisor, rechazo de segunda anulación, comisión pagada y restricciones de agenda. La rama prospectiva es anterior a la selección V2/legado y no vuelve a ellas si algo falla.

La ruta nueva exige transacción activa y relee estado aplicado/versión/NIO, detalles completos, pagos y actores. El supervisor es el resuelto por el PIN del controlador, no un ID tomado de la petición; el servicio vuelve a comprobar rol/actividad. Los llamadores internos deben respetar ese contrato de autorización; no se expone un endpoint alternativo al servicio.

Petición de recepción: `unit_return_version=1`, `inventory_intent=devolucion_completa`, referencia, descripción concreta, fecha no futura y confirmación obligatoria. PIN, declaración y prueba persistida son conceptos distintos. Se prohíben campos de selección de origen/importe como `original_movement_ids`, `original_allocation_ids`, `lote_id`, `cost` y `amount`; el servidor obtiene fuentes, lotes y valores.

Antes de escribir se verifica:

- Un origen por detalle y cobertura exacta de todos los movimientos originales de esa venta; sin fuentes adicionales o inversas previas.
- Cantidad/valor del puente iguales al ledger original, detalle/artículo coherentes y suma de asignaciones exacta.
- Lotes de origen existentes, estados enteros válidos, sin duplicados o asignaciones ya invertidas.
- Cuenta de inventario congelada y CMV original 5.1/1.1.4 conciliados por centavos; originales reconocibles, equilibrados y NIO.
- Límites de stock/valor posteriores y recepción acumulada no superior a la cantidad acreditada del lote.

Se agregan movimientos/asignaciones inversos vinculados y se reponen **los lotes originales**, nunca el reciente por sustitución. El emisor `reversarVenta` crea sus espejos; el servicio exige que sus cuentas, monedas, debe/haber y referencias correspondan exactamente a los originales. Actualiza comisiones pendientes según el camino existente, estado/auditoría y evidencia JSON versionada con fuentes/inversos/asientos resueltos por servidor.

Todo permanece en la transacción exterior; el controlador es dueño del commit/rollback. La evidencia no queda confirmada si ocurre un fallo. No se editan fuentes, asientos originales o pagos. El JSON declara `refund_disbursed=false`: la reversa de Caja no demuestra entrega efectiva y no se crea otro asiento/libro de reembolso. F1c sigue fuera del alcance.

## 6. Valoración exacta y redondeo

Los cálculos nuevos usan valores decimales originales sin acceder a casts float. Unidades máximas 2.147.483.647; importes limitados a DECIMAL(15,2), con sumas acotadas; promedio/costo informativo a seis decimales. El costo de salida reproduce el contrato matemático vigente: promedio del saldo previo redondeado a seis y producto redondeado a centavos. `StockLedger::registrar` permanece sin cambios para los demás escritores; no se promete igualdad bit a bit con todos los extremos IEEE históricos.

El reparto se calcula por proporción **acumulada** de unidades en orden FIFO, redondeando a centavos y restando el acumulado anterior. Garantiza suma exacta y residuo determinista. Al retornar se invierte el `valor` original y el `value_delta` de cada asignación, sin multiplicar cantidad por promedio actual o reconstruir el importe desde el costo de seis decimales.

Para el fixture nuevo equivalente a W11:

| Etapa | Unidades | Valor kárdex | Promedio |
| --- | ---: | ---: | ---: |
| Compra 5 × 20 | 5 | 100,00 | 20,000000 |
| Venta de 2, CMV 40 | 3 | 60,00 | 20,000000 |
| Compra 5 × 50 | 8 | 310,00 | 38,750000 |
| Restitución exacta de 2 al origen | **10** | **350,00** | **35,000000** |

Lotes finales 5/5; entrada de retorno C$40; inverso CMV C$40; diferencia kárdex/mayor **simulado** cero. No es resultado SQL nuevo ni modificación del fixture W11.

La compra posterior usa su escritor actual y conserva su valor documental; con capacidad nueva, el gancho comprueba ese valor frente a la entrada y sincroniza el promedio del artículo desde el ledger. Si costo unitario redondeado y valor documental no concilian, rechaza dentro de la transacción de compra. No compensa diferencias. También se rechaza cantidad final cero con residuo monetario, valor negativo o desbordamiento: esas situaciones requieren diagnóstico, no una cuenta puente.

## 7. Concurrencia y compatibilidad

Venta bloqueada y artículos en orden estable serializan retornos; FIFO y fuentes/asignaciones se leen actualmente bajo locks. Compra utiliza los mutex de artículo existentes; una restitución no necesita bloquear otra venta para reconstruir su historia. Dos anulaciones de la misma venta se serializan por cabecera y por unicidad del inverso. Ante commit incierto se consulta/reintenta la misma venta; un estado ya anulado se rechaza, sin otro efecto. No se introdujeron reintentos comerciales automáticos ni idempotencia universal.

La revisión estática conserva el protocolo de usuarios/venta/artículos/lotes y catálogo compartido; **no demuestra ausencia de deadlocks**. Deben medirse ambos órdenes compra/anulación, dos anulaciones y documentos distintos que compartan artículo/lotes, con procesos/PDO independientes. El orden real incluye los locks previos del controlador y las transacciones anidadas del emisor contable existente.

F1a permanece en su entrada pública, incluso si hay capacidad unitaria. Una venta sin marcador o sin asignaciones no entra a la nueva ruta. V2 fraccionable mantiene servicios, tablas, CHECK y puertas intactos; una capacidad unitaria no activa H03/H04-B/H06. Con captura V2 activa, la nueva puerta rechaza en vez de mezclar representaciones. Cerrar la puerta de unidades para un documento marcado tampoco lo desvía al legado.

## 8. Pruebas aisladas ejecutadas y límites

PHP 8.3.30 con `-n`, solo extensión adicional `mbstring`; [bootstrap aislado](../tests/Support/h04-f1a-bootstrap.php) exige cero drivers PDO y no carga `.env`, bootstrap empresarial o TestCase histórico. Ninguna sentencia se envía a un servidor.

| Archivo seleccionado / evidencia JUnit | Casos | Aserciones | Fallos finales |
| --- | ---: | ---: | ---: |
| [UnitInventoryTest](../tests/Isolated/H04F1b/UnitInventoryTest.php) / [resultado](h04-f1b/isolated-result.xml) | 32 | 154 | 0 |
| [F1a legado](../tests/Isolated/H04F1a/H04LegacyContainmentTest.php) / [regresión](h04-f1b/f1a-legacy-regression.xml) | 22 | 158 | 0 |
| [F1a encaminamiento V2](../tests/Isolated/H04F1a/H04V2RoutingContainmentTest.php) / [regresión](h04-f1b/f1a-v2-routing-regression.xml) | 4 | 30 | 0 |
| **Total reejecutado en esta fase** | **58** | **342** | **0** |

Comando base, tres procesos separados, cambiando únicamente archivo y ruta JUnit:

```powershell
& 'E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/php.exe' -n -d extension_dir=E:/laragon/bin/php/php-8.3.30-Win32-vs16-x64/ext -d extension=mbstring vendor/phpunit/phpunit/phpunit --no-configuration --do-not-cache-result --colors=never --bootstrap tests/Support/h04-f1a-bootstrap.php --log-junit docs/h04-f1b/isolated-result.xml tests/Isolated/H04F1b/UnitInventoryTest.php
```

Cobertura nueva: W11 equivalente, lote único, varios lotes y líneas del mismo artículo, reparto de centavos distinto del costo etiquetado, promedio periódico/compra posterior, repetición, fuentes/cantidades/valores/CMV contradictorios, origen ausente, recepción incompleta, intento de elegir lote, libro de pagos ausente, comisión pagada, creación fuera de contrato, puerta cerrada/capacidad ausente, F1a y rollback conjunto.

Se ejecutan controlador real de anulación con PIN real sintético, `InventarioService` y servicio nuevo, modelos Eloquent, validadores, matemática y el método físico `CompraService::ingresarStock` con su gancho. **La conexión/persistencia/locks son un doble en memoria**, [UnitInventoryMemory](../tests/Support/UnitInventoryMemory.php). El emisor de espejos y las proyecciones de compra/ingreso/CMV/libro son simulados explícitamente. No se ejercitó `registrarFactura` completo, el `store` comercial completo nuevo, `AccountIntegrityService` con SQL, generación contable real nueva o kernel HTTP.

Dos excepciones centinela del arnés se lanzan tras líneas contables y tras actualizar documento/evidencia. El escritor simulado observa inventario, asignaciones y asientos nuevos; el rollback exterior restaura todas las filas y nivel cero. **No demuestra invisibilidad entre dos PDO ni rollback InnoDB**: serán regresiones SQL. Las simulaciones de UNIQUE y lectura estática de la migración tampoco acreditan constraints instalados.

Durante preparación hubo fallos del arnés: atributos originales del modelo de línea no sincronizados, macro Request::validate no registrada y diferencias de tipo del almacenamiento simulado frente a DECIMAL. Se corrigieron sin cambiar expectativas monetarias. Los modelos nuevos pasaron a atributos permitidos explícitos para evitar introspección implícita de esquema. Se conservan [diagnóstico inicial](h04-f1b/initial-failure.xml) y [resultado intermedio](h04-f1b/intermediate-result.xml); no se suman sus aserciones al resultado final. Los 14 PHP nuevos/modificados pasaron `php -n -l`.

## 9. Preservación y riesgo histórico

[Comprobación de preservación](h04-f1b/preservation.json): **108 archivos anteriores/funcionales protegidos idénticos por hash**, incluidos informes y artefactos W01–W12, documentos canónicos y siete fuentes de contabilidad/guardas/PIN no intervenidas. Las cinco fuentes modificadas de la sección 2 son cambios deliberados de F1b y no se presentan como idénticas. No se abrieron bases ni se compararon filas SQL en esta fase.

W11 conserva C$387,50/C$350/diferencia C$37,50 y su invariante fallido. No hay backfill, recepción retroactiva o corrección de reversas ya ejecutadas. W12 conserva su evidencia de F1a. Sus launchers con hashes anteriores no se modifican para aceptar código nuevo: una validación posterior tendrá manifiesto/arnés/evidencia nuevos.

## 10. Habilitación de laboratorio propuesta; no ejecutada

1. Autorizar una intervención independiente de instalación/validación, con fixtures nuevos. Inventariar esquema actual; revisar precisiones, FK, CHECK, índices compartidos y ausencia de instalación parcial. No lanzar todas las migraciones.
2. Aplicar únicamente el DDL F1b revisado con provisionador limitado y permisos aditivos necesarios sobre las tablas afectadas; runner sin DDL/globales. El laboratorio requerirá dos tablas nuevas y dos columnas de venta más índices/constraints. No necesita habilitar representación fraccionable.
3. Implementar y revisar un proveedor de `UnitInventoryAuthorization` para **ensayo**, ligado al PDO efectivo: `127.0.0.1:3317/salon_lab_core`, UUID/datadir/version/binario/configuración del manifiesto, grants efectivos exactos, cuenta runtime, única conexión, reconexión prohibida y esquema/constraints instalados. Verificar identidad real, nunca falsear `salon_erp_test`/usuario histórico. No existe ese proveedor SQL en esta entrega.
4. Tras autorización específica de corrida, vincular esa capacidad y opt-in solamente en la aplicación mínima del laboratorio para obtener evidencia SQL. No modificar `.env`, config empresarial o puertas H03/H04-B/H06. Una capacidad de ensayo no habilita negocio; fuera de `testing` la puerta rechaza.
5. Mantener deshabilitado el escritor de uso normal hasta obtener evidencia SQL positiva de valoración, constraints y rollback. Cerrar capacidad si falla cualquier invariante y conservar evidencia; no relajar validadores ni añadir ajustes para continuar.

Esta secuencia requiere una autorización posterior; no se ejecutó ningún paso SQL ni se registró un proveedor o activación.

## 11. Regresiones SQL indispensables y cierre

Sobre instancia independiente verificada y datos exclusivamente nuevos: compra real→venta real marcada→segunda compra→recepción completa; exigir 10/C$350/35 y lotes 5/5, kárdex/mayor por fuentes, CMV inverso C$40 y originales/pagos intactos. Incluir lote único, varios lotes/costos, varias líneas, ceros y límites representables, reparto de residuos, compra posterior y rechazo de residuo no representable.

Comprobar FK/CHECK/UNIQUE efectivos con negativos representables; recibo físico y PIN independientes; cero éxito parcial para mezclas o datos faltantes; dos anulaciones, ambos órdenes compra/anulación y commit incierto; fallo posterior a inventario, líneas contables y evidencia con escritor/observador reales. Verificar creación comercial completa y contabilidad real antes del commit, roles/PIN y permisos de aplicación. No afirmar cobertura HTTP sin kernel/middleware correspondientes.

**Estado final F1b:** implementación prospectiva verificable en aislamiento entregada, contención F1a conservada y nueva capacidad cerrada. Esquema, concurrencia, exactitud integrada MySQL y habilitación empresarial permanecen pendientes. No se inicia otra fase.
