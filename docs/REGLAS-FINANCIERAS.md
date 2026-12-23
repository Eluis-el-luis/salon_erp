# Reglas financieras, de inventario y de autorización - Salon ERP

Texto movido literalmente desde `AGENTS.md` (secciones 5, 6.1, 6.2, 6.3, 6.4.2 y 6.4.7 y las reglas de RBAC de la sección 6), salvo las correcciones marcadas como **Corrección DOC-01**. `AGENTS.md` conserva un resumen de una línea por regla; cuando haya duda, esta es la versión completa. Si algo contradice al código, gana el código y se corrige este archivo.

Los códigos de cuenta de este documento son los **actuales** del código (`config/cuentas.php`). Cambian en el despliegue 5+8 del Plan A (catálogo oficial del contador); ver `docs/PLAN-ACTIVO.md` y `docs/CATALOGO-OFICIAL-MAPEO.md`.

## 5. Reglas financieras y de inventario obligatorias

### 5.1 Partida doble y atomicidad

- Toda operación que cambie una posición financiera debe persistir sus movimientos y el asiento contable correspondiente dentro de una operación atómica: ventas, compras, gastos, nómina, adelantos/CxC, pagos a proveedores, caja, bancos, retiros y cambio de divisas cuando aplique.
- Nunca confirmar un asiento desequilibrado. `ContabilidadService::validarCuadre()` suma debe/haber y compara centavos enteros, sin tolerancia. Todo método nuevo que cree asientos debe ejecutar esta validación antes del commit.
- Si falla cualquier paso del caso de uso, se revierten también los cambios de negocio asociados; no dejar venta, pago, stock o saldo parcial.
- Algunas acciones actuales abren transacciones en el controlador y otras también dentro del servicio. Al tocar ese flujo, identifica quién es dueño de la transacción y conserva la atomicidad sin agregar commits prematuros.
- Importes contables se expresan en moneda base y se redondean a dos decimales. Tasas/costos de conversión usan seis decimales cuando la columna así lo define. Evitar cálculos monetarios nuevos con precisión binaria sin normalización explícita.

### 5.2 Catálogo contable y períodos

- Resolver cuentas contra el catálogo; no inventar ni sustituir códigos contables en controladores.
- El servicio usa, entre otras, caja `1.1.1`, banco Lafise `1.1.2.1`, banco BAC `1.1.2.2` y retiros del propietario `3.3`. Confirmar el catálogo seed y las reglas del método concreto antes de añadir mapeos.
- Los retiros del propietario son movimientos contra patrimonio, no gastos operativos.
- `ContabilidadService` resuelve el período de la fecha del movimiento: bloquea períodos cerrados y genera un período mensual abierto si no existe. Una operación fechada en período cerrado no debe saltarse ese bloqueo.
- Conservar referencia de origen, número/concepto de asiento, usuario, fecha y período para auditoría.

### 5.3 Reversión y borrado

- Nunca hacer borrado físico de movimientos financieros, asientos, pagos, CxC/CxP u otros registros que soporten auditoría. Corregir con movimiento y asiento de reversión vinculados o identificables; no editar silenciosamente el historial.
- Las facturas NO se borran ni siquiera por error de caja: `VentaController::anular()` (motivo obligatorio y PIN de supervisor en modo estricto, hoy solo `alvaro`; **Corrección DOC-01:** D5: la ruta `POST /ventas/{id}/anular` admite `admin` y `recepcion` (alvaro por bypass); el contador recibe 403 y no ve el botón en el historial de ventas) cambia el estado a `anulada`, revierte el inventario (`InventarioService::revertirPorVenta()`), devuelve las divisas físicas cobradas, anula las comisiones pendientes y genera asientos espejo `REV-*` (`ContabilidadService::reversarVenta()`). Bloquea si alguna comisión ya fue pagada en nómina.
- El flujo de eliminación de adelantos ya genera un nuevo movimiento de naturaleza opuesta y lo contabiliza. Mantener ese patrón para CxC.
- Para catálogos, respetar el comportamiento del modelo y sus relaciones. Hay migraciones de `SoftDeletes` para artículos y fórmulas; no generalizar que todas las entidades los tienen.
- Revisar el controlador, modelo y constraints antes de usar `delete()`, `forceDelete()` o cascadas. Que exista una ruta HTTP `DELETE` no autoriza borrado físico financiero.

### 5.4 Multimoneda y mesa de cambio

- Monedas operativas principales: córdobas NIO (moneda base contable) y dólares USD.
- `DivisaService::ingresarDivisas()` recalcula costo promedio ponderado y redondea a seis decimales; `egresarDivisas()` valida saldo y calcula diferencial con la tasa de venta y el costo promedio. Ambos bloquean la fila de saldo con `lockForUpdate()` y deben ejecutarse dentro de una transacción.
- `saldos_moneda.costo_promedio_ponderado` está definido como `decimal(15,6)`; los saldos monetarios son `decimal(15,2)`. No degradar esa precisión.
- Mantener saldo segregado por moneda y ubicación (polimórfica); no mezclar efectivo físico, caja y banco.
- BÓVEDAS DE FONDOS (octubre 2026): toda operación entre posiciones de efectivo declara bóveda de origen (moneda que entrega) y bóveda de destino (moneda que recibe) a través de `FondosService` (`App\Models\SesionCaja` y `App\Models\CuentaBancaria`). El efectivo NIO disponible de un turno y el esperado del arqueo son **un solo cálculo** (`EfectivoTurnoService`, 2026-12-22): apertura + cobros en efectivo de la sesión − sus vueltos + transferencias recibidas − enviadas (monto + comisión) + NIO de ventas de USD − NIO de compras de USD + entradas − salidas de `movimientos_caja`; los USD son el saldo físico de la sesión en `saldos_moneda`. Cada pago guarda su sesión (`pagos.sesion_caja_id`) y una venta retenida la suya (`sales.sesion_caja_id`); el efectivo retenido va en una línea aparte. Toda salida de caja bloquea la sesión (`FondosService::bloquearCajas`) antes de leer el efectivo, y la comisión de una transferencia sale siempre del origen. **Arqueo:** ciego y obligatorio para todos los roles, en NIO y USD, al abrir y al cerrar; diferencia = contado − esperado − retenido, con motivo si no es cero; el primer conteo con diferencia queda congelado (reconteo con PIN de otra persona, `caja.reconteo`); quien abre recibe el último cierre una sola vez (`hereda_de_sesion_id`) y su diferencia va a `ARQ-AP-*` con responsable quien entregó la caja. Detalle y decisiones en `PLAN-ACTIVO.md`, "Arqueo y salidas de fondos (CAJ)".
- ASIENTO DE CAMBIO CORREGIDO (octubre 2026): en la venta de USD, la salida de divisas se valora a COSTO PROMEDIO (valor libro) y el diferencial va a la cuenta contraria del mismo asiento: `4.6` Ganancia (haber) o `7.5` Pérdida (debe). La versión anterior cargaba el haber de USD a la tasa de venta y sumaba el diferencial como línea extra, descuadrando el asiento exactamente por el diferencial. No revertir a ese patrón.
- Pagos mixtos (tabla `pagos`): los importes (`subtotal`, `discount`, `total`, `valor_nio`) están SIEMPRE en moneda base NIO. `ContabilidadService::contabilizarVenta()` no debe re-normalizarlos con la tasa de un pago en USD cuando existen líneas de pago; la conversión ya ocurrió por línea en `valor_nio` al registrar el pago.
- El vuelto al cliente es una línea `tipo = 'vuelto'` en `pagos`: NIO acredita caja `1.1.1`; USD acredita caja USD `1.1.1.2` a su valor operativo (`valor_nio`) y descuenta dólares físicos vía `DivisaService::egresarDivisas()` (rechaza con rollback si no hay saldo). El reconocimiento del diferencial cambiario por valor libro sigue siendo dominio de la mesa de cambio.
- Antes de cambiar el tratamiento de una venta cobrada en USD, seguir conjuntamente `VentaController`, `DivisaService` y `ContabilidadService`.

### 5.5 Inventario fraccionado y lotes

- Los servicios consumen insumos definidos en fórmulas; productos físicos consumen unidades. Los artículos fraccionables mantienen volumen abierto y unidades disponibles.
- `InventarioService` descuenta lotes FIFO por unidades/volumen y usa locks `lockForUpdate()` en sus consultas de lote. Los cambios que lo llamen deben ejecutarse dentro de una transacción.
- Mantener sincronizados artículo, lotes, kardex/movimiento correspondiente y contabilidad de costo cuando aplique. No actualizar únicamente el contador agregado.
- No permitir que una venta/merma deje inventario negativo por una ruta nueva; validar el comportamiento y las reglas existentes antes de ajustar cantidades.

### 5.6 Comisiones, RRHH y motor de nómina corporativo (HRMS, octubre 2026)

- Las comisiones históricas se calculan y guardan como `ComisionGenerada` durante el flujo de venta; existen `EsquemaComision` y rangos (`EsquemaRango`) como configuración histórica.
- La nómina debe consumir los montos congelados de comisión, no recalcular ventas históricas usando el porcentaje actual del empleado.
- Cambios en venta, esquema o nómina deben considerar el estado de pago de la comisión, adelantos/cuotas y deducciones (incluidos INSS e impuesto sobre la renta).
- SEPARACIÓN USER / EMPLOYEE: `users` es acceso al sistema; `employees` (`Empleado`) es el expediente RRHH (contrato, fecha de ingreso, salario base, turno, documentos, datos de depósito). `EmpleadoController` sincroniza ambas piezas; la migración HRMS hizo backfill de un `employee` por usuario. No volver a un CRUD plano sobre `users`.
- MOTOR DE NÓMINA (`NominaService`): el flujo corporativo es wizard `previsualizar` (lectura) → `procesar` (atómico: colillas + cierre de comisiones/propinas + amortización de cuotas + asientos `NOM-*` por colilla). La liquidación la define la estructura salarial (`salary_structures` + `salary_structure_details`) con calculadoras dinámicas (`salario_base`, `comisiones`, `propinas`, `horas_extras`, `inss`, `ir`, `sin_goce`, `tardanzas`, `adelantos`, `fijo`); tasas de INSS/IR viven en `config('salon.nomina')`. Las planillas legacy (`payrolls`, estado `pagada`) son solo lectura: no contabilizar ni modificar nuevas sobre ellas; `Nomina::$fillable` ya incluye las columnas de retenciones que antes se perdían en silencio.
- CAP DE ADELANTOS: la amortización de `AdelantoCuota` (pendiente/parcial, vencidas en el período) se limita al disponible (ingresos − otras deducciones) y reparte cuota por cuota dejando el resto `parcial`; una colilla NUNCA queda con neto negativo (falla con excepción si las deducciones estructurales exceden los ingresos). Las ausencias aprobadas sin goce (`leave_applications`) se prorratean contra el salario base.
- PROPINAS EN CUSTODIA: registrar propinas en `/rrhh/propinas` genera asiento `PRO-*` (DEBE `1.1.1.3` Propinas en Custodia / HABER `2.1.6` Propinas por Pagar). La colilla extingue el pasivo `2.1.6` (DEBE) y libera la custodia `1.1.1.3` (HABER); si las deducciones laborales superan el devengado, el déficit se absorbe del dinero custodiado con un DEBE a `1.1.1` dentro del mismo asiento. No pagar propinas por fuera de este circuito ni revertir la cuenta de custodia al modelo anterior.
- ASIENTO DE COLILLA `NOM-*` (por `salary_slips.id`): DEBE `6.7` Gasto de Sueldos (base + extras − sin goce − tardanzas), DEBE `5.3` Gasto por Comisiones, DEBE `2.1.6` Propinas por Pagar; HABER `1.1.6` Anticipos (disminuye activo/CxC), HABER `2.1.5` Retenciones INSS/IR, HABER `1.1.1.3` Propinas en Custodia, HABER `1.1.1`/`1.1.2.x` el neto en efectivo o banco. Cualquier cambio en este asiento debe mantener el cuadre exacto demostrado en `tests/Feature/NominaCorridaTest.php`.
- REVERSIÓN DE NÓMINA: la anulación de una corrida (`NominaService::anular`, motivo obligatorio) genera asientos espejo `REV-NOM-*`, marca colillas/corrida `anulada` y REABRE comisiones (`pendiente`, limpia `salary_slip_id`/`periodo_nomina_id`), propinas (vuelven a custodia pendiente) y cuotas de adelantos (revierte `monto_pagado`). Jamás borrar colillas ni editar corridas contabilizadas.
- ASISTENCIA: `attendances` ahora lleva turno (`shift_id`), `time_out`, `minutos_tardanza` (fuera de la tolerancia del turno vigente vía `AsistenciaController`), `horas_trabajadas` y `horas_extras` (excedente sobre `config('salon.nomina.jornada_horas_diarias')`). El resumen alimenta tardanzas/horas extra de la colilla.

### 5.7 Bancos corporativos: cargos, transferencias y conciliación (octubre 2026)

- Cuentas bancarias MULTIMONEDA: `cuentas_bancarias` admite una cuenta NIO y una USD por banco; cada cuenta apunta a su subcuenta del mayor vía `cuenta_contable_id` (BAC NIO `1.1.2.2`, LAFISE NIO `1.1.2.1`, BAC USD `1.1.2.3`, LAFISE USD `1.1.2.4`). Al crear cuentas nuevas, resolver la subcuenta contra el catálogo; si no existe, añadirla al seeder complementario, no hardcodearla en controladores.
- `MovimientoBancario` lleva `moneda_id`, `referencia_banco`, `asiento_contable_id` y estado de conciliación (`pendiente`, `en_transito`, `conciliado` con `fecha_conciliacion` y `conciliacion_id`). El monto vive en la moneda de la cuenta; el asiento siempre en NIO (las transferencias USD exigen `tasaValoracionUsd`: el costo promedio de la caja si salen de una caja; la **tasa oficial del día** si salen de una cuenta bancaria, fase 2d).
- **Cuentas USD (fase 2c/2d, 2026-12-23):** una cuenta bancaria en dólares no lleva costo promedio. Lo que sale o entra de ella sin otra valoración (cargo, abono, transferencia con origen en el banco) se asienta a la tasa oficial del día del movimiento (`ContabilidadService::tasaOficialUsd`, `tasa_venta` de `tipos_cambio`, la misma de la mesa y el arqueo); sin tasa de ese día se rechaza sin efectos. Banco USD → caja ingresa los dólares al saldo físico de la caja (`saldos_moneda`) a esa tasa. El diferencial cambiario de la cuenta bancaria USD (entradas a otra tasa) no se reconoce todavía: queda para el contador.
- **Cobros con tarjeta o transferencia (fase 2a, 2026-12-23):** cada línea de pago `bac`/`lafise` entra a la cuenta bancaria asignada a su método y moneda en `metodo_pago_cuentas` (la edita solo `alvaro` en `/bancos`, acción `banco.metodo_pago`); sube `saldo_actual` en la moneda de la cuenta, guarda `pagos.cuenta_bancaria_id`, crea un `MovimientoBancario` `deposito` (`modulo_origen = pagos`) ligado al asiento `ING-`/`COB-`, y el asiento usa la `cuenta_contable_id` de esa cuenta. **Sin asignación, o con una cuenta inactiva o de otra moneda, el cobro se rechaza** (también al retener la venta); nunca se usa otra cuenta por defecto. La tarjeta entra por el total: la comisión del procesador se registra después como cargo (`CBA-*`, `6.9`). La anulación devuelve desde la misma cuenta (`retiro` ligado al `REV-`) y se rechaza si la cuenta no tiene fondos.
- COMISIÓN BANCARIA: toda comisión de transferencia va al gasto `6.9` "Comisiones y Cargos Bancarios" contra la cuenta bancaria que la cobra, dentro del mismo asiento `DEP-*` de la transferencia, y genera además un movimiento tipo `cargo`.
- Cargos/abonos bancarios directos (`/bancos/cargo`, `/bancos/abono`) crean movimiento + asiento `CBA-*`: cargo → DEBE cuenta de gasto/costo (default `6.9`); abono → HABER cuenta de ingreso (default `4.7` Intereses y Rendimientos). Validar el tipo de la cuenta contrapartida en el controlador, no confiar sólo en el formulario.
- CONCILIACIÓN BANCARIA: `ConciliacionBancaria` fotografía el arqueo contra el extracto. El teórico del extracto = saldo inicial conciliado (último extracto cerrado) + movimientos marcados. La conciliación SOLO se guarda cerrada con diferencia C$ 0.00: las diferencias se corrigen registrando el cargo/abono faltante, y lo pendiente con fecha vencida pasa a `en_transito` (cheques no presentados). Nunca auto-contabilizar la diferencia de una conciliación. Un extracto **sobregirado** (saldo negativo) se acepta y se concilia con la misma regla (fase 3, commit 17).
- **Toda salida de dinero indica su origen (fase 3, 2026-12-23).** Gasto de caja chica, gasto contable, retiro del propietario, compra de contado, abono a proveedor, adelanto a empleado, neto de nómina y devolución en efectivo por anulación salen de una **caja abierta** (por defecto la de quien registra) o de una **cuenta bancaria activa** elegida (nunca una por defecto). Se resuelven y bloquean con `OrigenFondosService` dentro de la transacción y **se rechazan sin fondos**, con el mismo cálculo del arqueo (`EfectivoTurnoService::esperadoNio`, `saldos_moneda` para USD, `saldo_actual` para bancos). Dejan rastro (`movimientos_caja` salida con `tipo` y documento, o `MovimientoBancario` `retiro` con saldo) ligado al asiento, que acredita la cuenta contable del origen real. Al revertir el documento, el dinero vuelve al mismo origen (misma caja si sigue abierta; si cerró, la caja abierta de quien revierte; sin ninguna, se rechaza). El abono de un empleado a su adelanto **entra** en la caja o cuenta indicada. Retiro en USD: `3.3` a la tasa oficial, caja a valor en libros, diferencia a `4.6`/`7.5`. El **cargo bancario directo conserva su aviso** de saldo negativo (`confirmar_saldo_negativo`). Anulación de una venta pagada en efectivo: si la caja del cobro sigue abierta, la devolución sale de ella (la anulación ya la retira del esperado, sin movimiento extra) pero exige ese efectivo; si cerró, sale de la caja abierta elegida (`caja_devolucion_id`), la del cajero o la de quien anula (`devolucion_anulacion`). Decisiones: `docs/DECISIONES-PENDIENTES.md` #21-#35.
- No borrar movimientos bancarios: se anulan o corrigen con movimiento y asiento de reversión, igual que el resto del libro.

### 5.8 Administración corporativa: clientes AR, servicios con precios y BOM dinámico (octubre 2026)

- LÍMITE DE CRÉDITO (CxC): una venta con `action=credito` (estado `emitida`) se bloquea con `ContabilidadException` si el cliente excede `credit_limit` (NULL = sin límite) o tiene facturas emitidas VENCIDAS (vencimiento = `created_at` + `credit_days`). La regla vive en `Cliente::motivoBloqueoCredito()` (dominio, no en la vista) y se evalúa en `VentaController` con `lockForUpdate()` DENTRO de la transacción para evitar carreras entre cajas. No saltarse esta guardia en flujos nuevos de crédito.
- DESCUENTO AUTOMÁTICO POR GRUPO: si el POS/API omite el campo `discount`, `VentaController` aplica el `discount_percent` del `customer_group` del cliente (reparto contable existente: DEBE `4.5` contra-ingreso). Un `discount` explícito (aunque sea 0) siempre prevalece sobre el grupo.
- AR DEL CLIENTE: el saldo pendiente es la suma de ventas `emitida` (`Cliente::saldoPendiente()`); las facturas vencidas se derivan de `credit_days`. No borrar clientes con facturas o citas: el controlador lo bloquea y el borrado físico de registros con historia financiera está prohibido por §5.3.
- VARIANTES DE PRECIO: `service_variants` define precios por tamaño/longitud (con duración opcional). El POS las envía en el carrito como `variant_id` y `VentaController` valida que la variante pertenezca al servicio facturado (rechazo con rollback total si no). `sale_details.service_variant_id` es FK `nullOnDelete`: eliminar una variante del catálogo NO rompe facturas históricas. El precio facturado vive siempre en `unit_price`; la variante es trazabilidad.
- CONSUMO REAL vs ESTÁNDAR (BOM): `service_formulas` es la receta ESTÁNDAR para márgenes; el consumo REAL se captura en el POS (editor por línea del carrito) y se persiste en `sale_detail_consumptions` (`quantity_standard` vs `quantity_actual`). `InventarioService::consumosDeDetalle()` usa los consumos guardados como ÚNICA fuente de verdad cuando existen, y la fórmula estándar como fallback; tanto el descuento como la REVERSIÓN de inventario pasan por ese método, por lo que la reversión es exacta aunque la fórmula del catálogo cambie a posteriori. Solo se aceptan insumos que pertenecen a la fórmula del servicio.
- COSTO DINÁMICO DE INSUMOS: `Articulo::mapaCostosActuales()` calcula el costo de compra actual como promedio ponderado de lotes ABIERTOS (`lotes.costo_unitario`), con fallback al último lote histórico; para fraccionables se divide por `total_volume` (costo por ml/oz). `Servicio::costoInsumos()`/`margenBruto()` valoran la receta estándar con ese costo. No sustituir el costo de lote por el precio de venta (`precio_c`): sobrestaría el costo.
- PLANTILLAS DE IMPUESTOS: `tax_templates` (Exento / IVA 15%) se enlaza al servicio como metadato fiscal; al asiento de venta aún NO le suma IVA. No contabilizar IVA desde esta fase sin rediseñar `ContabilidadService` (ingresos y catálogo `2.x`).
- CORRECCIÓN DE CUADRE (octubre 2026): en `ContabilidadService::desgloseIngresoVenta()` el HABER de ingresos (4.1/4.4) es el BRUTO. El descuento ya se registra como DEBE contra-ingreso `4.5`; si el HABER fuera neto, el descuento se restaba dos veces y el asiento descuadraba exactamente por el descuento (bug latente: ninguna prueba ejercitaba `discount > 0`). No regresar a `servicios_neto = bruto - descuento` en el HABER.

### 5.9 Cadena de Suministro y AP corporativas: kárdex inmutable, compras y COGS (octubre 2026)

- KÁRDEX INMUTABLE (`stock_ledger_entries`, modelo `StockLedger`): el inventario NO se edita. Todo cambio de stock físico genera un registro de entrada (compra/apertura/ajuste), salida (venta/merma/anulación de compra) o reversión con fecha, origen, referencia al documento, costo de valoración, valor con signo y SALDO CORRIDO (unidades, volumen para fraccionables y valor en C$). `StockLedger::registrar()` bloquea la última fila del artículo (`lockForUpdate()`) para serializar el saldo: debe ejecutarse DENTRO de la transacción del caso de uso. Medida primaria de valoración: VOLUMEN (ml) para fraccionables, UNIDAD para el resto. Los movimientos antiguos al ledger se documentan con el botón "Registrar saldo de apertura" (`POST /inventario/kardex/apertura`), que crea un registro real de apertura solo si el artículo no tiene movimientos; nunca reconstruir historia ficticia.
- COGS DICTADO POR EL LEDGER: en `ContabilidadService::desgloseIngresoVenta()` el costo de insumos (5.2) y de mercadería (5.1) se toma de las entradas `origen = venta` del `stock_ledger_entries` de esa venta (costo promedio del saldo PREVIO a la salida, es decir el costo real al momento de vender). Fallback al mapa `Articulo::mapaCostosActuales()` solo si la venta no tiene kárdex. NUNCA regresar a valorar el COGS con `precio_c` (era precio de venta, no costo) ni recalcular con el promedio de lotes POST-consumo (descuadra kárdex y asiento: el ledger registró el valor con el saldo previo).
- CICLO DE COMPRA (`CompraService::registrarFactura`, dueño de la transacción): factura de compra (`purchase_invoices` + `purchase_invoice_lines`) → inventario físico y costo promedio móvil → lotes FIFO con caducidad enlazados a su línea (`lotes.purchase_invoice_line_id`) → kárdex → CxP si es a crédito (vencimiento = fecha + `providers.credit_days`) → asiento `COM-*`. DESCUENTO Y GASTOS DE ENVÍO se reparten proporcionalmente entre las líneas (factor landed) y se capitalizan al costo unitario final: el valor del kárdex/lotes SIEMPRE cuadra con el DEBE de inventario. Corrección de redondeo del landed se aplica a la línea de mayor valor.
- ASIENTO DE COMPRA `COM-*`: DEBE inventario (`1.1.4` reventa no fraccionable / `1.1.5` insumos y fraccionables, mismo criterio que las salidas contables) + DEBE `1.1.7` IVA Crédito Fiscal (si la compra trae impuesto); HABER `2.1.1` Proveedores (crédito) o `1.1.1`/`1.1.2.1` (contado). El método anterior `contabilizarCompraInventario` (ref time(), sin CxP desglosada) fue ELIMINADO; no revivir rutas de compra que omitan factura, kárdex o CxP.
- ANULACIÓN DE COMPRA (`CompraService::anularFactura`, §5.3 reversión sin borrado): bloqueada si la CxP tiene abonos o si los lotes de la compra ya tuvieron consumos o el stock resultante sería negativo; si procede, revierte inventario/lotes (agotados, conservados como auditoría), registra salida en kárdex valorada al costo landed, marca la CxP `anulada` (enum ampliado) y genera asiento espejo `REINV-COM-*`. La factura nunca se borra.
- MERMA AL COSTO REAL: el descuento físico, lotes FIFO, kárdex y valor de la merma los resuelve `InventarioService::registrarMerma()` (MermaController ya no calcula valores ni toca stock por su cuenta). El valor va al gasto `6.8` al costo de valoración, NUNCA al precio de venta. Nota: la cuenta `6.8` solo existía si el catálogo estaba sembrado al migrar; `CuentasComplementariasSeeder` la asegura de forma idempotente.
- INTEGRIDAD DE INVENTARIO: los insumos NO fraccionables dentro de una fórmula (BOM) se consumen por UNIDADES (el bucle de volumen anterior drenaba toda la existencia); la reversión es el espejo exacto del descuento (volumen ↔ ml, unidades ↔ unidades). `CompraService` rechaza comprar artículos `type = servicio`.
- GUARDIA DE BORRADO DE PROVEEDORES (§5.3): no se puede eliminar un proveedor con CxP abiertas, historial de CxP, facturas de compra o artículos vinculados.
- PAGOS DE COMPRA (contado): la salida de caja/banco se registra contablemente en el asiento de compra, pero el flujo NO valida fondos disponibles de la bóveda (igual que el flujo legacy que reemplazó); si se exige control de disponibilidad, integrarlo vía `FondosService` explícitamente.

### 5.10 Dashboard Gerencial BI (Centro de Mando) y metas dinámicas (octubre 2026)

- ÚNICA FUENTE DE LA VERDAD: el financiero del dashboard se lee EXCLUSIVAMENTE del Libro Mayor vía `DashboardService` (`detalle_asientos`), con el MISMO criterio que `ContabilidadController::resultados`: se excluyen SIEMPRE los asientos `modulo_origen = 'cierre_fiscal'`, solo participan cuentas `permite_movimiento = true` de tipo `ingreso`, `costo` o `gasto`, y la convención de signo es ingreso = HABER - DEBE y costo/gasto = DEBE - HABER. **Fase B (2026-12-23): la clase sale de `cuentas_contables.tipo`, nunca del primer dígito del código** (`App\Support\ClaseCuenta`, en panel, Estado de Resultados, Balance General, cierre fiscal, formulario de gasto y caja chica). El signo es el de la clase, no el de la naturaleza: las cuentas de naturaleza contraria (`4.5`, `3.3`, una depreciación acumulada) restan dentro de su grupo. «Otros egresos» = cuentas de tipo `gasto` bajo el grupo `grupo_otros_egresos` de `config/cuentas.php` (hoy `7`), con total propio fuera de los gastos de operación. El Balance General suma en centavos enteros. Equivalencia fijada por `ClasificacionPorTipoTest`. Así el panel coincide al 100% con el Estado de Resultados: ventas anuladas restan por su espejo `REV-*`, mermas (6.8) y diferenciales (7.5) pesan en gastos, y las compras de inventario (activo 1.1.x) JAMÁS se confunden con COGS. No regresar a sumas de `sales` menos egresos de caja chica (ignoraba reversiones, mermas y depreciaciones).
- COBROS POR MÉTODO DESDE EL LEDGER: el donut "Cobros por Método" agrupa el DEBE neto (`debe - haber`) de las cuentas de fondos `1.1.1`/`1.1.1.2` (Efectivo), `1.1.2.1` (LAFISE) y `1.1.2.2` (BAC) dentro de asientos `modulo_origen = 'ventas'`. Las ventas a crédito (CxC) no cuentan hasta su cobro (`COB-*`); es coherente con `Venta::efectivoNioNeto()` del arqueo. Solo el ranking de servicios (unidades/monto por línea, `sale_details`) y los recuentos operativos (agenda, stock crítico) quedan fuera del ledger, porque el mayor no los desagrega.

## 6. Autorización, RBAC y control de transacciones

### 6.0 Reglas de RBAC y de rutas protegidas

- **REESTRUCTURACIÓN RBAC (octubre 2026)**: Se crea el rol supremo **"Álvaro" (Propietario)** con bypass global a cualquier ruta, incluida toda la contabilidad. El rol **"Administrador" (operativo)** se enfoca en gestión operativa (inventario, RRHH, caja, proveedores, servicios, respaldos) y **SE LE PROHÍBE el acceso a submódulos de Contabilidad** (Libro Diario, Libro Mayor, Estado de Resultados, Cierres Fiscales, Catálogo, Asientos Manuales, Periodos). El rol **"Contador" (Auditoría Financiera)** tiene acceso completo al bloque financiero. El middleware `RoleMiddleware` (firma variádica) implementa: `alvaro` = bypass global; `contador` + `alvaro` = contabilidad y retiros del propietario; `admin` + `contador` = bancos, CxP, reportes; `recepcion` + `contador` + `admin` = POS, caja, adelantos, mesa de cambio. **Fase A (2026-12-20):** la matriz vigente y sus excepciones (D1-D5) están en §6.0 y en la tabla de §6.3.
- CORRECCIÓN CRÍTICA (octubre 2026): `RoleMiddleware` ahora tiene firma variádica `handle(..., string ...$roles)`. Laravel entrega `role:admin,contador` como argumentos separados, y la firma antigua `string $roles` sólo leía el PRIMER rol: el contador era bloqueado en todas las rutas multi-rol (incluida `role:recepcion,contador`) aunque estuviera listado. No regresar a la firma de un solo parámetro.
- `role:alvaro,contador` agrupa el bloque contable exclusivo: contabilidad (diario, gasto, mayor, resultados, balance), catálogo de cuentas, asientos manuales, periodos y cierre fiscal. `role:admin,contador` agrupa operación financiera diaria: bancos, cuentas por pagar y reportes. **Retiros del propietario (D1):** grupo propio `role:alvaro,contador`; `admin` recibe 403. `role:recepcion,contador,admin` agrupa POS/ventas, adelantos, arqueo y mesa de cambio; la anulación de venta (`POST /ventas/{id}/anular`) es `role:admin,recepcion` (alvaro por bypass; el contador no anula, D5) y además exige el PIN de un supervisor. Caja chica (`/caja-chica`, `/caja-chica/gasto`) tiene su propio grupo `role:recepcion,admin,contador,alvaro` (D10, A10: Álvaro decidió que recepción la usa); cada gasto exige el PIN de un autorizador en modo estricto, nunca el propio, y recepción no se vuelve responsable de la caja. `POST /sales/bill-appointment/{cita}` queda en `role:recepcion,admin` dentro del grupo de caja (D13: el contador no factura citas). `role:admin` conserva RRHH (empleados, ausencias, turnos, propinas), la escritura de nómina (wizard, procesar, estructuras, anular), la escritura de inventario y compras, proveedores, fórmulas/servicios, grupos de clientes y respaldos. **Excepción D4:** un grupo `role:admin,contador` de solo lectura expone al contador la nómina (`/nomina`, estructuras, corridas, colillas y colilla legacy) y el inventario (`/inventario`, kárdex con exportaciones, alertas de caducidad, `GET /mermas`, `GET /compras/{id}`); el contador no entra a `/nomina/wizard`, a `/inventario/comprar`, a proveedores ni a RRHH. **Agenda (D2):** lectura (`/agenda`, `GET /api/appointments`) para `alvaro`, `admin`, `recepcion` y `estilista` (ve todas las citas); escritura para `alvaro`, `admin` y `recepcion`; el contador no tiene acceso. **Clientes (D3):** web y `/api/clients` para `alvaro`, `admin` y `recepcion` (recepción solo contacto; el servidor ignora `customer_group_id`, `credit_limit` y `credit_days` sin responder 403); borrar solo `alvaro` y `admin`; `estilista` y `contador` sin módulo. **Asistencia (D4):** `GET|POST /asistencia` y `POST /asistencia/salida` para `alvaro`, `admin`, `recepcion` y `estilista`; el contador no (S4: marcan a otros `alvaro`, `admin` y `recepcion`). **Dashboard `/` y `/panel/api/datos|movimientos`:** `alvaro` y `contador`; `POST /panel/api/meta` sigue `role:admin`. Inicio por rol: `Usuario::rutaInicio()` (`alvaro` y `contador` `/`, `admin` `/bancos`, `recepcion` `/pos`, `estilista` `/agenda`).
- `RoleMiddleware` permite siempre al usuario cuyo campo `role` sea `alvaro`, incluso si la ruta enumera otros roles. Al cambiar permisos, evaluar explícitamente ese bypass.
- La migración de octubre 2026 (`2026_10_26_000001_seguridad_rbac_aprobaciones`) amplía `users.role` con `alvaro`; el enum y la tabla `roles` deben permanecer sincronizados (seeder `RoleSeeder` incluye 'Álvaro (Propietario)', 'Administrador', 'Contador', 'Recepción / Caja', 'Estilista').

### 6.1. Doble Confirmación por PIN (Supervisor Override) — octubre 2026

**Objetivo**: Acciones críticas de caja y finanzas requieren autorización mediante PIN de 4-6 dígitos (hasheado con `Hash::make()`) almacenado en `users.pin_seguridad`. El PIN lo define la administración al crear/editar el perfil del usuario.

**Implementación**:
- **Trait reutilizable (fase D)**: `App\Traits\AutorizaPinSupervisor::autorizarAccion(Request $request, string $accion, array $contexto = []): Autorizacion`. Valida el PIN según la política de la acción en `config('bitacora.pin')` (`propio`: vale también el PIN del solicitante; `exento_alvaro`: Álvaro no teclea PIN) contra los roles de `config('salon.seguridad.roles_supervisor')` (**DOC-01:** `['alvaro']`; `admin` no es supervisor) más los delegados de `accion_autorizadores`. Devuelve solicitante, autorizador y modo (`pin_autorizador`, `pin_propio`, `sin_pin_propietario`). El antiguo `autorizarPin()` se retiró.
- **Bitácora**: tabla `bitacora_acciones`, inmutable (el modelo lanza excepción al actualizar o borrar). `BitacoraService::registrar()` se llama dentro de la transacción de la acción: si hay rollback, desaparece con ella. Un PIN equivocado registra `pin_fallido` **antes** de la transacción para sobrevivir. Guarda valores antes/después que entrega el llamador, enmascarados con `LogSeguro`; nunca un PIN. Las claves de `config('bitacora.acciones')` llevan punto: leer el arreglo completo, no `config('bitacora.acciones.venta.anular')`. En MySQL el JSON reordena claves: en pruebas, `assertEquals`.
- **Rate limiting**: 5 intentos fallidos por minuto por usuario (llave `pin-supervisor:{userId}`).
- **Auditoría**: cada uso exitoso queda en la bitácora (ver arriba) y, además, en `Log::info` con usuario, autorizador, rol y ruta (sin el PIN). Detalle de la fase D en `docs/REQUISITOS-Y-DECISIONES.md` §3.
- **Diálogo único Alpine.js**: componente `dialogoSistema` (`resources/js/dialogo.js`, vista `components/dialogo.blade.php`, incluido en `layouts/app.blade.php`; reemplaza al antiguo `pinAutorizacion`, al modal de confirmación y a los `alert/confirm/prompt` nativos, que ya no deben usarse: `DialogoUnicoTest` lo vigila). El PIN se pide con el evento `open-pin` `{ mensaje?, form?, callback? }` o `Dialogo.pin(...)`; además `Dialogo.aviso`, `Dialogo.confirmar`, `Dialogo.motivo` (devuelven una promesa) y los formularios con `data-dialogo-motivo` / `data-dialogo-confirmar`. No cambia ninguna validación del servidor.

- PIN de autorizador, nunca el propio: `venta.anular`, `producto.eliminar`, `caja.abrir` (también Álvaro teclea el suyo, D7), `caja_chica.gasto` (D10), `aprobacion.venta`, `aprobacion.compra`.
- `descuento.manual`: un `discount` explícito mayor que cero exige motivo y PIN de autorizador; Álvaro queda exento del PIN, no del motivo. El descuento automático del grupo no cuenta.
- `caja.cerrar`: acepta el PIN propio; un cierre con diferencia exige motivo.
- Sin PIN pero con motivo y bitácora: `asiento.manual` y `asiento.reversar` (motivo distinto del concepto; el cuadre se compara en centavos exactos), `inventario.merma`, `inventario.apertura`; y `cita.estado` (cada cambio de estado, sin motivo).
- Pendiente (fuera de esta entrega): la rama de cierre con fondo prospectivo (`CashRefundFunds`) y el cierre de período aún no escriben bitácora.

**Configuración**: `config/salon.php` → `seguridad.roles_supervisor` y `aprobaciones.roles_supervisor` (**Corrección DOC-01:** ambos son `['alvaro']`, `config/salon.php:29,48`; antes decía `['alvaro', 'admin']`).

### 6.2. Flujo de Pre-Aprobación de Transacciones Sensibles — octubre 2026

**Objetivo**: Operaciones sensibles (ventas/compras sobre umbrales configurables o flag explícito) se RETIENEN en estado `pendiente_aprobacion` SIN contabilizar, SIN mover inventario, SIN registrar libro de pagos, SIN mover divisas, SIN generar comisiones. Solo un supervisor (hoy solo Álvaro; **Corrección DOC-01**) las despacha a contabilidad tras doble confirmación por PIN.

**Estados y campos**:
- **Ventas** (`sales`): nuevo estado `pendiente_aprobacion` (constante `Venta::ESTADO_PENDIENTE_APROBACION`). Campos de auditoría: `aprobada_at`, `aprobada_por` (FK users). `payload_aprobacion` (JSON) guarda el libro de pagos original (`payments[]`, `change_currency`) para ejecutarlo íntegro al aprobar.
- **Compras** (`purchase_invoices`): enum `estado` ampliado con `pendiente_aprobacion` (default `registrada`). Campos de auditoría: `aprobada_at`, `aprobada_por` (FK users). Las líneas se crean pero no tienen efectos físicos hasta aprobar.

**Umbrales**: `config('salon.aprobaciones.monto_venta')` y `monto_compra` (en C$; **Corrección DOC-01:** el default vigente es `monto_venta = 1` y `monto_compra = 10000`, `config/salon.php:46-47`, y 0 desactiva el umbral). En ventas, los roles supervisores (hoy solo `alvaro`) están exentos del umbral; en compras el umbral aplica a cualquier creador. Flag explícito `requiere_aprobacion` en el request fuerza la retención siempre.

**Servicios y controladores**:
- `AprobacionService`: lógica de decisión (`requiereAprobacionVenta`, `requiereAprobacionCompra`), cola de pendientes (`pendientes()`), aprobación (`aprobarVenta` ejecuta inventario + libro de pagos + asiento + comisiones), rechazo (`rechazarVenta` marca `anulada` con motivo, sin reversión porque nunca tuvo efectos).
- `CompraService::registrarFactura` acepta `requiere_aprobacion`; `aprobarFactura`/`rechazarFactura` delegan en `AprobacionController`.
- `VentaController::store` y `facturarCita` evalúan `AprobacionService::requiereAprobacionVenta` y crean la venta en `pendiente_aprobacion` con `payload_aprobacion`.
- `AprobacionController`: expone `index` (vista `aprobaciones.index`), `aprobarVenta`, `rechazarVenta`, `aprobarCompra`, `rechazarCompra` — **todas con doble confirmación por PIN (modo estricto)**.

**Vista**: `resources/views/aprobaciones/index.blade.php` con tabla de ventas/compras retenidas, botones Aprobar/Rechazar que disparan el modal PIN global, y modal de motivo obligatorio para rechazo.

**Rutas**: `GET /aprobaciones` (`aprobaciones.index`), `POST /aprobaciones/venta/{id}/aprobar`, `POST /aprobaciones/venta/{id}/rechazar`, `POST /aprobaciones/compra/{id}/aprobar`, `POST /aprobaciones/compra/{id}/rechazar` — grupo `role:alvaro` (**Corrección DOC-01:** antes decía `role:alvaro,admin`; ver `routes/web.php:276`).

### 6.3. Reestructuración RBAC: Rol Supremo "Álvaro" y Administrador Operativo — octubre 2026

**Cambios en `RoleSeeder`**:
```php
Rol::create(['name' => 'Álvaro (Propietario)']);  // ID 1 - bypass global
Rol::create(['name' => 'Administrador']);         // ID 2 - operativa, SIN contabilidad
Rol::create(['name' => 'Contador']);              // ID 3 - auditoría financiera completa
Rol::create(['name' => 'Recepción / Caja']);      // ID 4 - POS, caja, adelantos
Rol::create(['name' => 'Estilista']);             // ID 5 - agenda, servicios, portal
```

**Cambios en `UserSeeder`**: Crea usuarios para cada rol con emails y contraseñas distintas. El propietario (`admin@salon.com`) queda con `role='alvaro'`.

**Migración** (`2026_10_26_000001_seguridad_rbac_aprobaciones`):
- Añade `pin_seguridad` nullable a `users`.
- Amplía enum `users.role` a `('alvaro','admin','estilista','recepcion','contador')`.
- Crea rol 'Álvaro (Propietario)' en tabla `roles` y migra usuario `admin@salon.com` a `role='alvaro'`.
- Añade `aprobada_at`, `aprobada_por`, `payload_aprobacion` a `sales`.
- Añade `pendiente_aprobacion` a enum `purchase_invoices.estado` y `aprobada_at`, `aprobada_por` a `purchase_invoices`.

**Matriz de accesos resultante**:

| Módulo / Ruta | alvaro | contador | admin | recepcion | estilista |
|---|---|---|---|---|---|
| Contabilidad (diario, mayor, resultados, balance, catálogo, asientos, periodos, cierre) | ✅ | ✅ | ❌ 403 | ❌ 403 | ❌ 403 |
| Bancos, CxP, Reportes (D1) | ✅ | ✅ | ✅ | ❌ 403 | ❌ 403 |
| Retiros del propietario (D1: `admin` ya no entra) | ✅ | ✅ | ❌ 403 | ❌ 403 | ❌ 403 |
| POS, Ventas, Historial, Arqueo, Adelantos, Mesa de Cambio | ✅ | ✅ | ✅ | ✅ | ❌ 403 |
| Anular venta (D5: ruta `admin,recepcion` más PIN de supervisor; el contador no) | ✅ | ❌ 403 | ✅ | ✅ | ❌ 403 |
| Caja Chica (D10, A10: ruta `recepcion,admin,contador,alvaro`; cada gasto con PIN de autorizador) | ✅ | ✅ | ✅ | ✅ | ❌ 403 |
| Inventario, Compras, Proveedores, Mermas, Kárdex, Fórmulas, Servicios, Respaldos (escritura) | ✅ | ❌ 403 | ✅ | ❌ 403 | ❌ 403 |
| Inventario, Kárdex y exportaciones, alertas de caducidad, `GET /mermas` y `GET /compras/{id}` (D4: solo lectura del contador; sin proveedores ni compras) | ✅ | ✅ (lectura) | ✅ | ❌ 403 | ❌ 403 |
| RRHH, Empleados, Turnos, Ausencias, Propinas, Nómina (wizard, procesar, estructuras, anular) | ✅ | ❌ 403 | ✅ | ❌ 403 | ❌ 403 |
| Nómina: corridas, colillas, estructuras y colilla legacy (D4: solo lectura del contador; sin `/nomina/wizard`) | ✅ | ✅ (lectura) | ✅ | ❌ 403 | ❌ 403 |
| Aprobaciones Pendientes (**Corrección DOC-01:** `admin` ya no entra, la ruta es `role:alvaro`) | ✅ | ❌ 403 | ❌ 403 | ❌ 403 | ❌ 403 |
| Agenda y `/api/appointments`: lectura (D2; el estilista ve todas las citas) | ✅ | ❌ 403 | ✅ | ✅ | ✅ |
| Agenda: crear, mover, editar y borrar (D2; el borrado con bitácora queda para la fase D) | ✅ | ❌ 403 | ✅ | ✅ | ❌ 403 |
| Clientes: ver, crear y editar (D3; recepción solo contacto) | ✅ | ❌ 403 | ✅ | ✅ | ❌ 403 |
| Clientes: borrar y `POST /clientes/grupos` (D3) | ✅ | ❌ 403 | ✅ | ❌ 403 | ❌ 403 |
| Asistencia: `/asistencia` y `/asistencia/salida` (D4; marcan a otros `alvaro`, `admin`, `recepcion`; el resto solo la propia) | ✅ | ❌ 403 | ✅ | ✅ | ✅ |
| Portal Colaborador, Notificaciones | ✅ | ✅ | ✅ | ✅ | ✅ |

**Tests actualizados**: `AccesoFinanzasContadorTest` (ahora usa usuarios `alvaro`, `admin`, `contador`, `recepcion` y verifica que `admin` NO accede a contabilidad), `CatalogoCuentasTest` y `ContabilidadVistasTest` (usan usuario `contador` para rutas contables).


#### 6.4.2. Umbral de Aprobación Activado por Defecto
- **config/salon.php**: `aprobaciones.monto_venta` cambiado de `0` a `1` (C$), `monto_compra` a `10000`. Esto hace que **cualquier venta de mostrador por un rol no supervisor (recepcion) quede en `pendiente_aprobacion`** automáticamente, requiriendo PIN de Álvaro para despachar a contabilidad (**Corrección DOC-01:** el administrador ya no es supervisor).
- Solo el rol supervisor `alvaro` sigue exento del umbral (`config/salon.php:48`).


#### 6.4.7. Flujo de Pre-Aprobación Obligatorio para Ventas (noviembre 2026)
- **Objetivo**: TODA venta de mostrador (rol `recepcion` / `estilista` / `contador`) queda **retenida en `pendiente_aprobacion`** al confirmar el pago. NO se descuenta inventario, NO se registra libro de pagos, NO se mueven divisas, NO hay comisiones y NO hay asiento contable hasta que **Álvaro (Propietario)** la apruebe.
- **Configuración** (`config/salon.php`):
  - `aprobaciones.monto_venta = 1` (C$) → cualquier venta ≥ 1 C$ se retiene
  - `aprobaciones.roles_supervisor = ['alvaro']` → SOLO Álvaro está exento (sus ventas no se retienen)
  - `seguridad.roles_supervisor = ['alvaro']` → SOLO Álvaro puede autorizar con PIN
- **Flujo en POS** (`resources/views/sales/pos.blade.php`):
  1. Usuario (recepcion) arma el carrito y hace clic en "Proceder al Pago"
  2. Completa el modal de checkout (método, moneda, montos)
  3. Al confirmar, el backend crea la venta con `status = 'pendiente_aprobacion'` y guarda el `payload_aprobacion` con los pagos
  4. El frontend detecta `data.pendiente_aprobacion` y muestra: **"Factura hecha con éxito, a espera de la confirmación del gerente para realizar la venta y guardarla en contabilidad."**
  5. NO se abre el ticket, NO se afecta caja/contabilidad
  6. Álvaro entra a **Aprobaciones Pendientes** (`/aprobaciones`, solo visible para él), ingresa su PIN y aprueba
  7. Al aprobar (`AprobacionService::aprobarVenta`): se ejecuta inventario, libro de pagos, divisas, asiento contable y comisiones; la venta pasa a `pagada`
- **Rutas y acceso** (`routes/web.php`): grupo `role:alvaro` para `/aprobaciones/*` (antes `role:alvaro,admin`)
- **Menú** (`layouts/app.blade.php`): "Aprobaciones Pendientes" solo visible para rol `alvaro`
- **Archivos modificados**:
  - `config/salon.php` (umbral y roles)
  - `resources/views/sales/pos.blade.php` (manejo de respuesta `pendiente_aprobacion` en `checkout()` y `enviarCredito()`)
  - `routes/web.php` (middleware `role:alvaro` para aprobaciones)
  - `resources/views/layouts/app.blade.php` (visibilidad menú solo `alvaro`)

