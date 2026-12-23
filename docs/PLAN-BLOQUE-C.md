# Plan del bloque C: catálogo oficial (pasos 5 + 8 del Plan A)

Fecha: 2026-12-22; tabla del §2 rehecha el 2026-12-23 (fase D). Estado: **plan, sin código.** Fuentes: `docs/RESPUESTAS-CONTADOR.md` y `docs/Catalogo de cuentas propuesta corregida.xlsx` (leído el 2026-12-22 con los códigos **como texto**, `getFormattedValue`: `6.10` no es `6.1`). Depende de que el bloque B esté terminado (la clasificación ya no usa prefijos). **Pendiente el visto bueno del contador a la propuesta corregida** (`2.1.5` Impuestos por Pagar y siguientes).

## 1. Reglas

- Los códigos se manejan **siempre como texto** (en el JSON, en el seeder, en las pruebas y en la lectura del xlsx). Nunca `float`/`number`: `6.10` y `6.1` son cuentas distintas.
- El reemplazo es **por clave semántica** de `config/cuentas.php` (`caja_usd`, `propinas_custodia`, `retiros_propietario`…), nunca buscar y reemplazar códigos: `1.1.1.2` y `1.1.1.3` cambian de significado.
- Una cuenta con subcuentas es agrupadora y no recibe movimientos (validarlo en `ContabilidadService` al asentar).
- Los montos de las pruebas no se tocan; solo cambia la columna de código (tabla de mapeo de la caracterización).
- Un solo despliegue para 5 + 8 (D5 del Plan A).

## 2. Mapeo de claves (actual → propuesta corregida)

Tabla rehecha el 2026-12-23 (fase D) **desde las 33 claves de `config/cuentas.php`**, una fila por clave, sin escribir nada de memoria. Fuentes: el «actual», con su nombre, sale del catálogo de `salon_erp` (solo `SELECT`); el «oficial», de `Catalogo de cuentas propuesta corregida.xlsx` leído como texto con `getFormattedValue`; el destino de cada clave, de `RESPUESTAS-CONTADOR.md`. La tabla anterior se escribió de memoria y tenía cinco errores: sueldos aparecía sin código actual (es `6.7` → `6.1`), retenciones como `2.1.4.x` (es `2.1.5` → `2.1.4.2`), IVA crédito como cuenta nueva (es `1.1.7` → `1.1.8`), adelantos como «actual» (es `1.1.6` → `1.1.7`) y productos como `4.2` → `4.2` (es `4.4` → `4.2`).

**«Cambia de significado» (⚠)** quiere decir que el código actual de la clave **sigue existiendo en el oficial con otro concepto**. Si el catálogo cambiara y `config/cuentas.php` no, esa clave seguiría resolviendo **sin error** y contabilizaría en una cuenta ajena. Por eso el reemplazo es por clave y en un solo despliegue. **Desaparece** quiere decir que el código actual no existe en el oficial: la clave fallaría con error, sin riesgo silencioso.

| # | Clave | Actual (nombre en `salon_erp`) | Oficial (nombre en el xlsx) | ¿El código actual cambia de significado? | Quién la usa / nota |
|---|---|---|---|---|---|
| 1 | `caja` | `1.1.1` Caja General / Caja Chica (con movimiento) | `1.1.1.2` Efectivo en córdobas | ⚠ **Sí**: `1.1.1` pasa a **agrupadora** (Caja General) y no admite movimientos | Cobros y vueltos NIO, cierre de caja, `OrigenFondosService`, nómina, panel |
| 2 | `caja_usd` | `1.1.1.2` Caja Dólares (USD) | `1.1.1.3` Efectivo en dólares | ⚠ **Sí**: `1.1.1.2` pasa a ser **efectivo en córdobas** | Cobros y vueltos USD, mesa de cambio, salidas en USD |
| 3 | `bancos` | `1.1.2` Bancos (sin movimiento) | `1.1.2` Bancos (agrupadora) | No | Solo la venta heredada en USD sin libro de pagos la debita (`ContabilidadService:316`, hallazgo FIN-05). Con la validación de agrupadoras (paso 4) esa venta se rechazará |
| 4 | `banco_lafise` | `1.1.2.1` Banco Lafise | `1.1.2.1` LAFISE cta. 117073974 córdobas | No | Banco de reserva de las rutas heredadas de `ContabilidadService` cuando no llega un origen (compra de contado, abonos CxP/CxC, retiro, nómina antigua; desde la fase 3 los flujos vigentes pasan la cuenta del origen elegido), `FondosService`, panel |
| 5 | `banco_bac` | `1.1.2.2` Banco BAC | `1.1.2.5` BAC cta. 363304247 córdobas | ⚠ **Sí**: `1.1.2.2` pasa a ser **LAFISE dólares** | Panel, `BancoController`. Ver la nota de bancos al pie |
| 6 | `banco_bac_usd` | `1.1.2.3` Banco BAC Dólares (USD) | `1.1.2.6` BAC cta. 371137712 dólares | ⚠ **Sí**: `1.1.2.3` pasa a ser **BANPRO córdobas** | `BancoController`. Ver la nota de bancos |
| 7 | `banco_lafise_usd` | `1.1.2.4` Banco Lafise Dólares (USD) | `1.1.2.2` LAFISE cta. 130299025 dólares | ⚠ **Sí**: `1.1.2.4` pasa a ser **BANPRO dólares** | `BancoController`. Ver la nota de bancos |
| 8 | `cxc_clientes` | `1.1.3` Cuentas por Cobrar | `1.1.3` Cuentas por Cobrar | No | Ventas a crédito y abonos |
| 9 | `inventario_mercaderia` | `1.1.4` Inventario de Productos | `1.1.4` Inventario de Productos | No | Compras, ventas, mermas, anulación |
| 10 | `inventario_insumos` | `1.1.5` Inventario de Insumos | `1.1.5` Inventario de Insumos | No | Compras, consumos, mermas, anulación |
| 11 | `iva_credito` | `1.1.7` IVA Crédito Fiscal (Compras) | `1.1.8` IVA crédito fiscal | ⚠ **Sí**: `1.1.7` pasa a ser **adelanto de salario** | Compras `COM-*` |
| 12 | `caja_propinas_custodia` | `1.1.1.3` Propinas en Custodia | `1.1.1.4` Propinas en custodia | ⚠ **Sí**: `1.1.1.3` pasa a ser **efectivo en dólares** | Propinas `PRO-*`, nómina `NOM-*` |
| 13 | `anticipos_empleados` | `1.1.6` Adelantos de Salario | `1.1.7` adelanto de salario | ⚠ **Sí**: `1.1.6` pasa a ser **Faltante en Caja** | Adelantos, cuotas en nómina |
| 14 | `proveedores` | `2.1.1` Cuentas por Pagar Proveedores | `2.1.1` Cuentas por Pagar a Proveedores | No | Compras a crédito, abonos CxP |
| 15 | `retenciones_por_pagar` | `2.1.5` Retenciones por Pagar (INSS/IR) | `2.1.4.2` retenciones y aportes por pagar | ⚠ **Sí**: `2.1.5` pasa a ser **Impuestos por Pagar** (agrupadora; pendiente el visto bueno del contador) | Nómina |
| 16 | `propinas_por_pagar` | `2.1.6` Propinas por Pagar | `2.1.4.3` Propinas por pagar | Desaparece (`2.1.6` no existe en el oficial) | Propinas, nómina |
| 17 | `ingreso_servicios` | `4.1` Ingresos por Servicios de Peluquería | `4.1` Ingresos por Servicios | No (solo cambia el nombre) | Ventas. **Cambio de funcionamiento 2:** cursos (`4.3`) y clases VIP (`4.4`) necesitan claves nuevas |
| 18 | `ingreso_productos` | `4.4` Venta de Productos | `4.2` Ingresos por Venta de Productos | ⚠ **Sí**: `4.4` pasa a ser **Clases VIP** (y `4.2`, hoy Servicios de Estética, pasa a productos) | Ventas de productos |
| 19 | `descuentos_ventas` | `4.5` Descuentos sobre Ventas (deudora) | `4.5.2` descuentos y devoluciones sobre ventas (deudora) | ⚠ **Sí**: `4.5` pasa a **agrupadora** Otros Ingresos | Ventas con descuento (el descuento va al DEBE de esta cuenta) |
| 20 | `costo_mercaderia` | `5.1` Costo de Productos Vendidos | `5.1` Costo de Productos Vendidos | No | COGS de ventas y anulación |
| 21 | `costo_insumos` | `5.2` Insumos Consumidos | `5.2` Consumo de Insumos de Salón | No | Consumo de servicios y anulación |
| 22 | `ganancia_cambio` | `4.6` Ganancia por Diferencial de Cambio | `4.5.4` Ganancia cambiaria | Desaparece | Mesa de cambio |
| 23 | `intereses_ingreso` | `4.7` Ingresos por Intereses y Rendimientos | `4.5.5` Intereses ganados | Desaparece | Abonos bancarios directos (`CBA-*`, contrapartida por defecto) |
| 24 | `sobrante_caja` | `7.3` Otros Gastos Varios (**gasto**: hoy el sobrante se acredita a un gasto) | `4.5.1` Sobrantes de Caja (**ingreso**) | Desaparece. ⚠ **Cambia de clase:** pasa de «otros egresos» (resta gasto) a «otros ingresos». La utilidad neta no cambia; los subtotales sí | Cierre de caja con sobrante |
| 25 | `faltante_caja` | `7.4` Pérdidas por Robo o Extravío (**gasto**) | `1.1.6` Faltante en Caja (**activo**) | Desaparece. ⚠ **Cambio de funcionamiento 1:** deja de ser gasto; se recupera por deducción de nómina. Hoy `1.1.6` es la cuenta de adelantos | Cierre de caja con faltante |
| 26 | `perdida_cambio` | `7.5` Pérdida por Diferencial de Cambio | `6.15` Pérdida cambiaria | Desaparece. ⚠ **Cambia de rubro:** pasa de «otros egresos» a gastos de operación (cambia la utilidad operativa; no la neta) | Mesa de cambio, vuelto en otra moneda |
| 27 | `grupo_otros_egresos` (fase B; grupo, no cuenta de asiento) | `7` OTROS EGRESOS (agrupadora) | — (el oficial no tiene clase 7) | Desaparece | `ClaseCuenta::idsOtrosEgresos()`. Sin el grupo, devuelve vacío y todo gasto pasa a gastos de operación: el resultado neto no cambia. **Decisión del bloque C:** quitar la clave y la sección «otros egresos», o apuntarla a un grupo del oficial |
| 28 | `gasto_mermas` | `6.8` Mermas y Desperdicios de Inventario | `6.14` Mermas y desperdicio de inventario | ⚠ **Sí**: `6.8` pasa a ser **Publicidad y Redes Sociales** | Mermas |
| 29 | `gasto_bancario` | `6.9` Comisiones y Cargos Bancarios | `6.10` comisiones Bancarias (**texto**: `6.10` ≠ `6.1`) | ⚠ **Sí**: `6.9` pasa a ser **Mantenimiento y Reparación** | Comisión de tarjeta y de transferencia, cargos `CBA-*` |
| 30 | `retiros_propietario` | `3.3` Retiros del Propietario (deudora) | `3.1.6` Retiros del Propietario (deudora) | Desaparece | Retiros. Sigue siendo patrimonio, nunca gasto |
| 31 | `utilidades_acumuladas` | `3.2` Utilidades Retenidas (destino del cierre fiscal) | `3.1.2` Utilidades Retenidas (contador, `RESPUESTAS-CONTADOR.md` §1) | Desaparece | Cierre fiscal. **No confundir** con `3.1.3` Utilidades Acumuladas, aunque la clave se llame así |
| 32 | `gasto_comisiones` | `5.3` Comisiones de Estilistas | `5.3` Comisiones Directas a Estilistas | No | Nómina |
| 33 | `gasto_sueldos` | `6.7` Sueldos y Salarios | `6.1` Sueldos Administrativos y Recepción | ⚠ **Sí**: `6.7` pasa a ser **cafetería** (y `6.1`, hoy Alquiler, pasa a sueldos) | Nómina |

**Resumen (33 claves):**

- **14 claves** con un código actual que sigue existiendo en el oficial con otro significado (⚠ «Sí»): filas 1, 2, 5, 6, 7, 11, 12, 13, 15, 18, 19, 28, 29 y 33. En las filas 1 y 19 el código pasa a agrupadora.
- **10 claves** sin cambio de código: filas 3, 4, 8, 9, 10, 14, 17, 20, 21 y 32.
- **9 claves** cuyo código desaparece: filas 16, 22 a 27, 30 y 31. Tres de ellas cambian además de clase o de rubro (filas 24, 25 y 26).

**Códigos fuera de `config/cuentas.php` que el bloque C también debe cambiar** (búsqueda de literales en `app/` y `resources/views/` el 2026-12-23):

- `PeriodoContableController::CODIGO_UTILIDAD_EJERCICIO = '3.99'`: línea virtual del balance. En el oficial la utilidad del ejercicio es `3.1.5`, que **existe** como cuenta. Decidir si el balance la sigue calculando (línea virtual) o la lee de `3.1.5` tras el cierre, sin contarla dos veces.
- `banks/conciliacion.blade.php:179` y `:217`: preseleccionan `'6.9'` y `'4.7'` como contrapartidas de cargo y abono. Deben leer `gasto_bancario` e `intereses_ingreso`. ⚠ Con el oficial, `6.9` preseleccionaría **Mantenimiento**.
- Seeders (`ContabilidadBaseSeeder`, `CuentasComplementariasSeeder` y los que siembran tipos de gasto) y unos 30 archivos de pruebas con códigos reales. Las pruebas cambian solo la columna de código (§1).

**Cuentas del oficial sin clave hoy** (se siembran; algunas necesitan una clave nueva para su flujo):

| Código oficial | Cuenta | Hoy en `salon_erp` con ese código | Necesita clave |
|---|---|---|---|
| `1.1.1.1` | Caja Chica | ⚠ Caja Córdobas (NIO), sin movimientos | Solo si se usa (contador: hoy no) |
| `1.1.2.3` / `1.1.2.4` | BANPRO córdobas / dólares | ⚠ BAC USD / Lafise USD | Sí, con la cuenta bancaria y el método de pago (cambio de funcionamiento 3) |
| `1.2.4`, `1.2.5`, `1.2.5.1` | Mejoras, depreciación acumulada (acreedoras) | no existen | No (depreciación fuera de v1) |
| `2.1.2` | Acreedores Diversos | ⚠ Préstamos Bancarios a Corto Plazo | No |
| `2.1.3`, `2.1.3.1`, `2.1.3.2` | Préstamos CP (agrupadora), BAC Visa, BAC Amex | ⚠ `2.1.3` es hoy Impuestos por Pagar | No (ver `PLAN-SALDOS-INICIALES.md`) |
| `2.1.4.1` | Sueldos y comisiones por pagar | `2.1.4` (Sueldos por Pagar) pasa a agrupadora | Solo si la nómina deja de pagar en el acto |
| `2.1.5.1` a `2.1.5.3` | IVA, municipales/renta, DGI | no existen | Cuando el IVA entre al asiento |
| `3.1.1` | Aportaciones del dueño | `3.1` Capital Social, hoy con movimiento, pasa a agrupadora | No |
| `3.1.3`, `3.1.4`, `3.1.5` | Utilidades acumuladas, pérdidas acumuladas, utilidad del ejercicio | no existen | `3.1.5`, ver la línea `3.99` |
| `4.3`, `4.4` | Cursos, Clases VIP | ⚠ Tratamientos / Venta de Productos | Sí (cambio de funcionamiento 2) |
| `4.5.3` | Devolución de Servicios | `7.1` Reembolso a Clientes, sin movimientos | No en v1 |
| `4.5.6` | Ingresos varios | no existe | No (asiento manual en v1) |
| `6.2` a `6.6`, `6.11` a `6.13`, `6.16` | Gastos de operación elegidos por el usuario | ⚠ `6.1` a `6.6` existen hoy con **otro** concepto (alquiler, servicios básicos, publicidad, mantenimiento, limpieza, licencias); `5.4` Pago a Modelos pasa a `6.16` (de costo a gasto) | No. Los eligen el formulario de gasto y los tipos de gasto de caja chica, **guardados por `id`** |

**Notas de datos (no son claves, pero el despliegue debe cubrirlas):**

- **Bancos:** desde la fase 2, los cobros con tarjeta o transferencia usan la cuenta contable de la **cuenta bancaria real** (`cuentas_bancarias.cuenta_contable_id`, elegida por `metodo_pago_cuentas`), no las claves 5-7. Cambiar el código en `config` no basta: hay que reasignar esas filas. Si el seeder **renombra** una cuenta existente por código (por ejemplo, convierte `1.1.2.2` BAC en LAFISE USD), toda fila que guarde su `id` cambia de banco **sin error**.
- **Datos guardados por `id`:** tipos de gasto de caja chica, cuentas bancarias, métodos de pago, asientos históricos. Con la reinstalación (D4 de `CATALOGO-OFICIAL-MAPEO.md`) parten de cero. Si hubiera que migrar datos, renombrar en el sitio está prohibido: se crean las cuentas oficiales y se reasignan los `id` con una tabla de correspondencia.
- **Orden de siembra:** `1.1.6`/`1.1.7`/`1.1.8` (adelantos, IVA, faltante) y `1.1.1.2`/`1.1.1.3`/`1.1.1.4` se «corren» un lugar. Sembrar sobre un catálogo existente por código reutilizaría la cuenta equivocada. El seeder del paso 2 debe fallar si encuentra un código existente con otro nombre, en vez de sobrescribirlo.

Si el xlsx trae un código distinto al de esta tabla, **manda el xlsx** (tras el visto bueno del contador a `2.1.5`).

## 3. Pasos (un commit por paso)

1. Generador xlsx → `database/data/catalogo_oficial.json` (comando artisan, lee con `getFormattedValue`, falla si hay códigos duplicados o una subcuenta sin padre). Prueba: el JSON contiene `6.10` y no `6.1` duplicado; 2.1.5.x presentes.
2. Seeder desde el JSON (idempotente) y retiro de `CuentasComplementariasSeeder`.
3. `config/cuentas.php` a los códigos nuevos por clave; tabla de mapeo en la caracterización (solo códigos).
4. Validación de agrupadoras sin movimientos.
5. Cambios de funcionamiento, cada uno con plan y prueba propios: faltante a `1.1.6` + deducción de nómina en cuotas ligada al cierre; tipo de ingreso por servicio; Banpro; (depreciación fuera de v1).
6. Asientos de ejemplo para el contador (venta, compra, nómina, cierre con faltante y con sobrante, cambio de divisas) antes de datos reales.

## 4. Lo que no decide este plan

El visto bueno del contador a `2.1.5`; el número de cuotas de la deducción por faltante lo elige quien procesa la nómina (sin límite definido).
