# Respuestas del contador (recibidas el 2026-12-22)

Este archivo reemplaza los supuestos C1-C10 y la tabla de cuentas del sistema (§5) de `REQUISITOS-Y-DECISIONES.md` donde haya diferencia.

- **Confirmado**: lo dijo el contador.
- **Propuesta**: lo decide el desarrollador; se valida con los asientos de ejemplo.

Si el xlsx corregido ya trae un código para alguna de las cuentas propuestas, **manda el xlsx**.

## 1. Confirmado

| Tema | Respuesta |
|---|---|
| Duplicado `2.1.3` | Corregido por él. El código nuevo de Impuestos por Pagar se toma del xlsx corregido, no se supone |
| Duplicado `6.1` / `6.10` | Incluido en sus correcciones. Verificar en el xlsx corregido que Comisiones Bancarias sea `6.10` |
| Cuentas de grupo (1, 1.1, 1.2, 2, 2.1, 3, 4, 5, 6) | Se crean como agrupadoras, sin movimientos |
| `1.2.5` Depreciación Acumulada | Acreedora, corregida en el archivo |
| Lafise `1.1.2.2` | Dólares |
| Banpro | Se utiliza: debe estar disponible en el sistema |
| Moneda de la contabilidad | Córdobas. Se maneja efectivo en córdobas y dólares, con subcuentas de `1.1.1` |
| Cuentas faltantes (efectivo USD, propinas, IVA crédito, diferencial cambiario, intereses, mermas, modelos) | Autorizó crearlas; no asignó códigos |
| Estilistas | Sin salario base por ahora: solo comisión |
| Cuentas por pagar de nómina | En `2.1.4`, con las subcuentas necesarias |
| Faltante de caja | `1.1.6` (activo). **Nunca pasa a gasto.** Se recupera por deducción de nómina al responsable de caja |
| Sobrante de caja | `4.5.1` |
| Descuentos / reembolsos a clientes | `4.5.2` / `4.5.3` |
| Ingresos | Servicios `4.1`, productos `4.2`, cursos `4.3`, clases VIP `4.4`, otros `4.5` (por ejemplo, venta de un equipo usado) |
| Servicios básicos | Separados: energía `6.3`, agua `6.4`, internet `6.5` |
| Depreciación del ejercicio | `6.12` |
| Patrimonio | Retiros `3.1.6`, utilidades retenidas `3.1.2`, utilidad del ejercicio `3.1.5` al cierre |

## 2. Propuesta de códigos

Regla: una cuenta con subcuentas es agrupadora y no recibe movimientos.

| Cuenta | Código | Naturaleza |
|---|---|---|
| Caja General (agrupadora) | `1.1.1` | Deudora |
| Caja Chica (ya existe) | `1.1.1.1` | Deudora |
| Efectivo en córdobas | `1.1.1.2` | Deudora |
| Efectivo en dólares | `1.1.1.3` | Deudora |
| Propinas en custodia | `1.1.1.4` | Deudora |
| IVA crédito fiscal | `1.1.8` | Deudora |
| Sueldos y comisiones por pagar (ya existe) | `2.1.4.1` | Acreedora |
| Retenciones y aportes por pagar (ya existe) | `2.1.4.2` | Acreedora |
| Propinas por pagar | `2.1.4.3` | Acreedora |
| Ganancia cambiaria | `4.5.4` | Acreedora |
| Intereses ganados | `4.5.5` | Acreedora |
| Ingresos varios (venta de equipo y similares) | `4.5.6` | Acreedora |
| Mermas y desperdicio | `6.14` | Deudora |
| Pérdida cambiaria | `6.15` | Deudora |
| Pago a modelos | `6.16` | Deudora |

Atención: hoy `1.1.1.2` es caja en dólares y `1.1.1.3` propinas en custodia. Los códigos cambian de significado, así que el reemplazo se hace por clave semántica, nunca buscando y reemplazando códigos.

## 3. Cambios de funcionamiento (no son solo códigos)

1. **Faltante de caja.** El asiento va a `1.1.6` y deja de afectar el resultado. Nómina necesita una deducción "Faltante de caja", ligada al colaborador y al cierre, que acredite `1.1.6`, no supere el saldo pendiente y permita una o varias cuotas. Si no hay responsable, el saldo queda en `1.1.6`.
2. **Tipo de ingreso por servicio.** Cada servicio indica si es servicio (`4.1`), curso (`4.3`) o clase VIP (`4.4`). La cuenta se toma de ahí al vender; el cajero no elige cuentas. Los productos van siempre a `4.2`.
3. **Banpro** como banco y método de pago, en córdobas y dólares.
4. **Depreciación.** Fuera de la versión 1: se anexa en enero (ver §4). Solo se siembran las cuentas.
5. **Venta de equipo usado.** En la versión 1, por asiento manual del contador, porque también puede requerir dar de baja el activo y su depreciación.

## 4. Aclaraciones (segunda respuesta, 2026-12-22)

| Tema | Respuesta del contador | Cómo se aplica |
|---|---|---|
| Caja chica | No se utiliza ahora; la cuenta queda opcional por si se ocupa más adelante | Se siembra `1.1.1.1`. El módulo existente se conserva sin ampliarlo. Si se llega a usar, el gasto acredita `1.1.1.1` |
| Deducción por faltante | En cuotas si es bastante; de una sola vez si es poco | No dio un monto límite: quien procesa la nómina elige el número de cuotas (1 o más). Reutilizar, si es viable, el mecanismo de cuotas de los adelantos |
| Autorización del colaborador | No firma nada; el faltante lo refleja el arqueo | La deducción se liga al cierre de caja que originó el faltante. No se exige firma en el sistema |
| Depreciación | Todavía no se trabaja; se anexará en enero | Se siembran `1.2.5`, `1.2.5.1` y `6.12`. Sin cálculo automático en la versión 1 |

**Archivo del catálogo:** el contador indicó que el corregido es el que ya se tenía, pero ese archivo conserva duplicados `2.1.3`, `2.1.3.1` y `2.1.3.2`, y `1.2.5` y `1.2.5.1` como deudoras. `6.10` sí está corregido a la vista, aunque guardado como número (`6.1` con formato `0.00`). Se usa `Catalogo de cuentas propuesta corregida.xlsx`: Impuestos por Pagar pasa a `2.1.5` (IVA `2.1.5.1`, municipales y renta `2.1.5.2`, DGI `2.1.5.3`). **Pendiente el visto bueno del contador a esa propuesta.** El original no se modifica.

## 5. Antes de usar datos reales

El contador revisa asientos de ejemplo de venta, compra, nómina, cierre de caja (con faltante y con sobrante) y cambio de divisas.
