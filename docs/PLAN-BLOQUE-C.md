# Plan del bloque C: catálogo oficial (pasos 5 + 8 del Plan A)

Fecha: 2026-12-22. Estado: **plan, sin código.** Fuentes: `docs/RESPUESTAS-CONTADOR.md` y `docs/Catalogo de cuentas propuesta corregida.xlsx` (leído el 2026-12-22 con los códigos **como texto**, `getFormattedValue`: `6.10` no es `6.1`). Depende de que el bloque B esté terminado (la clasificación ya no usa prefijos). **Pendiente el visto bueno del contador a la propuesta corregida** (`2.1.5` Impuestos por Pagar y siguientes).

## 1. Reglas

- Los códigos se manejan **siempre como texto** (en el JSON, en el seeder, en las pruebas y en la lectura del xlsx). Nunca `float`/`number`: `6.10` y `6.1` son cuentas distintas.
- El reemplazo es **por clave semántica** de `config/cuentas.php` (`caja_usd`, `propinas_custodia`, `retiros_propietario`…), nunca buscar y reemplazar códigos: `1.1.1.2` y `1.1.1.3` cambian de significado.
- Una cuenta con subcuentas es agrupadora y no recibe movimientos (validarlo en `ContabilidadService` al asentar).
- Los montos de las pruebas no se tocan; solo cambia la columna de código (tabla de mapeo de la caracterización).
- Un solo despliegue para 5 + 8 (D5 del Plan A).

## 2. Mapeo de claves (actual → propuesta corregida)

| Clave semántica | Código actual | Código nuevo | Nota |
|---|---|---|---|
| Caja chica | `1.1.1.1` | `1.1.1.1` | Se siembra; módulo sin ampliar (contador: no se usa ahora) |
| Efectivo NIO (caja general) | `1.1.1` | `1.1.1.2` | `1.1.1` pasa a agrupadora |
| Efectivo USD | `1.1.1.2` | `1.1.1.3` | Cambia de significado |
| Propinas en custodia | `1.1.1.3` | `1.1.1.4` | Cambia de significado |
| Lafise NIO / USD | `1.1.2.1` / `1.1.2.4` | `1.1.2.1` / `1.1.2.2` | Contador: Lafise `1.1.2.2` es dólares |
| BAC NIO / USD | `1.1.2.2` / `1.1.2.3` | `1.1.2.5` / `1.1.2.6` | |
| Banpro NIO / USD | — | `1.1.2.3` / `1.1.2.4` | Nuevo banco y método de pago (cambio de funcionamiento 3) |
| Faltante de caja | gasto (C7) | `1.1.6` | **Cambio de funcionamiento 1**: activo, nunca gasto; deducción de nómina |
| Adelantos de salario | actual | `1.1.7` | |
| IVA crédito fiscal | — | `1.1.8` | Nueva |
| Depreciación acumulada | `1.2.5` | `1.2.5` / `1.2.5.1` | Acreedoras; sin cálculo en v1 |
| CxP proveedores | `2.1.1` | `2.1.1` | |
| Sueldos y comisiones por pagar | `2.1.4.x` | `2.1.4.1` | |
| Retenciones y aportes | `2.1.4.x` | `2.1.4.2` | |
| Propinas por pagar | `2.1.6` | `2.1.4.3` | |
| Impuestos por pagar / IVA / municipales / DGI | `2.1.3.x` (duplicado) | `2.1.5` / `2.1.5.1` / `2.1.5.2` / `2.1.5.3` | Pendiente visto bueno |
| Utilidades retenidas | `3.2` | `3.1.2` | |
| Utilidad del ejercicio (línea `3.99`) | `3.99` calculada | `3.1.5` | Al cierre |
| Retiros del propietario | `3.3` | `3.1.6` | Sigue siendo patrimonio, nunca gasto |
| Ingresos servicios / productos | `4.1` / `4.2` | `4.1` / `4.2` | |
| Cursos / clases VIP | — | `4.3` / `4.4` | **Cambio 2**: tipo de ingreso por servicio |
| Sobrante de caja | actual | `4.5.1` | |
| Descuentos sobre ventas | `4.5` | `4.5.2` | `4.5` pasa a agrupadora (Otros ingresos) |
| Devolución de servicios | — | `4.5.3` | |
| Ganancia cambiaria | `4.6` | `4.5.4` | |
| Intereses ganados | `4.7` | `4.5.5` | |
| Ingresos varios | — | `4.5.6` | Venta de equipo por asiento manual en v1 |
| Costo de productos / insumos / comisiones | `5.x` | `5.1` / `5.2` / `5.3` | Confirmar con la caracterización |
| Comisiones bancarias | `6.9` | `6.10` | Texto, no número |
| Depreciación del ejercicio | — | `6.12` | Solo se siembra |
| Otros gastos | actual | `6.13` | |
| Mermas | actual | `6.14` | |
| Pérdida cambiaria | `7.5` | `6.15` | |
| Pago a modelos | — | `6.16` | |

Los códigos de la columna «actual» se verifican contra `config/cuentas.php` y `CATALOGO-OFICIAL-MAPEO.md` antes de escribir el JSON; si el xlsx trae un código distinto al de esta tabla, **manda el xlsx**.

## 3. Pasos (un commit por paso)

1. Generador xlsx → `database/data/catalogo_oficial.json` (comando artisan, lee con `getFormattedValue`, falla si hay códigos duplicados o una subcuenta sin padre). Prueba: el JSON contiene `6.10` y no `6.1` duplicado; 2.1.5.x presentes.
2. Seeder desde el JSON (idempotente) y retiro de `CuentasComplementariasSeeder`.
3. `config/cuentas.php` a los códigos nuevos por clave; tabla de mapeo en la caracterización (solo códigos).
4. Validación de agrupadoras sin movimientos.
5. Cambios de funcionamiento, cada uno con plan y prueba propios: faltante a `1.1.6` + deducción de nómina en cuotas ligada al cierre; tipo de ingreso por servicio; Banpro; (depreciación fuera de v1).
6. Asientos de ejemplo para el contador (venta, compra, nómina, cierre con faltante y con sobrante, cambio de divisas) antes de datos reales.

## 4. Lo que no decide este plan

El visto bueno del contador a `2.1.5`; el número de cuotas de la deducción por faltante lo elige quien procesa la nómina (sin límite definido).
