# LAB-W11 — Valoración de la reversión heredada H04

**Resultado B: divergencia real de C$37,50 entre kárdex y mayor de inventario después de anular.** Kárdex final C$387,50; mayor atribuible C$350,00. La anulación confirmó y sus asientos individuales cuadran, pero la restitución usa costo promedio vigente y la reversa CMV usa costo histórico. Se declara un **defecto/incompatibilidad de valoración del camino heredado**, sin corrección automática.

**88 comprobaciones aprobadas y 1 fallida:** la fallida es el invariante económico `valor del kárdex = saldo del mayor de inventario`. Hubo cero errores de ejecución o de las comprobaciones de caracterización. La intervención cumplió su objetivo de conocer el comportamiento; no demuestra conciliación financiera satisfactoria.

Evidencia: [preflight](lab-w11/preflight.json), [expectativas selladas](lab-w11/expectations.json), [preparación y etapas](lab-w11/prepared.json), [estado registrado antes de anular](lab-w11/before-cancellation.json), [resultado completo](lab-w11/result.json). SHA-256 del resultado: `371FCD4134B853F86DC0F13FE6E05E7D1A01FB87A8FBFD5266A8D8A885948057`.

## 1. Preflight y aislamiento

| Comprobación | Identidad efectiva |
| --- | --- |
| Instancia | MySQL 8.4.3, `127.0.0.1:3317`, `salon_lab_core` |
| Datadir / UUID | `E:\salon-lab-w01\data\` / `9de8e5fd-ee9e-11f1-ad46-0250ee2ea75b` |
| Ejecutable | `E:\laragon\bin\mysql\mysql-8.4.3-winx64\bin\mysqld.exe` |
| SHA-256 ejecutable | `EE6B6BA65D99BCEA50B6605BC0650588C4D5B91B11AEFCF4D9E5BD2C12E07D8E` |
| Configuración | `E:\salon-lab-w01\my.ini` |
| SHA-256 configuración | `999140B0FA42C08BCB0BE00E941992AF964220B5CDCF114A7F2087183942D21E` |
| PID / listener | Monitor 11684, hijo 7736; único listener `127.0.0.1:3317` |
| Esquema | 40 tablas InnoDB, 61 FK, sin DDL |
| PDO del ensayo | Escritor 20, observador restringido 21 |

Se reutilizaron Assert-LabServer/LabIdentity: binario, configuración, rutas sin redirecciones, procesos/argumentos/parentesco, UUID de disco y listener antes de SQL; después, identidad SQL, usuario/esquema, motor, SQL mode estricto y grants exactos. La instancia estaba activa: no fue necesario arrancarla ni reiniciarla.

Runtime mantiene SELECT/INSERT/UPDATE/DELETE exclusivamente del esquema; observador solo SELECT, ambos sin DDL ni privilegios globales efectivos. Laravel usa únicamente `lab`, PDO fijo para lectura/escritura y reconexión prohibida; se probó rechazo de conexión alternativa. No se usaron administrador, .env, bootstrap empresarial o TestCase. No se conectó a `salon_erp`, `salon_erp_test` o `salon_erp_bootstrap_check`.

El snapshot inicial coincidió completamente con W10. Se verificaron las evidencias locales/externas W01–W10 y 49 hashes de sus JSON/informes. Secretos SQL DPAPI por stdin privado; PIN efímero solo en memoria, hash temporal exclusivamente en usuario nuevo, sin exportarlo. Al cierre se comprobó SQL que todos los PIN quedaran NULL.

## 2. Fixtures y documentos nuevos

Corrida `LAB-W11-0001`: supervisor/usuario nuevo **11001**, caja independiente con apertura cero, proveedor **8**, artículo **20**, no fraccionable, precio C$100 y stock mínimo cero. InventarioController lo creó vacío; CompraService y VentaController::store realizaron todas las entradas/salidas. No hubo creación de stock por UPDATE directo, impuestos, comisiones, cuentas nuevas o dependencias H03/H06.

| Etapa | Documento real | Cantidad / importe | Momento de dominio sintético |
| --- | --- | --- | --- |
| Compra inicial | Factura/línea/CxP 23; COM-00023, id 66 | 5 × C$20 = C$100 | 30/12/2026 12:00 |
| Venta | Venta/detalle 12; pago 9 | 2 × C$100, descuento cero, pago NIO C$200; COGS C$40 | 30/12/2026 13:00 |
| Compra posterior | Factura/línea/CxP 24; COM-00024, id 69 | 5 × C$50 = C$250 | 31/12/2026 12:00 |
| Anulación | Venta 12, estado anulada; reversas 70/71 | Restitución sintética declarada de dos unidades | 31/12/2026 18:00 |

Las fechas de dominio se congelaron explícitamente y no representan la fecha real de ejecución. La evidencia previa a la anulación fue registrada a `2026-12-03T23:43:28.276139Z`. La declaración física identifica `LAB-W11-0001-SYNTHETIC-RETURN`: exclusivamente supuesto del fixture, no acreditación empresarial de recepción o identidad histórica de unidades/lote.

## 3. Expectativas anteriores a la anulación

[w11-expectations.json](../tests/LabWindows/w11-expectations.json) se creó antes de la preparación y se copió sin cambios al laboratorio antes de los fixtures. Su SHA-256, registrado en preflight/preparación y comprobado al finalizar, es **`88BCEA0563DE4DB69E337B5A205A48FD3EED8B8E0ABE1290B7A58AC17AB3F80B`**. No se modificó tras observar el resultado.

Cálculo previo, conservado en ese manifiesto:

1. Compra inicial: cantidad 5, valor 100, promedio 20.
2. Venta: salida 2 × 20 = 40; saldo 3, valor 60. El asiento CMV reconoce exactamente 40.
3. Compra posterior: entrada 5 × 50 = 250; saldo 8, valor **310**; promedio **310 / 8 = 38,750000**.
4. Hipótesis del retorno heredado: 2 × 38,750000 = **77,50**; kárdex final **387,50**, cantidad 10, promedio 38,750000.
5. Hipótesis contable: REV-CMV invierte los **40** históricos; mayor final **310 + 40 = 350**.
6. Diferencia prevista: **387,50 − 350 = 37,50**. Clasificación hipotética B, posteriormente confirmada con SQL real.

El estado real previo coincidió: 8 unidades, artículo/kárdex a promedio 38,750000, kárdex y mayor atribuible en 310. Lotes disponibles: 3 a costo etiquetado 20 y 5 a 50. El ING original era 200 y el CMV original 40; no se revalorizaron tras la segunda compra.

No se supuso restitución al lote consumido. La hipótesis explícita fue retorno al lote más reciente, dejando disponibilidades 3 y 7.

## 4. Anulación ejecutada y posición física

VentaController::anular permitió el camino heredado: producto no fraccionable, salida original documentada por dos unidades, sin devolución previa o comisión pagada; H03/H06/V2 permanecieron inactivos. AutorizaPinSupervisor, bcrypt de 12 rondas y RateLimiter de Laravel fueron reales, con caché ArrayStore aislada. Solo el supervisor nuevo 11001 tuvo PIN temporal y fue el actor de anulación. No se sobrescribió la autorización del controlador ni se acreditó cobertura de middleware HTTP.

La respuesta fue redirect 302 con éxito. Venta 12 se conservó como **anulada**, con anulada_por 11001, fecha y motivo `LAB-W11-0001 synthetic return of two units after later purchase`. Precio, totales, detalle y pago original permanecieron idénticos.

| Lote | Origen | Entrada | Disponible antes | Disponible después | Costo etiquetado |
| --- | --- | --- | --- | --- | --- |
| 23, INITIAL | Línea de compra 23, 30/12 | 5 | 3 | **3** | 20,000000 |
| 24, LATER | Línea de compra 24, 31/12 | 5 | 5 | **7** | 50,000000 |

El retorno fue al lote más reciente 24. Su disponible terminó en 7 frente a entrada documentada 5; el lote inicial no recibió las dos unidades. La suma de disponibles y el contador del artículo coinciden en **10**. Estos estados no prueban identidad individual ni una asignación histórica de lote: el modelo heredado no conserva ese enlace de inversión. No se alteró FIFO, entrada de lote o costo para corregirlos.

## 5. Kárdex y promedios observados

| Entrada | Origen / referencia | Cantidad | Costo unitario | Valor con signo | Saldo cantidad / valor |
| --- | --- | --- | --- | --- | --- |
| 39 | Compra 23 | +5 | 20,000000 | +100,00 | 5 / 100,00 |
| 40 | Venta 12 | −2 | 20,000000 | −40,00 | 3 / 60,00 |
| 41 | Compra 24 | +5 | 50,000000 | +250,00 | 8 / 310,00 |
| 42 | Reversión de venta 12 | +2 | **38,750000** | **+77,50** | **10 / 387,50** |

Las tres entradas originales quedaron intactas. La nueva conserva origen reversion_venta, referencia venta 12 y actor 11001. Artículo y último kárdex terminan ambos a **38,750000**; volumen abierto cero y precio C$100 sin cambios.

El servicio redondea costo a seis decimales, valor a dos y cantidad a cuatro. Aquí 310/8 = 38,75 y 2 × 38,75 = 77,50 son exactos; la diferencia **no es un residuo de redondeo**. Las comparaciones de importes y saldos se hicieron en centavos enteros, sin tolerancia.

## 6. Mayor, originales y reversas

| Asiento | Debe | Haber |
| --- | --- | --- |
| 66 / COM-00023 | Inventario 1.1.4: 100 | Proveedores 2.1.1: 100 |
| 67 / ING-00012 | Caja 1.1.1: 200 | Productos 4.4: 200 |
| 68 / CMV-00012 | Costo 5.1: 40 | Inventario 1.1.4: 40 |
| 69 / COM-00024 | Inventario 1.1.4: 250 | Proveedores 2.1.1: 250 |
| 70 / REV-ING-00012 | Productos 4.4: 200 | Caja 1.1.1: 200 |
| 71 / REV-CMV-00012 | Inventario 1.1.4: **40** | Costo 5.1: **40** |

Originales de ingreso/COGS preservados, con reversas exactas debe/haber por cuenta y cuadre individual a centavos. Ingreso y costo de venta netos de sus pares quedan en cero. **El cuadre de cada asiento no detecta la falta de conciliación entre subsistemas.**

El mayor atribuible al fixture se consultó desde el observador sumando D−H de 1.1.4 en los ids **66, 69, 67, 68, 70, 71**, ligados a sus documentos. Antes: 100 − 40 + 250 = **310**. Después: 310 + 40 = **350**.

Como comprobación independiente, el mayor global del laboratorio tenía base **2.550** antes de W11; pasó a 2.860 antes de anular y a **2.900** después. Su incremento atribuible es **350**, igual al obtenido por los asientos seleccionados. No se comparó indebidamente el kárdex de un artículo con todo el mayor ni se auditó el inventario empresarial.

El pago **9**, tipo pago, NIO 200, permanece como historia. La reversa de caja no acredita entrega efectiva de dinero y no se creó una fila de reembolso.

## 7. Comparación exacta y causa del hallazgo

| Representación final | Cantidad | Valor | Valor por unidad implícito |
| --- | --- | --- | --- |
| Kárdex | 10 | **387,50** | 38,75 |
| Mayor de inventario atribuible | 10 físicas como referencia | **350,00** | 35,00, calculado; no campo de promedio del mayor |
| Suma disponible × costo etiquetado de lotes | 3 × 20 + 7 × 50 | **410,00** | 41,00, calculado |

Diferencias medidas: **kárdex − mayor = +37,50**; etiquetas de lote − kárdex = +22,50; etiquetas de lote − mayor = +60,00. La suma de etiquetas se registra como una representación auxiliar: no se inventa una política que la convierta en la valoración oficial del mayor bajo promedio móvil.

Causa concreta en el código existente:

- InventarioService::revertirProductoFisico incrementa el artículo y devuelve al lote más reciente. registrarLedger pasa costo null.
- StockLedger::registrar obtiene el costo del saldo previo **310 / 8**, redondeado a seis decimales, y registra una entrada **77,50**.
- ContabilidadService::reversarVenta intercambia las líneas del CMV original y aumenta el mayor en **40**, sin revalorizar ese origen histórico.
- Por tanto, **77,50 − 40 = 37,50** de aumento de kárdex sin aumento equivalente del mayor. El retorno al lote reciente, cuyo costo etiquetado es 50, añade además 100 a esa suma auxiliar de etiquetas.

**Clasificación B confirmada.** A no corresponde porque la diferencia no es cero; C no corresponde porque el caso no quedó bloqueado y la anulación confirmó. La divergencia prevista no se ocultó como un resultado financiero verde: `economic_invariants[0].passed = false`, `assertions_failed = 1`, mientras `characterization_assertions_failed = 0`.

## 8. Preservación, ejecución y límites

El observador restringido 21 comprobó el estado previo, originales, lotes, kárdex, reversas y mayor tras el commit real del escritor 20, sin transacción exterior PHPUnit. Ambos PDO terminaron fuera de transacción, nivel Laravel cero. El PIN/hash efímeros no se exportaron; el hash del usuario nuevo se limpió y se verificó SQL que todos los PIN quedaran NULL.

Todas las filas previas W01–W10, por PK/columnas, y **49 hashes** de sus JSON/informes permanecieron idénticos. Las 34 tablas ajenas a los seis objetos escritos por la anulación coincidieron con la preparación W11. Compras, CxP, pagos, comisiones y notificaciones no cambiaron durante la anulación. El artículo W11 conserva deliberadamente el estado que demuestra el hallazgo; no se lo ajustó ni se lo vació.

No hubo errores inesperados de ejecución. No se modificaron servicios, FIFO, promedio móvil, migraciones, catálogo, reglas AC-05 o configuración de Laragon. No se generó ningún asiento de ajuste/compensación de los 37,50: solo las dos reversas automáticas del contrato existente. Sin DDL, seeders, resets, restauraciones, suites generales u operaciones Git de escritura.

Archivos nuevos: `tests/LabWindows/W11Support.php`, `bootstrap-w11.php`, `w11-expectations.json`, `w11-preflight.php/.ps1`, `w11-prepare.php/.ps1`, `w11-characterize.php`, `run-w11.ps1`; este informe y cinco JSON en `docs/lab-w11/`. Se comprobó sintaxis de cinco PHP/tres PowerShell, estructura JSON, hashes, invariancia del manifiesto y conteos de 88 aprobadas/1 fallida. Los launchers rechazan repetir la corrida sin revisión y fixtures nuevos.

Alcance: caracterización de un producto heredado no fraccionable, dos compras y una venta NIO. No prueba kernel HTTP, interfaz, devolución de efectivo, identidad física individual, servicios prestados, fraccionables V2, H04-B o concurrencia. No se habilitaron H03/H06 ni se infirió restitución histórica exacta a partir de saldos de lotes.

## 9. Recomendación técnica sin cambio automático

Registrar esta incidencia con venta 12, kárdex 40/42 y CMV 68/71 como reproducción SQL. El retorno heredado **no debe presentarse como inversión económica exacta** después de cambios de costo. Una corrección requeriría acordar y revisar un contrato que concilie valor de restitución, origen del costo y trazabilidad de lotes; el cuadre de asientos por sí solo es insuficiente. Conservar este escenario como regresión antes de cualquier cambio autorizado, sin agregar un asiento puente ni activar H04-B por inferencia.

LAB-W11 termina con el hallazgo documentado, sin iniciar otros módulos ni corregir automáticamente el ERP.
