# Alineación al catálogo oficial de cuentas: mapeo y decisiones

Fecha: 2026-12-19. Rama `auditoria`. Este documento es el commit 0 del plan de catálogo (ver `docs/PLAN-ACTIVO.md`). **No cambia código ni datos.**

## 1. Decisiones tomadas

| # | Decisión | Quién | Fecha |
|---|---|---|---|
| D1 | El catálogo oficial es `docs/Catalogo de cuentas proporcionado por el contador.xlsx`. El código se alinea a él. | Propietario | 2026-12-19 |
| D2 | `salon_erp` es solo desarrollo, con datos de prueba. | Propietario | 2026-12-19 |
| D3 | No se creará usuario MySQL para el asistente. Las consultas de diagnóstico están en `docs/consultas-catalogo.sql` (solo `SELECT`); el propietario las corre y pega el resultado. | Propietario | 2026-12-19 |
| D4 | El salón recibirá una **reinstalación** antes de usar datos reales. Por eso la migración de datos (pasos 6 y 7 del plan) queda **en pausa**. Si eso cambia, el propietario avisa. | Propietario | 2026-12-19 |
| D5 | Los pasos 5 (seeder desde el oficial) y 8 (cambiar el config a los códigos oficiales) se despliegan **juntos**. | Propietario | 2026-12-19 |
| D6 | Antes del refactor a claves semánticas (paso 2) se crean **pruebas de caracterización** de 8 flujos, más los totales del Estado de Resultados y del balance. El refactor debe dejarlas idénticas. **No se cambian aserciones de montos.** | Propietario | 2026-12-19 |
| D7 | El débito a `1.1.2` en `ContabilidadService.php:281` se registra como hallazgo (`FIN-05` en `docs/AUDITORIA-HALLAZGOS.md`). No se corrige todavía. | Propietario | 2026-12-19 |

**Restricción vigente (`CLAUDE.md`):** no se agregan, renombran, borran ni reasignan cuentas o códigos sin confirmación. Este documento propone; no ejecuta nada.

## 2. Problemas del propio xlsx (hay que resolverlos antes de generar nada)

| # | Problema | Dónde | Consecuencia |
|---|---|---|---|
| X1 | `2.1.3` aparece dos veces: "Préstamos Bancarios a Corto Plazo" (fila 27) e "Impuestos por Pagar" (fila 33). Sus hijos `2.1.3.1` también: "BAC Visa" (28) e "Iva por pagar" (34). | filas 27-36 | `cuentas_contables.codigo` es `UNIQUE`. No se puede cargar. |
| X2 | `6.1` aparece dos veces: "Sueldos Administrativos y Recepción" (56) y "comisiones Bancarias" (65). Probablemente el segundo es `6.10` (Excel pierde el cero final). | filas 56 y 65 | Igual que X1. |
| X3 | Códigos con ruido numérico: `4.0999999999999996` (= 4.1) y `4.4000000000000004` (= 4.4). | filas 45 y 48 | El generador debe normalizarlos. |
| X4 | Códigos con punto final o espacios: `1.1.1. `, `1.1.2.  `, `1.1.4.`, `1.1.5.`, `1.2.1.`, `2.1.1.   `, `5.1.  `. | varias | Normalizar (quitar espacios y punto final). |
| X5 | No hay cuentas de grupo (`1`, `1.1`, `1.2`, `2`, `2.1`, `2.2`, `3`, `4`, `5`, `6`). | todo el archivo | El código actual las usa como padres sin movimiento. Hay que derivarlas. La columna "Subclasificación" aporta los nombres de algunas (Activo Corriente, Pasivo Corriente...). |
| X6 | `1.2.5` "depreciacion Acumulada" y `1.2.5.1` figuran como **Deudora**. | filas 23-24 | Un contra-activo suele ser Acreedora. Pregunta al contador. |
| X7 | La clase 7 no existe. No hay IVA crédito, ganancia/pérdida cambiaria, propinas ni mermas. | todo el archivo | Ver §4 "Sin equivalente". |
| X8 | El faltante de caja es un **activo** (`1.1.6`). Hoy el código lo lleva a gasto (`7.4`). | fila 17 | Cambia el resultado contable del arqueo con faltante. Ver §6, pregunta 6. |
| X9 | `1.1.2.2` (Lafise, cta. 130299025) no indica moneda. | fila 9 | Se asume USD solo para el mapeo; hay que confirmarlo. |
| X10 | `Capital` como clasificación; la base usa el enum `patrimonio`. | columna C | El generador debe mapear `Capital → patrimonio`, `Ingresos → ingreso`, `Costos → costo`, `Gastos → gasto`. |

## 3. Cómo se clasifica hoy por código

Todo esto cambia al pasar a claves semánticas y clasificación por `tipo` (columna de `cuentas_contables`). Es lo que las pruebas de caracterización deben fijar antes de tocar nada.

| Lugar | Prefijo o literal | Efecto |
|---|---|---|
| `ContabilidadController` (resultados) `:26-27,216-219,243-249`, `resultados.blade.php:71-129` | `4.%`, `5.%`, `6.%`, `7.%` | Secciones del Estado de Resultados |
| `PeriodoContableController` `:117-143,220-223,242-258` | prefijo 1-6; `7.%` para el cierre | Balance y cierre fiscal |
| `PeriodoContableController:155,185` | `'3.99'` (virtual) y `'3.2'` | Utilidad del ejercicio y destino del cierre |
| `DashboardService` `:54-57,87-88,283-286` | `LIKE '4.%'` ... `'7.%'` | KPIs del panel |
| `DashboardService:40,142-144` | fondos `1.1.1`, `1.1.1.2`, `1.1.2.1`, `1.1.2.2` | Donut de cobros por método |
| `AccountingCatalogueInventory:15-16,73`, `AccountingReportExtractor:117` | primer carácter | Inventario y reportes de auditoría |
| `CajaChicaController:25` | `like '6.%'` → `first()` | Cuenta de gasto por defecto de caja chica (con el oficial `6.1` sería Sueldos) |
| `banks/conciliacion.blade.php:178,216`, `BancoController:78-79` | `6.9`, `4.7` | Contrapartidas por defecto de cargos y abonos |
| `ContabilidadService` (78 literales), `FondosService`, `BancoController:639-640`, `AnulacionVentaService`, `MermaController`, `UnitInventoryService`, `ConciliacionNomina` | códigos literales | Resolución de cuentas en cada flujo |
| Migraciones (9) | insertan y borran por código | Historial |
| Tests (~30 archivos) | códigos reales | Aserciones |

## 4. Mapeo código actual → oficial

### 4.1 Coincide (mismo código, mismo concepto)

| Código | Actual | Oficial | Nota |
|---|---|---|---|
| `1.1.1` | Caja General / Caja Chica | Caja General | Nombre distinto |
| `1.1.2.1` | Banco Lafise | BANCO LAFISE cta. 117073974 córdobas | Lafise NIO |
| `1.1.3` | Cuentas por Cobrar | Cuentas por Cobrar | |
| `1.1.4` | Inventario de Productos | Inventario de Productos | |
| `1.1.5` | Inventario de Insumos | Inventario de Insumos | |
| `1.2.1` | Mobiliario y Enseres | Mobiliario y Equipo de salón | Nombre distinto |
| `1.2.2` | Equipo de Belleza | Equipo de Belleza | |
| `1.2.3` | Equipos de Cómputo | Equipo de Cómputo y oficina | Nombre distinto |
| `2.1.1` | Cuentas por Pagar Proveedores | Cuentas por Pagar a Proveedores | |
| `2.2.1` | Préstamos Bancarios a Largo Plazo | Préstamos Bancarios a Largo Plazo | |
| `4.1` | Ingresos por Servicios de Peluquería | Ingresos por Servicios | Nombre distinto |
| `5.1` | Costo de Productos Vendidos | Costo de Productos Vendidos | |
| `5.2` | Insumos Consumidos | Consumo de Insumos de Salón | |
| `5.3` | Comisiones de Estilistas | Comisiones Directas a Estilistas | |
| `3.1` | Capital Social (con movimiento) | Capital Social (con hijos `3.1.1`-`3.1.6`) | **Cambia el nivel**: pasa a grupo |

### 4.2 Cambia de código (mismo concepto, otro número)

| Actual | Concepto | Oficial | Pendiente |
|---|---|---|---|
| `1.1.2.2` | BAC NIO | `1.1.2.5` | |
| `1.1.2.3` | BAC USD | `1.1.2.6` | |
| `1.1.2.4` | Lafise USD | `1.1.2.2` | Confirmar que es USD (X9) |
| `1.1.6` | Adelantos de salario | `1.1.7` | |
| `2.1.4` | Sueldos y salarios por pagar | `2.1.4.1` | `2.1.4` pasa a grupo |
| `2.1.5` | Retenciones INSS/IR | `2.1.4.2` | Confirmar (Q4) |
| `3.2` | Utilidades Retenidas (destino del cierre) | `3.1.2` | Confirmar destino del cierre (Q12) |
| `3.3` | Retiros del Propietario | `3.1.6` | |
| `3.99` (virtual en el balance) | Utilidad / Pérdida del ejercicio | `3.1.5` | |
| `4.4` | Venta de Productos | `4.2` | |
| `4.5` | Descuentos sobre Ventas | `4.5.2` | `4.5` pasa a "Otros Ingresos" (grupo) |
| `6.1` | Gastos de Local (Alquiler) | `6.2` | |
| `6.2` | Servicios Básicos | `6.3`, `6.4`, `6.5` | **Se divide en tres** (Q10) |
| `6.3` | Publicidad y Marketing | `6.8` | |
| `6.4` | Mantenimiento y Reparación | `6.9` | |
| `6.5` | Productos de Limpieza y Papelería | `6.6` | |
| `6.6` | Licencias, Permisos y Seguros | `6.11` | |
| `6.7` | Sueldos y Salarios | `6.1` | El oficial dice "Administrativos y Recepción" (Q5) |
| `6.9` | Comisiones y Cargos Bancarios | `6.10` | Código oficial ambiguo (X2) |
| `7.1` | Reembolso a Clientes | `4.5.3` Devolución de Servicios | Aproximado (Q8) |
| `7.3` | Otros Gastos Varios | `6.13` Otros Gastos | El **sobrante** de caja hoy se acredita aquí; en el oficial va a `4.5.1` |

### 4.3 Mismo código con otro significado (riesgo silencioso)

Si solo cambiara el catálogo y no el código, estos códigos seguirían resolviendo **sin error** y contabilizarían en una cuenta con otro significado.

| Código | Hoy en el sistema | En el oficial |
|---|---|---|
| `1.1.1.1` | Caja Córdobas (NIO) | Caja Chica |
| `1.1.6` | Adelantos de Salario | Faltante en Caja |
| `1.1.7` | IVA Crédito Fiscal | Adelanto de salario |
| `1.1.2.3` | Banco BAC USD | BANCO BANPRO córdobas |
| `1.1.2.4` | Banco Lafise USD | BANCO BANPRO dólares |
| `2.1.2` | Préstamos Bancarios a Corto Plazo | Acreedores Diversos |
| `2.1.3` | Impuestos por Pagar | Préstamos Bancarios CP **e** Impuestos por Pagar (duplicado, X1) |
| `2.1.4` | Sueldos y Salarios por Pagar | Obligaciones Laborales (grupo) |
| `4.2` | Servicios de Estética | Ingresos por Venta de Productos |
| `4.3` | Tratamientos | Ingresos por Cursos |
| `4.4` | Venta de Productos | Ingresos por Clases VIP |
| `4.5` | Descuentos sobre Ventas | Otros Ingresos |
| `6.1` a `6.9` | Alquiler, Servicios básicos, Publicidad, Mantenimiento, Limpieza, Licencias, **Sueldos (6.7)**, **Mermas (6.8)**, **Comisiones bancarias (6.9)** | Sueldos, Alquiler, Energía, Agua, Internet, Limpieza, **Cafetería (6.7)**, **Publicidad (6.8)**, **Mantenimiento (6.9)** |

### 4.4 Sin equivalente en el oficial

| Código actual | Concepto | Quién lo usa | Pregunta |
|---|---|---|---|
| `1.1.1.2` | Caja Dólares | Cobros y vueltos en USD, mesa de cambio | Q7 |
| `1.1.1.3` | Propinas en Custodia | Nómina (`PRO-*`, `NOM-*`) | Q3 |
| `1.1.7` | IVA Crédito Fiscal (Compras) | `COM-*` | Q3 (el oficial usa `1.1.7` para adelantos) |
| `2.1.6` | Propinas por Pagar | Nómina | Q3 |
| `4.6` | Ganancia por Diferencial de Cambio | Mesa de cambio | Q3 |
| `4.7` | Intereses y Rendimientos | Abonos bancarios (default) | Q3 |
| `5.4` | Pago a Modelos | Sembrada; sin flujo | Q5 |
| `6.8` | Mermas y Desperdicios | `registrarMerma` | Q3 |
| `7.2` | Gastos personales / Retiros (inactiva) | Ninguno | Descartable |
| `7.4` | Pérdidas por Robo o Extravío | Faltante del arqueo | Q6 (el oficial usa `1.1.6`, un activo) |
| `7.5` | Pérdida por Diferencial de Cambio | Mesa de cambio, vuelto | Q3 |

### 4.5 Del oficial, sin uso actual

`1.1.2.3` y `1.1.2.4` (Banpro, no existe el banco en el sistema), `1.1.2.2` (Lafise 2), `1.2.4`, `1.2.5`, `1.2.5.1`, `2.1.2`, `2.1.3.1` y `2.1.3.2` (tarjetas), `2.1.3.x` (IVA, impuestos, DGI), `3.1.1`, `3.1.3`, `3.1.4`, `4.3`, `4.4`, `4.5.1`, `4.5.3`, `6.12` (depreciación). Se crean con el seeder, sin flujo asociado.

## 5. Datos afectados

- **`salon_erp`:** solo desarrollo (D2). Se puede reconstruir desde el oficial sin migrar datos.
- **Demo `salon_demo_202612`:** el código y los seeders son idénticos a los del principal (7 archivos comparados, 2026-12-19). Recibirá una reinstalación (D4), así que no se migran sus datos. Si eso cambia, se retoma el plan de migración (pasos 6-7).
- **Si algún día se migra:** el renombrado debe hacerse **por id de cuenta**, en dos fases (por la restricción `UNIQUE` de `codigo`), con una tabla puente y totales idénticos antes y después. Las políticas contables publicadas (`accounting_policy_versions`) guardan una foto de cada cuenta con su código bajo hash, así que se invalidan si se renombra. La consulta Q7 de `docs/consultas-catalogo.sql` cuenta cuántas hay.
- **Consultas:** `docs/consultas-catalogo.sql` (solo `SELECT`). El propietario las corre y pega el resultado. Quedan pendientes los resultados de `salon_erp` y de la demo.

## 6. Preguntas para el contador

1. ¿Qué es el segundo `6.1` ("comisiones Bancarias")? ¿Es `6.10`? ¿Qué hacemos con el segundo `2.1.3` (Impuestos por Pagar) y sus hijos `2.1.3.1/2/3`?
2. `1.1.2.2` Lafise cta. 130299025: ¿es en dólares? ¿Se usa Banpro (`1.1.2.3`, `1.1.2.4`) y como qué banco?
3. ¿Dónde van el IVA crédito de las compras, las propinas en custodia y por pagar, las ganancias y pérdidas cambiarias, los intereses, y las mermas?
4. Retenciones INSS/IR: ¿a `2.1.4.2`? Sueldos y comisiones por pagar: ¿a `2.1.4.1`?
5. Gasto de sueldos: `6.1` dice "Administrativos y Recepción". ¿Dónde va el salario base de los estilistas? ¿Y `5.4` "Pago a modelos"?
6. Faltante de caja como activo `1.1.6`: ¿cuándo se castiga al gasto? ¿El sobrante va a `4.5.1`? Hoy el faltante va a `7.4` y el sobrante a `7.3` (gasto).
7. ¿La Caja General y la caja en dólares son una sola cuenta? ¿Los gastos de caja chica salen de `1.1.1.1` (Caja Chica)?
8. Descuentos en `4.5.2` y reembolsos o devoluciones en `4.5.3`: ¿es correcto?
9. ¿Todos los servicios van a `4.1`? ¿Cursos y Clases VIP tendrán flujo en el sistema?
10. Servicios básicos: ¿se separan en `6.3` (energía), `6.4` (agua) y `6.5` (internet)?
11. `1.2.5` y `1.2.5.1`: ¿deben ser Acreedoras? ¿Se contabilizará depreciación en `6.12`?
12. Capital: ¿los hijos `3.1.x` reciben movimiento y `3.1` es solo agrupador? ¿El cierre fiscal debe trasladar a `3.1.2` o a `3.1.5`?
13. Las cuentas de grupo (`1`, `1.1`, `2.1`...) que el sistema derivará: ¿las acepta?
14. ¿Importaron cuentas propias al catálogo? Si sí, ¿se mantienen?
15. Cobro en USD sin método bancario (FIN-05): ¿a qué cuenta debe ir hoy (`1.1.1.2`, Caja Dólares, o un banco)?

**Efecto contable que no se puede evitar con un refactor:** si el contador confirma que el faltante de caja va a `1.1.6` (activo), el resultado del arqueo con faltante **cambia** (hoy es gasto `7.4`). Esa prueba de caracterización es la excepción esperada y requiere su decisión; las demás deben quedar idénticas.

## 7. Diseño propuesto

1. **Configuración central** `config/cuentas.php`: claves semánticas (misma convención de nombres que `AccountingPolicyRoles`: `inventario.reventa`, `ingreso.servicio`...) que apuntan a un código y declaran `tipo` y `naturaleza` esperados. Un resolver único, `Cuentas::id('clave')`, falla con un error de dominio si falta la cuenta. Los literales desaparecen de los servicios.
2. **Clasificación por `tipo`**, no por prefijo, en Estado de Resultados, cierre fiscal, balance, panel BI e inventario del catálogo. La ausencia de clase 7 deja de importar.
3. **Seeder generado desde el xlsx:** un generador escribe `database/data/catalogo_oficial.json` (normaliza códigos, falla con duplicados salvo excepciones aprobadas por el contador, mapea Capital a `patrimonio`, deriva padres y grupos). El seeder lee ese JSON y `CuentasComplementariasSeeder` se retira.
4. **Pruebas:** el JSON coincide con lo que el seeder crea (código, nombre, tipo, naturaleza); el hash del xlsx guardado coincide con el archivo; cada clave del config existe en el catálogo con tipo y naturaleza esperados; ningún literal de código queda en `app/`.
5. **No usar** `AccountingAccountResolver` para contabilizar: es de simulación (`resolveForPosting()` lanza excepción) y exige publicación y aprobación.

## 8. Qué NO se hace todavía

- No se genera el JSON ni se cambia el seeder (bloqueado por X1, X2 y las preguntas 3 a 7).
- No se escriben las pruebas de caracterización (ver `docs/PLAN-ACTIVO.md`).
- No se toca ningún código ni la demo.
