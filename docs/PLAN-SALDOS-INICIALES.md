# Plan de saldos iniciales y asiento de apertura

Fecha: 2026-12-22. Estado: **plan, sin código.** Motivo: desde el arqueo por sesión toda salida valida fondos y una caja abre heredando el último cierre; sin saldos iniciales los pagos se rechazan (orden del propietario, `PLAN-ACTIVO.md`, fase de entrega punto 7). Se carga **después** del bloque C (con los códigos oficiales) y **antes** de operar.

## 1. Principios

- Un único **asiento de apertura** (`APE-00001`, `tipo_asiento = apertura`, fecha del primer día de operación, período abierto), cuadrado en centavos, con contrapartida en patrimonio (`3.1.1` Aportaciones del dueño o la que indique el contador).
- Cada saldo operativo (banco, caja, lote de inventario, CxC, CxP) se crea **con su documento** y queda ligado al asiento: nunca un saldo sin documento ni un asiento sin detalle.
- Todo en una transacción por bloque; el comando es idempotente (si `APE-00001` existe, no repite nada) y deja una fila en la bitácora (`apertura.saldos`, acción nueva con motivo y prueba).
- Solo lo carga `alvaro` (o el contador con su autorización); queda en la bitácora con quién lo pidió.

## 2. Qué se carga y de dónde sale

| Bloque | Dato de entrada | Efecto operativo | Línea del asiento |
|---|---|---|---|
| Bancos | Saldo según extracto al corte, por cuenta y moneda | `cuentas_bancarias.saldo_actual` + `movimientos_bancarios` tipo `apertura` | DEBE cuenta contable de la cuenta bancaria (USD valorado a la tasa oficial del corte) |
| Cajas | Conteo físico NIO y USD del fondo | Un **cierre de apertura** (`cash_sessions` cerrada, `origen = apertura`) para que la primera caja lo herede sin diferencia; USD en `saldos_moneda` con su costo | DEBE efectivo NIO / efectivo USD |
| Inventario | Conteo por artículo: cantidad y costo unitario | Lote FIFO + `stock_ledger_entries` tipo `apertura` con `StockLedger::registrar()` (ya existe la apertura de kárdex: reutilizarla) | DEBE inventario de productos / de insumos por el costo |
| Clientes | Facturas pendientes por cliente: número, fecha, vencimiento, saldo | Documento CxC de apertura por factura (no una venta: sin inventario ni comisión) | DEBE cuentas por cobrar |
| Proveedores | Facturas pendientes por proveedor | Factura de compra de apertura sin inventario (`CompraService` con bandera de apertura) | HABER cuentas por pagar |
| Patrimonio | Diferencia | — | HABER (o DEBE) `3.1.1` |

## 3. Pasos (un commit por paso, prueba roja antes y verde después)

1. Prueba de punta a punta: con un catálogo sembrado, cargar un ejemplo de cada bloque; el asiento cuadra, cada saldo operativo coincide con su línea, la primera caja abre sin diferencia, una venta con tarjeta y un pago a proveedor pasan la validación de fondos.
2. Plantilla xlsx/CSV por bloque (códigos y números de cuenta como texto) y validación previa (sin escribir) que lista errores.
3. Comando `apertura:cargar --validar` (solo lectura) y `apertura:cargar --aplicar` (con confirmación y respaldo previo).
4. Acción de bitácora `apertura.saldos` en `config/bitacora.php` y en `BitacoraCoberturaRutasTest` si se expone por ruta.
5. Documentar en `ARQUITECTURA.md` y en la guía de instalación del salón.

## 4. Decisiones abiertas (anotadas en `DECISIONES-PENDIENTES.md`)

- Contrapartida del patrimonio (`3.1.1` frente a `3.1.3`): la decide el contador.
- Tasa de valoración de los USD de apertura: tasa oficial del día del corte (propuesta conservadora).
- Si la apertura de caja se hace por cierre de apertura (propuesto) o por transferencia banco → caja (alternativa ya documentada en `PLAN-ACTIVO.md`).
