# H04-R — Diseño de corrección de reversibilidad y valoración

Fecha: 03/12/2026. **Estado: diagnóstico y propuesta; sin implementación ni habilitación.** Se inspeccionaron archivos y evidencias locales. No se ejecutaron SQL, conexiones, bootstrap de Laravel, pruebas, migraciones, operaciones Git de escritura ni modificaciones funcionales. El único entregable nuevo es este documento.

## 1. Resumen ejecutivo

[LAB-W11](LAB_W11_VALORACION_REVERSION_H04.md) confirmó una divergencia de **C$37,50**: el retorno heredado incorpora C$77,50 al kárdex, mientras la reversa del costo original incorpora C$40 al mayor. Cada asiento cuadra, pero los subsistemas dejan de conciliar. Además, las dos unidades vuelven al lote posterior, sin vínculo con el lote consumido.

La recomendación es **contener primero el camino sin evidencia suficiente y diseñar conjuntamente inversión del valor histórico y asignación física histórica para operaciones nuevas**. Cambiar únicamente el costo del retorno no resuelve FIFO; activar V2 no es una solución directa para el producto no fraccionable de W11. No se propone un asiento de compensación.

H04-B sí tiene una implementación V2 que invierte importes originales y asignaciones; está condicionada por H03, representación fraccionable y puertas de pruebas específicas. Esos mecanismos aportan principios reutilizables, pero no autorización de despliegue ni cobertura del caso heredado. Los registros W11 ya confirmados y sus evidencias deben permanecer intactos.

## 2. Base de evidencia y alcance de las conclusiones

Fuentes principales: [AGENTS.md](../AGENTS.md), [H04-A](H04_A_ANULACIONES_SIN_EFECTOS.md), [H04-B, sección 13](H04_B_REVERSIBILIDAD.md#13-implementación-h04-b-tras-aprobar-la-constatación-retrospectiva), [H03-B1](H03_B1_ESQUEMA_ADITIVO.md), [H03-B2](H03_B2_IMPLEMENTACION.md), [H06-P1](H06_P1_IMPLEMENTACION_AISLADA.md), [W10](LAB_W10_ANULACIONES_REVERSAS.md) y [W11](LAB_W11_VALORACION_REVERSION_H04.md).

W11 conserva venta 12, artículo 20, compras 23/24, lotes 23/24, movimientos 39–42 y asientos 66–71. Resultado publicado: **88 comprobaciones aprobadas y un invariante económico fallido**. No se reinterpretan como 89 comprobaciones financieras satisfactorias.

Se comprobaron por lectura de archivos los SHA-256 de las dos evidencias siguientes:

- [Resultado W11](lab-w11/result.json): `371FCD4134B853F86DC0F13FE6E05E7D1A01FB87A8FBFD5266A8D8A885948057`.
- [Expectativas previas W11](lab-w11/expectations.json): `88BCEA0563DE4DB69E337B5A205A48FD3EED8B8E0ABE1290B7A58AC17AB3F80B`.

La identidad MySQL y la conservación de filas se toman de W11, que las verificó durante su ejecución. **Esta intervención no realizó un preflight SQL nuevo ni certifica el estado actual de un servidor.** Tampoco se leyó `.env` ni configuración empresarial de ejecución. Las conclusiones sobre puertas se refieren al código inspeccionado y a la modalidad documentada en W11.

## 3. Ruta funcional y causa raíz confirmada

| Punto de código actual | Comportamiento relevante |
| --- | --- |
| [VentaController::anular](../app/Http/Controllers/VentaController.php), desde línea 752 | Valida motivo y PIN de supervisor; abre la transacción exterior; bloquea venta y efectos; rechaza una segunda anulación y comisiones pagadas. Distingue documentos sin efectos y, si la captura V2 está activa, prepara evidencia. |
| Mismo controlador, líneas 808–852 | Con evidencia utiliza restitución V2 o conserva inventario si la intención es `sin_restitucion`. Sin evidencia llama a `InventarioService::revertirPorVenta`. Después invierte asientos originales cuando existen. Las ramas son excluyentes. |
| [InventarioService::consumirLotesFIFO](../app/Services/InventarioService.php), línea 410 | Consume lotes en orden fecha/id con bloqueo, pero el camino heredado no persiste la asignación de cada salida a cada lote. Aquí se pierde la trazabilidad física recuperable posteriormente. |
| `InventarioService::revertirPorVenta`, línea 533 | Comprueba cantidades/volúmenes originales contra la demanda de detalles y rechaza una devolución previa. No vincula el retorno con el valor histórico ni con asignaciones de lotes inexistentes. Rechaza artículos de representación V2 en esta ruta heredada. |
| `InventarioService::revertirProductoFisico`, línea 605; `devolverUnidadesALoteReciente`, línea 693 | Incrementa cantidad agregada y disponible del lote más reciente. No identifica el lote histórico consumido. |
| `InventarioService::registrarLedger`, línea 334 | Pasa costo unitario `null` a `StockLedger::registrar`; la restitución se trata como una entrada valorada por el saldo vigente. |
| [StockLedger::registrar](../app/Models/StockLedger.php), línea 103 | Sin costo explícito, obtiene promedio del saldo previo. Redondea costo a seis decimales, valor a dos, y agrega un nuevo saldo. No recibe un vínculo de inversión del movimiento original. |
| [ContabilidadService::reversarVenta](../app/Services/ContabilidadService.php), línea 765 | Agrega asientos espejo de originales, intercambiando debe/haber; conserva el costo histórico. Valida integridad y cuadre, no la igualdad externa con el nuevo valor de kárdex. |

El costo original **no desaparece del sistema**: sigue en `stock_ledger_entries.valor` de la salida y en el CMV original. Se pierde su vínculo operativo al valorar el retorno; la información de asignación a lotes, en cambio, no se registra en el consumo heredado. Son dos problemas distintos.

En el camino aplicado sin asientos originales, el controlador actual omite `reversarVenta`; el servicio aislado puede devolver cero. No debe interpretarse ese comportamiento como acreditación de una restitución conciliada. El diseño exige evidencia contable original suficiente o rechazo explícito para ese caso.

### Reproducción matemática inmutable

| Paso | Cantidad | Valor kárdex | Mayor atribuible de inventario |
| --- | --- | --- | --- |
| Compra 5 × 20 | 5 | 100,00 | 100,00 |
| Venta de 2; costo histórico 40 | 3 | 60,00 | 60,00 |
| Compra 5 × 50 | 8 | 310,00 | 310,00 |
| Anulación heredada: retorno 2 × 38,75 | 10 | **387,50** | **350,00** |

Promedio previo: 310 / 8 = 38,750000. Diferencia: 77,50 − 40,00 = **37,50**; no es redondeo. Lotes finales observados: 3 unidades en el primero y 7 en el posterior. La suma auxiliar de disponibles por costo etiquetado es C$410; no se la convierte por inferencia en la valoración oficial bajo promedio móvil.

**Confirmado:** valoración monetaria incompatible y devolución al lote reciente. **No demostrado:** que todos los casos multilot divergieran por el mismo importe; que toda modalidad V2 esté habilitada o sea correcta; que existiera reembolso efectivo; que los saldos actuales permitan reconstruir identidades históricas; ausencia universal de deadlocks. Estos puntos no se deducen del ensayo.

## 4. Estado real de H04-B/V2 y sus dependencias

Las secciones iniciales de H04-B conservan diseños anteriores con la expresión «no implementado». Su encabezado y sección 13 documentan la implementación posterior, con alcance exclusivo de pruebas. Debe leerse esa evolución sin confundir existencia de código con habilitación empresarial.

| Componente | Implementado en fuente | Condición y límite |
| --- | --- | --- |
| [CapturaConsumoService](../app/Services/CapturaConsumoService.php) | Fotografía versionada de producto/composición y consumos reales; referencia de composición, cantidades, unidad y capacidad | `activa()` exige `testing`, `salon.inventory_fractional_v2=true`, configuración de conexión `mysql` con esquema `salon_erp_test` y usuario `salon_erp_tester`. Predeterminado de la bandera: falso. Una fotografía nueva no reconstruye una ejecución antigua. |
| [AnulacionVentaService](../app/Services/AnulacionVentaService.php) | Evidencia versionada, intención explícita, actor/supervisor, referencia/fecha/confirmación física y vínculos a originales; declaraciones de prestación para citas | Para ventas aplicadas exige fotografías V2; rechaza historia ambigua. El PIN autoriza la solicitud, no prueba recepción física ni commit. |
| [InventarioFraccionableService::restituirVenta](../app/Services/InventarioFraccionableService.php), línea 158 | Invierte cantidades y **valor exacto del movimiento original**; devuelve a lotes de las asignaciones originales; vincula asignaciones inversas | `estado()` exige captura activa, transacción, representación 2, artículo fraccionable, unidad `ml/gr/oz` y capacidad válida. Rechaza mezclas con historia heredada. No admite directamente el artículo no fraccionable W11. |
| `InventarioFraccionableService::comprobarContinuidad` | Comprueba transiciones posteriores del lote abierto y rechaza discontinuidades; no resella el abierto | No equivale a identidad individual de envase ni sustituye constatación física. No debe relajarse para permitir un retorno ambiguo. |
| `stock_ledger_lot_allocations` | Vínculos movimiento/artículo/lote/detalle, deltas físicos y monetarios, estados antes/después, `reverses_allocation_id` único y FK compuesta al original | CHECK exige capacidad positiva, unidad `ml/gr/oz` y ecuación de envases cerrados/volumen abierto. No es una tabla genérica de unidades no fraccionables. |
| `sales.annulment_evidence` | JSON nullable, sin backfill, versión 1 | Historia anterior NULL permanece sin reclasificar. Su existencia en migraciones no certifica despliegue en cada base. |
| [PrestacionCompartidaService](../app/Services/PrestacionCompartidaService.php) / H06 | Contrato prospectivo compartido y guardas de aplicación, sin fallback heredado | Requiere `testing`, `shared_services.enabled=true`, `sql_verified=true` y captura H03 para aplicar. Ambos valores compartidos figuran falsos en [config/salon.php](../config/salon.php). No es dependencia necesaria para corregir un producto no fraccionable. |

La puerta de captura compara valores configurados; por sí sola no verifica identidad de un PDO ni UUID. **No se deben falsificar los nombres de una base protegida para habilitar V2 en `salon_lab_core`.** Cualquier adaptación futura de la puerta al laboratorio independiente necesita autorización separada y mantener las verificaciones efectivas de identidad, grants y conexión única. Cambiar una bandera o `sql_verified` no produce evidencia SQL ni aprobación.

H04-B ya resuelve conceptualmente A+B dentro de su dominio: `restituirVenta` usa el negativo del `valor` original y `registrar` copia el negativo de cada `value_delta`, recalcula promedio y enlaza la inversión. No usa el costo vigente como autoridad del retorno. También comprueba COGS originales contra kárdex. Esa comprobación utiliza clasificación contable del artículo actual: cambios de clasificación históricos requieren análisis adicional; no prueba que exista una política congelada universal.

Las pruebas fuente [HistoricalInventoryReturnTest](../tests/Feature/HistoricalInventoryReturnTest.php) incluyen devolución al lote original después de otra compra y conservación de valor, pero su producto cerrado sigue siendo **fraccionable V2 con capacidad**, distinto de W11. [HistoricalInventoryReturnConcurrencyTest](../tests/Feature/HistoricalInventoryReturnConcurrencyTest.php) contempla doble anulación, salida competidora y agenda. Se inspeccionaron como especificaciones; no se ejecutaron ni se adoptó su bootstrap histórico.

### Modalidades que deben seguir separadas

- **Borrador/retenida sin efectos:** H04-A permite anulación documental sin recepción, costo o pago ficticios; contradicciones con efectos existentes deben bloquear.
- **Restitución completa documentada:** requiere originales físicos y contables, evidencia de recepción y partidas recuperables. No presupone una devolución parcial.
- **Sin restitución:** V2 conserva consumo y COGS; invierte ingreso según su contrato. No equivale a neutralizar toda la economía de la venta. No se propone extenderla al legado por simple parámetro.
- **Servicio prestado:** la constatación de prestación y la agenda son independientes de anular la factura; no se devuelven automáticamente materiales consumidos. H03 fotografía consumo; H04-B documenta restitución/prestación; H06 añade participantes y prestación compartida.
- **Fraccionables V2:** exigen continuidad física de envase/abierto y puertas satisfechas. No habilitarlos ni convertir unidades ordinarias a capacidad ficticia como solución W11.

## 5. Alternativas comparadas

Las alternativas son complementarias; ninguna autoriza por sí misma un cambio operativo.

| Aspecto | A. Invertir cantidad y valor histórico | B. Asignaciones históricas de lotes | C. Restringir restitución heredada insegura |
| --- | --- | --- | --- |
| Invariantes garantizables | Concilia delta monetario con inverso CMV si originales completos y consistentes; conserva costo reconocido | Prueba dónde se consumió y dónde se devuelve; junto con A concilia cantidades y valores | Impide nuevos efectos ambiguos; no corrige diferencias anteriores |
| Estructura | Movimiento fuente inequívoco, valor firmado original y vínculo único de inversión | Registro prospectivo de consumos por lote/movimiento/detalle y su inverso; compatibilidad de representación | Validador de elegibilidad previo a cualquier efecto; normalmente sin DDL |
| Promedio móvil | Recalcular desde valor y cantidad finales; puede cambiar al retornar a costo histórico | Misma regla monetaria A; no reemplazar promedio por costo etiquetado de cada lote | No cambia saldos al rechazar |
| FIFO | No determina lote; sola deja pendiente la trazabilidad física | Devuelve al lote acreditado; futuras salidas vuelven a usar orden FIFO vigente | No inventa lotes ni elige el más reciente |
| Costo original / mayor | Valor original exacto, sin revalorar salida; espejo contable exacto | Costos de adquisición del lote y costo de valoración de salida se conservan por separado | Originales quedan intactos |
| Doble restitución | Estado bloqueado más vínculo único de movimiento original | Además, unicidad del inverso por asignación y comprobación de cobertura completa | Rechazo sin escribir; repetición de anulada sigue prohibida |
| Ventas históricas | Puede haber agregado monetario fiable, pero no lote/detalle; no basta para aprobar retorno físico | Sin asignaciones, no reconstruirlas por saldo actual ni FIFO retrospectivo | Historia insuficiente queda para conciliación autorizada |
| H03/H04-B/H06 | Reutilizar aritmética y contrato de originales sin activar puertas | Reutilizar V2 solo en su dominio; unidades ordinarias requieren diseño separado compatible | Mantener H04-A y guardas; sin convertir ausencia de H03 en permiso heredado |
| Reversas ejecutadas | No alterarlas ni recalcularlas | No añadir asignaciones retroactivas supuestas | Conserva hallazgos anteriores |
| Concurrencia | Serializar venta/artículo y fuente; unicidad durable; releer estado | Mismo protocolo más locks de lotes/asignaciones; riesgo de invertir orden | Elegibilidad bajo locks; validación solo fuera de transacción sería vulnerable |
| BD posible | Vínculo append-only de movimiento inverso si falta equivalente | Reutilización condicionada; para unidades, tabla adicional específica, sin relajar CHECK V2 | Ningún cambio necesario para una contención mínima |
| Validación previa | Exactitud de centavos, original CMV, promedio y rollback | Multilot, cobertura, continuidad y doble inversión más todas las pruebas A | Rechazos sin efectos, preservación de retenidas y sin desvío hacia otra rama |

**A sola no se recomienda como corrección completa.** Pasar `costo_unitario` histórico a `StockLedger::registrar` tampoco basta: el producto cantidad × costo redondeado a seis decimales puede diferir del `valor` original almacenado. La autoridad de inversión monetaria debe ser ese valor exacto en centavos.

**B sola tampoco resuelve valoración:** restituir al lote correcto usando su costo etiquetado o el promedio actual puede divergir del CMV histórico. FIFO asigna físicamente; el promedio móvil valora el ledger. Sus responsabilidades deben permanecer distintas.

**C es una contención propuesta, todavía no aplicada.** Hasta completar A+B, recomendar rechazo de restituciones aplicadas cuya evidencia no garantice coherencia, en vez de aceptar por coincidencia de costos. Un único lote/costo constante, como W10, es una regresión útil, no una excepción automática que pruebe trazabilidad empresarial.

## 6. Diseño recomendado para una implementación futura autorizada

### 6.1 Contrato acotado y elegibilidad

Primera entrega propuesta: venta completa de producto no fraccionable, NIO, sin impuestos nuevos, con asignaciones registradas desde la salida, originales de kárdex y CMV conciliados, recepción completa documentada y autorización real. Excluir ventas mixtas no representables, devolución parcial, servicio prestado, fraccionables, clasificación contable ambigua y fondos/reembolsos no contratados.

Crear un plan de reversión resuelto por servidor para **todos** los detalles antes de escribir: fuentes, asignaciones, cantidades, centavos, cuentas originales, actor, supervisor y evidencia física. No aceptar del cliente costos, lotes o identificadores arbitrarios de fuente. No permitir éxito parcial ni fallback legado si falla una partida V2. Respetar las rutas existentes para documentos sin efectos.

Una venta heredada puede tener cantidad y valor agregados recuperables sin tener lote recuperable. No asignar el lote a partir de los disponibles actuales ni reproducir FIFO sobre una historia incompleta. Esas ventas requieren bloqueo y eventual procedimiento de conciliación histórica separado, con autorización y evidencia propias.

### 6.2 Inversión monetaria exacta

Proponer un escritor específico, por ejemplo `registrarReversion`, que reciba la identidad de fuente validada, no un importe libre. Leer decimales originales sin casts `float`, usando aritmética decimal/centavos y la utilidad [InventoryDecimal](../app/Support/InventoryDecimal.php) cuando su escala sea compatible.

Para una inversión completa por movimiento:

```
delta_cantidad_retorno = -cantidad_original_firmada
delta_valor_retorno_centavos = -valor_original_centavos
saldo_nuevo = saldo_actual + delta_retorno
promedio_nuevo = redondear_6(valor_nuevo / cantidad_nueva)
```

El costo unitario original se conserva como dato de origen; no se usa para reconstruir centavos ya registrados. Registrar un nuevo movimiento y sus enlaces; no editar salida ni saldos históricos. Rechazar saldo negativo, cantidades incompatibles o cantidad final cero con residuo monetario que requiera una política no definida. No absorber residuos mediante ajustes silenciosos.

Actualizar **artículo y último saldo de kárdex** con el mismo promedio derivado. El legado no necesita cambiar promedio cuando retorna al vigente; una inversión a valor histórico sí lo necesita. Revalidar la siguiente compra: `CompraService` usa cantidad × promedio del artículo para su promedio, mientras el ledger conserva valor; no convertir un promedio de seis decimales en sustituto de la autoridad monetaria exacta. Si la regresión revela residuo, requerirá un cambio técnico explícito y revisado de esa integración, sin ampliar la política de valoración.

En un **fixture nuevo equivalente** a W11 con asignaciones acreditadas, el resultado esperado propuesto es retorno +2/+40, cantidad 10, valor 350, promedio **35,000000**, mayor 350. Las disponibilidades serían 5 y 5 al invertir la asignación original. Este cálculo no describe el W11 actual ni autoriza reconstruir sus asignaciones inexistentes.

### 6.3 Trazabilidad física prospectiva

Durante cada consumo nuevo, persistir asignación por detalle, movimiento, artículo y lote con cantidad efectivamente consumida; al retornar, invertir solo esa asignación y enlazarla de forma única. Conservar costo de compra del lote y costo de valoración del movimiento como datos distintos.

Si un movimiento abarca varios lotes, repartir su valor exacto entre asignaciones con regla determinista de centavos y residuo explícito; la suma debe coincidir con el movimiento. Al invertir se copian los negativos exactos de esas participaciones, sin recalcular reparto al costo actual. Una asignación acredita origen registrado, no que la mercancía fue físicamente recibida: exigir también evidencia de recepción.

No asignar `ml`, capacidad 1, fraccionabilidad o versión 2 ficticias al producto ordinario. Reutilizar el algoritmo V2 de inversión como referencia revisada, no extender su tabla violando el CHECK ni debilitar sus guardas.

### 6.4 Contabilidad, atomicidad y concurrencia

Conciliar el vector monetario de movimientos originales con líneas originales de inventario/COGS por cuenta y documento antes de invertir. En el alcance inicial, W11 acredita 1.1.4/5.1, pero no autoriza nuevas clasificaciones. No resolver cambios históricos de clasificación mediante una cuenta actual de sustitución. Originales ausentes, duplicados o incompatibles deben bloquear el plan.

Conservar `reversarVenta` y su validación de espejos exactos; añadir conciliación entre delta del kárdex y delta atribuible de inventario del mayor. El cuadre debe/haber individual sigue siendo necesario y no suficiente. No comparar el saldo de un artículo con todo el mayor: delimitar documentos/cuentas atribuibles y conservar la base previa.

La transacción exterior del caso de uso sigue siendo propietaria del commit. Inventario, asignaciones, reversas, evidencia y estado documental deben confirmar o revertir juntos. No agregar commits para el escritor nuevo. El log previo de autorización PIN no acredita éxito y conserva su semántica independiente.

Preservar el protocolo de bloqueo existente de agenda/venta y contexto H06 cuando corresponda; dentro de inventario, usuarios compartidos antes de escrituras con FK, artículos en orden de ID y lotes en orden acordado. Integrar fuentes/asignaciones y originales contables sin introducir un orden opuesto al de compras/salidas. Revisar el orden completo por ruta antes de implementarlo; no basta con ordenar lotes. Releer bajo lock estado, cobertura y ausencia de inversión. Añadir unicidad durable y mantener locks hasta el commit. No incorporar reintentos comerciales automáticos ni bloqueos artificiales como sustitutos de los del servicio.

## 7. Cambios de esquema propuestos y archivos futuros

**No se creó ni ejecutó DDL.** Para C no es indispensable una migración. Para A+B prospectivo en unidades ordinarias se propone, sujeto a revisión final del modelo:

| Objeto propuesto, nombre provisional | Propósito y restricciones |
| --- | --- |
| `stock_unit_lot_allocations` | Asignaciones para unidades enteras: artículo, movimiento, detalle, lote, delta de unidades, estado antes/después y valor en centavos/DECIMAL(15,2). FK compuestas para impedir cruzar artículos/lotes; delta coherente y no cero; inverso enlazado y único. No duplicar la representación fraccionable ni añadir historia supuesta. |
| Vínculo de inversión por movimiento, tabla `stock_ledger_reversals` o FK nullable equivalente | Una inversión completa por fuente y un origen por inverso; mismo artículo, documento y coherencia de signo comprobados. Elegir una sola representación y evaluar si enlaces existentes cubren íntegramente esa garantía; no crear ambos mecanismos por defecto. |
| Evidencia de restitución compatible con `annulment_evidence` | Reutilizar JSON/versionado si está presente y semánticamente compatible; ampliar mediante versión explícita si unidades ordinarias necesitan condiciones propias. Si falta en un esquema destino, proponer migración aditiva específica después del preflight autorizado. |

La tabla actual de asignaciones fraccionables **no es reutilizable directamente para unidades** por sus restricciones. Una alternativa de unificación exigiría otro diseño y evaluación de compatibilidad; no se propone relajar sus CHECK. Nuevos campos nullable no legitiman backfill inventado. Las restricciones que no puedan expresarse mediante FK/CHECK deben validarse bajo transacción y probarse; no presentar unicidad como demostración de cobertura total.

Archivos que requerirían revisión/modificación futura, no modificados aquí:

- `app/Http/Controllers/VentaController.php`: elegibilidad, elección excluyente de modalidad, plan y evidencia, preservando PIN y transacción.
- `app/Services/InventarioService.php`: consumo con asignaciones de unidades, restitución por origen y actualización coherente del artículo.
- `app/Models/StockLedger.php` y un servicio/modelo nuevo acotado: escritor exacto, enlaces y garantías de inversión; evitar cambiar globalmente la valoración de entradas normales.
- `app/Services/AnulacionVentaService.php`: reutilización del contrato de evidencia con separación explícita entre representaciones; no desactivar su puerta.
- `app/Services/ContabilidadService.php`: integración de conciliación de originales/deltas, sin cambiar cuentas ni la inversión exacta aprobada.
- `app/Services/CompraService.php`: revisar exclusivamente coherencia de promedio tras retornos y compras posteriores; modificar solo si una regresión demuestra necesidad técnica autorizada.
- Modelos de asignación/enlace nuevos, migraciones **nuevas** y pruebas/arnés exclusivos del laboratorio para los objetos elegidos.
- Vista de anulación y validación de petición, si la contención/evidencia exige informar la modalidad y el motivo de bloqueo. No prometer devolución material automática.

`InventarioFraccionableService`, `CapturaConsumoService`, `PrestacionCompartidaService` y puertas H03/H04-B/H06 son dependencias a preservar. Una adaptación de habilitación a otro entorno constituye intervención separada; no forma parte implícita de la corrección no fraccionable. No modificar migraciones históricas ni launchers/evidencias W01–W11.

## 8. Invariantes obligatorios de aceptación

1. Cantidad del artículo = disponibilidad física documentada por lotes = saldo físico del ledger, con la representación/unidad aplicable. Toda variación tiene origen; no se inventa recepción.
2. `delta_valor_kárdex = delta_mayor_inventario_atribuible`, por cuentas compatibles y centavos exactos. Si la base concilia, el cierre debe conciliar. Una discrepancia previa se detecta y bloquea o deriva, nunca se absorbe en el retorno.
3. Una restitución completa invierte cantidad y **valor firmado originales**, conserva CMV histórico y no modifica movimientos/asientos anteriores.
4. Cada devolución física apunta a su asignación original acreditada y evidencia de recepción. No usar el lote reciente como sustituto del origen desconocido.
5. La suma de asignaciones monetarias/físicas equivale a su movimiento; suma de inversas = negativo de originales. El promedio derivado no reemplaza el valor monetario fuente.
6. Una fuente/asignación se restituye una sola vez; segunda anulación se rechaza bajo lock. La unicidad protege también frente a entradas técnicas concurrentes, sin prometer idempotencia universal de solicitudes.
7. Rechazo o fallo posterior a escritura revierte todos los efectos de negocio de esa transacción; nivel final cero. La evidencia definitiva se confirma con los efectos, no antes.
8. Debe = haber por asiento, con líneas inversas exactas donde corresponda, además de conciliación externa. No cambiar cuentas AC-05.
9. La anulación documental sin efectos no genera inventario, asientos o pagos ficticios. Una devolución contable no prueba reembolso ni salida real de fondos.
10. Las modalidades sin restitución y servicio prestado, solo bajo su contrato implementado y autorizado, conservan el consumo/COGS que corresponda. Esta excepción legítima significa que anular ingresos no neutraliza automáticamente costos. No extenderla a parciales o sustituciones sin contrato adicional.
11. Los costos etiquetados de lotes no se fuerzan a coincidir con el mayor valorado a promedio móvil. Se conserva su función histórica; cualquier requisito de igualdad entre esas valoraciones exige otra política explícita.

## 9. Decisiones y responsables pendientes

| Categoría | Decisión requerida / límite |
| --- | --- |
| Técnica | Centavos como autoridad, fuentes/enlaces únicos, cobertura completa, atomicidad, locks, escalas y rechazo de historia ambigua. Se puede diseñar sin cambiar clasificaciones; implementar sigue requiriendo autorización independiente. |
| Política de valoración | Confirmar el retorno al valor histórico reconocido y la incorporación de ese valor al promedio actual; FIFO físico separado. Es consistente con el CMV original y el principio V2, pero su extensión empresarial al legado/producto ordinario debe aprobarse, no inferirse. |
| Documento de devolución | Operación debe definir responsable, prueba de recepción, lote acreditado, fecha, estado del producto y alcance completo. PIN no sustituye esa evidencia. No hay autorización para parciales, mezcla de remanentes o recepción indeterminada. |
| Reconocimiento contable | Contador debe validar alcance de inversión de ingresos/COGS según modalidad y tratamiento de diferencias previas. No se adoptan clasificaciones AC-05, nuevas cuentas, write-offs ni asientos de ajuste. |
| Reembolso y fondos | Definir documento, autorización, medio y bóveda de desembolso efectivo; relación con pago original y control de disponibilidad. El espejo de caja existente no resuelve este contrato. No incluir una nueva integración de fondos implícita. |
| Historia sin asignaciones / reversas anteriores | Conciliación excepcional con evidencia y autorización específicas; no reparación masiva, backfill por inferencia ni reescritura de saldos. |
| Activación | Propietario debe autorizar implementación, pruebas independientes y eventual despliegue. Evidencia V2 previa no habilita H03/H04-B/H06 fuera de su alcance acreditado. |

## 10. Regresión futura propuesta; no ejecutada

Usar únicamente `salon_lab_core` en `127.0.0.1:3317`, después de autorización nueva y preflight completo de UUID/datadir/binario/configuración/grants y preservación de filas/evidencias. No ejecutar el `TestCase` histórico ni conectarse a las tres bases protegidas. Crear fixtures identificados por nueva corrida y stock mediante compra real, no updates directos.

**W11 es base inmutable de caracterización:** conservar sus 88 aprobadas/1 fallida, hashes, movimientos y diferencia C$37,50. El resultado corregido se prueba sobre una secuencia equivalente nueva con trazabilidad capturada desde el consumo; no se reaplica anulación a venta 12 ni se cambia su expectativa sellada.

| Caso futuro | Aceptación específica |
| --- | --- |
| 1. Un lote y costo constante, equivalente W10 | Retorno completo a origen acreditado, valor histórico exacto, promedio coherente, originales preservados y delta mayor igual al ledger. |
| 2. Secuencia W11 nueva: 5×20, salida 2, 5×50, retorno | Antes: 8/310/38,75. Después propuesto: 10/350/35; retorno +40, CMV inverso 40, lotes 5/5 por enlaces originales. Cero diferencia, sin ajustar documentos W11. |
| 3. Varias salidas y compras intercaladas | Movimientos por varios detalles/lotes y anulaciones en distinto orden; invertir solo fuentes seleccionadas, FIFO futuro correcto y costos de otras ventas intactos. |
| 4. Redondeo y compra posterior al retorno | Cantidades/costos que produzcan promedio periódico y reparto residual de centavos; conservar valor exacto por fuente/asignación, promedio artículo/ledger coherente y siguiente compra sin descuadre. |
| 5. Segunda anulación y dos anulaciones concurrentes | Un solo retorno y una sola pareja de reversas; segunda rechazada; vínculos únicos, sin stock duplicado. |
| 6. Fallo posterior a inventario/asignaciones y otro posterior a líneas contables | Escritor ve escrituras reales, observador no ve cambios sin commit; excepción centinela exclusiva del arnés; rollback completo de efectos, originales intactos, nivel cero. Sin transacción PHPUnit exterior que oculte commits. |
| 7. Anulación contra compra, ambos órdenes | Dos procesos/PDO, barrera del arnés en bloqueo real del servicio; espera InnoDB identificada, IDs/PID y commit/rollback. Compra y retorno conservados, promedio resultante según orden y valor exacto; observador independiente antes/durante/después. Sin sleeps como única evidencia ni retries comerciales nuevos. |
| 8. Historia sin asignación, origen CMV ausente o vector incompatible | Rechazo definido sin cambios; no deducir origen de etiquetas, descripción o catálogo actual. Preparar negativos técnicamente representables, sin alterar originales previos. |
| 9. Borrador/retenida sin efectos | Solo estado/auditoría autorizados; sin devolución material, costo o pago inventados. Contradicción con efectos bloquea. |
| 10. Venta histórica ya anulada W11 | Preservar estado y evidencia exactamente; la nueva versión no corrige ni vuelve a invertir sus movimientos. |
| 11. Sin restitución física | Solo después de confirmar autorización y puerta correspondiente: cero delta físico/inventario, COGS original conservado y reversa de ingreso conforme al contrato. No presentarlo como reembolso efectivo. |
| 12. Servicios y fraccionables V2 | Solo tras autorización y guardas H03/H04-B satisfechas en infraestructura independiente autorizada: consumo real congelado, continuidad de abierto, retorno al lote original, prestación/agenda, ausencia de doble rama. No habilitar H06 para este plan por inferencia. |

Por caso registrar número real de aserciones aprobadas/fallidas, SQLSTATE y errores, fuentes/inversas, saldos y cuentas, cobertura de evidencia y hashes previos/posteriores. No fijar ahora un número de pruebas aprobadas: **esta intervención ejecutó cero pruebas**. Si hay deadlock o divergencia, preservar evidencia y detener cambios funcionales; dos carreras satisfactorias no demostrarían ausencia universal de deadlocks.

## 11. Compatibilidad histórica y bloqueo de habilitación empresarial

La migración prospectiva no convierte en reversibles las ventas antiguas. La contención puede reducir operaciones antes permitidas: debe comunicarse como rechazo por falta de evidencia, sin reclasificar silenciosamente documentos. Ventas mixtas requieren un plan completo o bloqueo; no usar nueva lógica en una línea y legado ambiguo en otra.

Las reversas ya confirmadas se conservan. W11 seguirá mostrando kárdex C$387,50 y mayor atribuible C$350 mientras no exista otra intervención expresamente autorizada de conciliación. Una reparación histórica futura necesitaría documento correctivo identificable y política aprobada, nunca cambiar el costo de la salida original o fabricar una recepción/asiento puente.

Bloquean hoy la habilitación empresarial: falta de autorización de implementación; evidencia de lotes ausente en historia heredada; representación V2 incompatible con unidades ordinarias; contrato y esquema prospectivo por revisar; puertas ligadas a pruebas protegidas que no deben eludirse; regresión independiente aún no ejecutada; decisiones de valoración/recepción/reembolso pendientes y AC-05 sin aprobación. El estado real de bases empresariales no fue inspeccionado.

El diseño se entrega para revisión. No implementa H04-B adicional, no activa H03/H06, no corrige W11 y no autoriza SQL o cambios funcionales.
