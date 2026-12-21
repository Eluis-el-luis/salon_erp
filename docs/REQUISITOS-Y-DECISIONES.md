# Requisitos y decisiones del producto (consolidado)

Fecha: 2026-12-20. Rama `auditoria`.

Fuentes: lo dicho por Álvaro (propietario) en la última reunión, según el desarrollador; el catálogo de cuentas del contador (xlsx); las decisiones del desarrollador. Álvaro y el contador responden con dificultad, así que **las decisiones las toma el desarrollador y se marcan para validación posterior**:

- `[V-ALV]`: debe confirmarlo Álvaro.
- `[V-CONT]`: debe confirmarlo el contador.

Este archivo manda sobre `AGENTS.md` en lo que respecta a requisitos de negocio, roles y PIN. Los hallazgos viven en `docs/AUDITORIA-HALLAZGOS.md` y el estado en `docs/PLAN-ACTIVO.md`.

---

## 0. Decisiones del desarrollador (2026-12-20)

Las decisiones las tomó el desarrollador y siguen sujetas a validación `[V-ALV]` donde ya estaba marcado. Donde §2 a §6 dicen otra cosa que esta sección, manda esta sección.

| # | Decisión |
|---|---|
| D1 | **Contable** = libro diario, mayor, estados financieros (resultados y balance), catálogo, asientos y períodos: solo `alvaro` y `contador`. `admin` conserva los reportes operativos (`/reportes`: ventas y rendimiento), bancos y CxP; `contador` también accede a `/reportes`, bancos y CxP (confirmado por el propietario del desarrollo). Retiros del propietario: solo `alvaro` y `contador`. |
| D2 | **Agenda:** lectura para `estilista` (ve todas las citas); crear, mover y borrar para `alvaro`, `admin` y `recepcion` (borrar o cancelar una cita queda en la bitácora, ver D9); `contador` sin acceso. |
| D3 | **Clientes:** `estilista` y `contador` sin módulo. `recepcion` ve, crea y edita solo contacto (nombre, teléfono, correo, dirección, cumpleaños, notas); si manda grupo o crédito (`customer_group_id`, `credit_limit`, `credit_days`) el servidor los ignora sin responder 403. Borrar: solo `admin` y `alvaro`. |
| D4 | **`contador`: solo lectura** en nómina (sin `/nomina/wizard`) y en inventario (incluye kárdex, alertas de caducidad, `/mermas` y `/compras/{id}`; no proveedores). **`contador` no tiene acceso a RRHH** (confirmado): sin empleados, asistencia, turnos ni ausencias, y tampoco propinas ni dashboard de RRHH; de ese ámbito solo lee la nómina. |
| D5 | Se quita `contador` de las anulaciones de venta. |
| D6 | Las ventas de `admin` siguen retenidas (`pendiente_aprobacion`) salvo delegación. |
| D7 | La **apertura de caja siempre exige PIN de un autorizador** (también Álvaro teclea el suyo). Cierre de caja y caja chica conservan el PIN propio. Álvaro teclea PIN en apertura, anulación y eliminar producto, pero **no** en descuentos. **Eliminar productos:** solo `admin` y `alvaro`, con PIN de autorizador y **motivo obligatorio** (confirmado); `recepcion`, `estilista` y `contador` no pueden. |
| D8 | Lista de autorizadores **por acción**; valor inicial solo `alvaro`; solo `alvaro` la edita. |
| D9 | Se registra quién pidió, quién dio el PIN, la acción, el documento y la hora. El **borrado o la cancelación de una cita** también queda registrado en la bitácora (bloque D). Los intentos fallidos de PIN (`pin_fallido`) se registran fuera de la transacción que se revierte. |

**Decisiones del propietario (2026-12-20).** Respuestas de Álvaro a las preguntas 1b, 2, 3 y 5 de §7 y a las dudas de `PLAN-ACTIVO.md`. Ya no están sujetas a `[V-ALV]`. Donde chocan con D1-D9 o con §2 a §7, mandan estas (D7 queda corregido en lo que toca a caja chica):

| # | Decisión |
|---|---|
| D10 | **Caja chica para recepción.** Recepción usa Caja Chica (ver y registrar gastos), igual que `admin`, `contador` y `alvaro`. **Cada gasto exige el PIN de un autorizador (Álvaro o un delegado), nunca el propio**; esto corrige D7, que dejaba el PIN propio en caja chica. En la fase D la acción "gasto de caja chica" queda con `permite_pin_propio = false`. Recepción no pasa a ser responsable de la caja: `CajaChicaController::index` no reasigna `responsable_id` cuando entra recepción. |
| D11 | **Citas: se desactivan y reactivan por estado; no se borran.** Recepción (y `admin` y `alvaro`) cancelan una cita (`cancelada`, `no_asistio`) y la reactivan (`pendiente`) desde la agenda. No existe el borrado de citas: se retira la ruta `DELETE /api/appointments/{id}` y queda sin efecto la pregunta 1b. Cada cambio de estado queda en la bitácora (D9, fase D). **El estilista no crea citas** (solo lectura, D2). |
| D12 | **Contador y nómina.** El contador ve nómina, estructuras, corridas y colillas en **solo lectura** (confirma D4). Sin `/nomina/wizard` ni procesar. |
| D13 | **Contador y el dashboard.** El dashboard del contador conserva el conteo de citas del día aunque D2 le quita la agenda (se deja como está). Sí se le cierra el facturado de citas: `POST /sales/bill-appointment/{cita}` queda para `recepcion`, `admin` y `alvaro`. |
| D14 | **Servicios.** El estilista **no** crea ni edita servicios por defecto (solo `admin` y `alvaro`). |

Plan por fases: A permisos de rutas y menú (+SEG-06); B Plan A paso 4 (clasificar por tipo); C pasos 5+8 del catálogo (con plan aparte); D PIN, autorizadores y bitácora.

---

## 1. Principios

1. El salón se adapta a la propuesta del desarrollador. No se bloquea el trabajo esperando respuestas: se decide, se documenta como supuesto y se valida antes de usar datos reales.
2. **El catálogo del contador es el oficial.** El código no referencia códigos contables: referencia **claves semánticas** (`caja`, `banco_bac`, `gasto_sueldos`…) que apuntan a una cuenta del catálogo. Así el catálogo es dato y no código.
3. Visión a futuro: el rol `contador` sube su propio catálogo y lo asocia a esas claves (estilo ERPNext). **No es alcance de la versión 1** (ver §6); la arquitectura de claves semánticas ya deja la puerta abierta.
4. **Un perfil, un rol.** Decisión del contador (afecta nómina y demás). No se implementan perfiles con varios roles.
5. **Todo queda registrado** y Álvaro puede monitorearlo, sin necesidad de entender de tecnología.
6. Álvaro tiene control total. Lo que sale de lo normal (descuentos, anulaciones, eliminar productos, apertura de caja) lo valida él o quien él delegue con su PIN.

> Nota de licencia: ERPNext/Frappe se publica bajo GPL-3.0. Aprender de su diseño (flujos, modelo contable, importación de catálogo) está bien; **copiar código** a un producto que se entrega a un cliente trae obligaciones de GPL. Escribir el código propio a partir de las ideas.

---

## 2. Roles y permisos

Un usuario tiene un solo rol: `alvaro`, `admin`, `contador`, `recepcion`, `estilista`. `⚑` = pendiente de decidir, de confirmar o de verificar contra el sistema real. Las filas que cita D1 a D7 están resueltas por §0.

| Área | alvaro | admin | contador | recepción | estilista |
|---|---|---|---|---|---|
| Agenda (D2, D11) | total | crear, mover, cancelar y reactivar (sin borrar) | sin acceso | ver todas; crear, mover, cancelar y reactivar (sin borrar) | solo lectura (ve todas las citas; no crea) |
| Clientes (D3) | total | total (borrar: sí) | sin módulo | ver, crear y editar solo contacto; no borra; grupo y crédito se ignoran sin 403 | sin módulo |
| Caja: ventas y cobros | total | total, con retención (D6, ver §3) | ⚑ | sí, con retención (ver §3) | no |
| Apertura de caja (D7) | con PIN de autorizador (teclea el suyo) | con PIN de autorizador | no | con PIN de autorizador | no |
| Caja chica (D10) | total, con PIN de autorizador en cada gasto | sí, con PIN de autorizador | sí, con PIN de autorizador | sí, con PIN de autorizador (nunca el propio) | no |
| Descuentos (D7) | total, **sin PIN** | con PIN de autorizador | no | con PIN de autorizador | no |
| Anulaciones de venta (D5, D7) | con su PIN | con PIN de autorizador | no | con PIN de autorizador | no |
| Eliminar productos (D7) | con su PIN y motivo | con PIN de autorizador y motivo | no | no | no |
| Asistencia | total | total | no | **propia y de todos los colaboradores activos** | solo la propia |
| Servicios (crear y editar) (D14) | total | total | ⚑ | no | no (decidido: el estilista no crea servicios) |
| Inventario y productos (D4) | total | total | solo lectura: kárdex, alertas de caducidad, `/mermas`, `/compras/{id}`; no proveedores | ⚑ | no |
| Nómina (D4, D12) | total | total | solo lectura de nómina, estructuras, corridas y colillas, sin `/nomina/wizard` | no | no |
| RRHH: empleados, asistencia, turnos, ausencias, propinas y dashboard RRHH (D4) | total | total | **no** (confirmado) | no | no |
| Contabilidad: diario, mayor, resultados, balance, catálogo, asientos, períodos (D1) | total | **no** | total | no | no |
| Reportes operativos (`/reportes`), bancos y CxP (D1) | total | total | **sí** (confirmado) | no | no |
| Retiros del propietario (D1) | total | **no** | total | no | no |
| Usuarios y empleados | total | sí, **sin tocar a `alvaro`** (S2 hecho) | no | no | no |
| Panel gerencial (API) | total | no (S3 hecho) | sí | no | no |

**Regla de oro:** `admin` equivale a `alvaro` en la operación del negocio (caja, inventario, RRHH, nómina, bancos, CxP, reportes operativos y usuarios), pero **no tiene bypass global** y **no accede** a: la contabilidad (D1), los retiros del propietario, la mesa de aprobaciones ni la gestión de usuarios `alvaro`. Sus ventas quedan retenidas para aprobación (D6) y toda acción con PIN exige un PIN de autorizador. "Contable" se define en D1.

Pendiente de profundizar: definir qué hace y qué le falta al módulo de RRHH (ver §6). El acceso del `contador` a RRHH ya está resuelto (no tiene, salvo lectura de nómina).

---

## 3. PIN y autorizaciones

- **PIN de Álvaro:** autoridad absoluta. Autoriza cualquier acción.
- **PIN de otros perfiles:** cada perfil puede tener el suyo, y **solo vale para lo que el rol de ese perfil permite**. El PIN de un perfil nunca eleva sus permisos.
- **Delegación (D8):** la lista de autorizadores es **por acción** (descuentos, anulaciones, eliminar productos, apertura de caja, retiros…). El valor inicial es solo `alvaro` y solo `alvaro` puede editarla.
- **Apertura de caja (D7):** siempre exige el PIN de un autorizador; también Álvaro teclea el suyo. **El cierre de caja** acepta el PIN propio o el de un autorizador; **cada gasto de caja chica exige el PIN de un autorizador, nunca el propio (D10, corrige D7)**. Álvaro teclea PIN en apertura, anulación y eliminar producto, pero **no** en descuentos. Eliminar un producto exige además un **motivo obligatorio** y solo pueden hacerlo `admin` y `alvaro`.
- **Retención de ventas (D6):** toda venta de un rol distinto de `alvaro` (`admin`, `recepcion`, `contador`) queda pendiente de aprobación (`pendiente_aprobacion`) hasta que la valide Álvaro o un delegado. Es el comportamiento vigente y es la razón por la que las pruebas viejas que esperaban "cobro inmediato" están obsoletas.
- **Registro (D9):** cada autorización registra quién la pidió, quién dio el PIN, qué acción, sobre qué documento y cuándo. El PIN nunca se escribe en logs (S5 hecho).
- **Fase D implementada (2026-12-20):** la lista de autorizadores es configurable por acción (D8) y solo la edita Álvaro en `/autorizaciones`; la política de cada acción (PIN propio, exención de Álvaro) vive en `config/bitacora.php`; hay bitácora inmutable con quién, cuándo, pantalla, antes/después y motivo (D9), visible en el panel (pestaña Bitácora; el contador solo lo contable). La apertura de caja ya exige PIN de autorizador, el gasto de caja chica no acepta el PIN propio, el descuento manual exige motivo (+ PIN salvo Álvaro), y eliminar un producto exige PIN, motivo y no tener existencias, lotes, kárdex ni fórmulas. `[V-ALV]` confirmar qué acciones se delegan: hoy la lista de delegados está vacía (solo Álvaro autoriza).
- **Desviación del plan aprobado:** no se creó la tabla `acciones_autorizacion` ni su seeder; el catálogo de acciones y su política viven en `config/bitacora.php` (versionados y con pruebas), y en la base solo la tabla de delegados `accion_autorizadores`.

---

## 4. Trazabilidad y monitoreo

Álvaro quiere ver todo, sobre todo productos y contabilidad. Mínimo para la versión 1:

- Bitácora de acciones sensibles: descuentos, anulaciones, eliminaciones, aperturas y cierres de caja, cambios de precio, ajustes de inventario, cambios de usuarios y roles, autorizaciones con PIN, y borrado y cancelación de citas (pueden hacerlo `alvaro`, `admin` y `recepcion`). La eliminación de productos registra su motivo.
- Vista para `alvaro` con filtros por fecha, usuario y tipo de acción.
- Alertas simples (por ejemplo, anulaciones o faltantes de caja fuera de lo normal). `⚑` solo si da el tiempo.

Los intentos fallidos de PIN (`pin_fallido`) se registran **fuera de la transacción que se revierte** (D9), para que el rastro sobreviva al rollback.

Auditoría pendiente: **resuelta por el informe del 2026-12-20.** Hoy **no existe una bitácora central**. Hay registros parciales: `anulada_por` y `motivo_anulacion` en ventas, `aprobada_por`, `mermas.user_id`, `stock_ledger_entries.usuario_id`, `cash_sessions.user_id` y `asientos_contables.usuario_id`. El único rastro de las autorizaciones con PIN es un `Log::info` en `laravel.log`. En la anulación, `anulada_por` guarda a quien la pidió, **no** al supervisor que dio el PIN. La tabla `auditoria_asientos` existe, pero ningún código la usa. La bitácora central se construye en la fase D.

---

## 5. Catálogo contable: decisiones provisionales

Se adopta el catálogo del contador (66 filas). **Reglas del importador, sin excepción:** los códigos se leen como **texto** (no como número, para no perder `6.10` ni generar `4.0999999999999996`); un código duplicado **se rechaza** con un error claro; una cuenta sin padre o con naturaleza dudosa se **marca** para revisión.

### 5.1 Supuestos sobre el xlsx (todos `[V-CONT]`)

| # | Problema o decisión | Supuesto provisional |
|---|---|---|
| C1 | `2.1.3` está duplicada (Préstamos Bancarios CP e Impuestos por Pagar), igual que `2.1.3.1` y `2.1.3.2` (BAC Visa/Amex frente a IVA por pagar/Impuestos municipales) | Préstamos Bancarios CP conserva `2.1.3` con `2.1.3.1` BAC Visa y `2.1.3.2` BAC Amex. **Impuestos por Pagar pasa a `2.1.5`**, con `2.1.5.1` IVA por pagar, `2.1.5.2` Impuestos municipales/renta y `2.1.5.3` DGI |
| C2 | En la columna "Cuenta Completa" la fila de comisiones bancarias dice `6.1` y no `6.10` | Se usa el código de la columna A: `6.10` |
| C3 | `1.2.5` y `1.2.5.1` (depreciación acumulada) aparecen con naturaleza **Deudora** | Se tratan como **Acreedora** (cuenta que resta del activo) |
| C4 | `1.1.2.2` LAFISE Cta. 130299025 no indica moneda | Se asume **dólares** (`banco_lafise_usd`); basta cambiar una clave si resulta que no |
| C5 | Banpro (`1.1.2.3` córdobas y `1.1.2.4` dólares) no existe hoy en el sistema | Se siembran las cuentas. Se habilita Banpro como método de pago solo si da el tiempo |
| C6 | `1.1.6` Faltante en Caja es **activo**; hoy el sistema lo lleva a gasto (7.4). `4.5.1` Sobrantes de Caja es ingreso | Se sigue el catálogo: faltante a `1.1.6`, sobrante a `4.5.1`. Cambia un resultado contable, no solo un código |
| C7 | `1.1.7` Adelanto de salario | Se usa para adelantos a empleados (hoy `1.1.6`) |
| C8 | `3.1.5` Utilidad o Pérdida del Ejercicio | Sustituye a la línea virtual `3.99` (FIN-06). `3.1.3` Utilidades Acumuladas sustituye a `3.2`; `3.1.6` Retiros del Propietario sustituye a `3.3` |
| C9 | `4.5.2` Descuentos y devoluciones sobre ventas y `4.5.3` Devolución de Servicios son contra-ingresos (Deudora) | Se mapean por significado a las claves de descuentos y devoluciones. Los reportes los restan de los ingresos |
| C10 | `6.8` es Publicidad en el catálogo oficial; el código actual usa `6.8` para mermas | Mermas va a una subcuenta nueva de `6.13` Otros Gastos |

### 5.2 Cuentas que el sistema necesita y el catálogo no tiene

Se crean como **cuentas del sistema**, con el origen `sistema`, visibles al contador para validación:

| Necesidad | Propuesta |
|---|---|
| Caja en dólares (divisas) | `1.1.1.2` |
| Caja de propinas en custodia | `1.1.1.3` |
| Propinas por pagar | `2.1.2.1` (bajo Acreedores Diversos) |
| IVA acreditable | `1.1.8` |
| Ganancia o pérdida cambiaria | `4.5.4` y `6.13.1` |
| Intereses ganados | se usa `4.5` Otros Ingresos |
| Mermas de inventario | `6.13.2` |
| Pago a modelos | `6.13.3` |

### 5.3 Condición para usar datos reales

Antes de que el salón registre datos reales, **el contador debe validar** el catálogo sembrado y una muestra de asientos de cada flujo (venta, compra, nómina, arqueo, cambio de divisas). Hasta entonces la instalación es de pruebas. Esto es lo que protege al proyecto de que una decisión contable provisional se convierta en definitiva sin revisión.

---

## 6. Alcance de las próximas 1 a 2 semanas

**Imprescindible** (fases A a D, ver §0)
1. **Fase A:** permisos de rutas y menú. Revisar la matriz de §2 contra el sistema real y corregir diferencias, con pruebas por rol.
2. **Fase A:** asistencia: hora de salida (SEG-06) y `registrado_por` en uso.
3. **Fase B:** paso 4 del Plan A: clasificar por `tipo`, sin cambiar los reportes actuales.
4. **Fase C:** pasos 5+8 del catálogo: sembrar el catálogo del contador con los supuestos de §5, más la tabla de mapeo de claves (con plan aparte).
5. **Fase D:** PIN: lista de autorizadores configurable por acción, solo editable por `alvaro` (versión mínima, §3).
6. **Fase D:** bitácora mínima de acciones sensibles y de autorizaciones con PIN (§4).
7. Una sola ruta de instalación reproducible y reinstalación de la demo.
8. Prueba manual por rol y respaldo.

**Entrega**
- Álvaro debe configurar la delegación de autorizadores antes del primer día de uso (D8).
- Las migraciones nuevas deben entrar también al procedimiento de instalación de la demo. El instalador en `salon-demo-202612\installer` no usa `php artisan migrate`; hay que añadirlas ahí, solo cuando se decida cómo construirlo desde el principal.
- `public/build` está en `.gitignore`: se regenera con `npm run build` y no se versiona.

**Si da el tiempo**
- RRHH: definir qué hace y qué le falta (hoy está sin pulir).
- Habilitar Banpro como banco.
- Alertas para Álvaro.
- Arreglo de las fixtures de `salon_erp_test` (usuarios sembrados), que hoy provoca la mayoría de los fallos heredados.

**Después de la entrega**
- Importador de catálogo para el rol `contador` (estilo ERPNext).
- Decidir qué hacer con el código que solo corre en modo de prueba (habilitar, eliminar o aparcar).
- Perfiles con varios roles: descartado por ahora.

---

## 7. Preguntas abiertas

**Álvaro `[V-ALV]`**
1. ¿Recepción puede crear y mover citas, o solo verlas? **Decidido provisionalmente 2026-12-20, validar:** sí puede.
1b. ¿Recepción puede borrar citas? **Resuelta 2026-12-20 (D11):** no se borran; se cancelan y reactivan por estado, y el cambio queda en la bitácora.
2. ¿Recepción debe poder usar Caja Chica y registrar gastos menores? **Resuelta 2026-12-20 (D10):** sí, con el PIN de un autorizador en cada gasto.
3. ¿El estilista puede crear servicios, o solo el administrador? **Resuelta 2026-12-20 (D14):** solo admin y alvaro.
4. ¿Qué acciones delegas y a quién (descuentos, anulaciones, eliminar productos, apertura de caja)? **Decidido provisionalmente 2026-12-20, validar:** delegación configurable por acción, valor inicial solo Álvaro (D8).
5. ¿Qué quieres ver en tu panel, y con qué frecuencia lo revisas? **Abierta.**

**Contador `[V-CONT]`**
1. Todos los supuestos C1 a C10 de §5.1.
2. Las cuentas de §5.2 que el sistema necesita y el catálogo no tiene.
3. El tratamiento del faltante de caja (activo) y del sobrante (ingreso).