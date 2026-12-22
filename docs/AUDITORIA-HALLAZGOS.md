# Auditoría: hallazgos consolidados

Fecha de consolidación: 2026-12-19. Rama `auditoria`.

## Alcance y método

Este documento reúne los hallazgos de cinco revisiones de **solo lectura**:

1. Mapa del proyecto, estado de pruebas y riesgos principales.
2. Entorno de pruebas (`phpunit.xml`, `.env.testing`, guardias).
3. Seguridad de rutas (`routes/web.php`, `routes/api.php`).
4. Permisos por rol y bypass.
5. Módulo Caja y flujo de cobro de un servicio (incluido el cruce con el catálogo del contador).

**No se cambió código y no se ejecutó ninguna prueba ni consulta SQL.** Todos los hallazgos salen de leer código y `docs/`. Ninguno está confirmado por ejecución, y todos los estados son "Abierto".

Los hallazgos repetidos entre revisiones se unificaron en una sola fila.

**Líneas de código.** Las marcadas con ✓ se comprobaron el 2026-12-19 contra el árbol actual. Las demás vienen de la lectura original y pueden haberse movido unas líneas. Por ejemplo, el commit `df7a672` movió la closure `/agenda` y desplazó `routes/web.php`.

**Severidad.** Alta: manipulación financiera, escalada de privilegios o pérdida de datos. Media: control faltante o inconsistencia con impacto acotado. Baja: higiene, robustez o documentación.

**"Cambia reglas contables".**
- *Sí*: corregirlo altera cuentas, asientos o el criterio de cuadre.
- *No*: es validación, seguridad o técnica.
- *Indirecto*: no toca cuentas, pero cambia qué asientos se generan.

Según `CLAUDE.md`, en los hallazgos con *Sí* hay que pedir confirmación antes de corregir.

## Tabla de hallazgos

### SEG: seguridad, roles y permisos

| ID | Sev. | Módulo | Archivo:línea | Descripción | Decisión de negocio | Cambia reglas contables | Estado |
|---|---|---|---|---|---|---|---|
| SEG-01 | Alta | Usuarios / RRHH | `EmpleadoController.php:19`✓, `:40`✓, `:130`✓, `:174`✓ (ruta `role:admin`) | `ROLES_VALIDOS` incluye `alvaro`. Un `admin` puede crear un usuario `alvaro`, cambiar el rol de otro y **resetear la contraseña y el PIN del propietario**. Con ese PIN puede anular facturas o aprobar. `$request->except('password')` guarda cualquier campo fillable (`role`, `is_active`, `salario_fijo`). Cierra el hecho de que `admin` no tenga bypass: puede convertirse en `alvaro`. | Sí, **Álvaro**: confirmar que `admin` puede crear `contador` y `recepcion` pero no `alvaro` (supuesto no confirmado). | No | Corregido (`8b32e9b`) |
| SEG-02 | Alta | Autenticación | `AutenticacionController.php:36`✓ | `Auth::attempt` no filtra `is_active`, y el middleware tampoco. Un empleado dado de baja, incluso con rol `alvaro`, sigue entrando. Ya lo señala `docs/H12_R_SEGURIDAD_API.md`. | No | No | Corregido (`f49c733`) |
| SEG-03 | Alta | Panel BI | `routes/web.php:90`✓ y siguientes, `PanelController.php:118-189` | `panel/api/datos` y `panel/api/movimientos/{id}` exigen solo `auth` (únicamente `meta` lleva `role:admin`, `:96`✓). Cualquier rol, incluido estilista, lee KPIs del mayor, cobros por método, tickets de otros cajeros y números de asiento. Contradice la matriz de roles. | Sí, **Álvaro**: qué ve cada rol en el panel, o dividir el payload financiero del operativo. | No (lectura) | Corregido (`e3634d4`) |
| SEG-04 | Alta | Asistencia / Nómina | `AsistenciaController.php:79`✓ (`updateOrCreate`), `routes/web.php:102`✓ | `POST /asistencia` acepta cualquier `user_id` y `time_in` desde cualquier rol, sin compararlo con el usuario autenticado. Un estilista puede marcar o sobrescribir la asistencia de otro. Eso alimenta tardanzas y horas extra de la nómina. | Sí, **Álvaro**: quién puede marcar por otros (propuesta: solo `admin` y `alvaro`). | Indirecto (afecta nómina) | Corregido (`7f6cd45`); sigue corregido tras la fase A. Desde A5 (D4) el `contador` ya no marca asistencia: la ruta excluye al contador (`alvaro`, `admin`, `recepcion`, `estilista`) |
| SEG-05 | Alta | Adelantos (CxC) | `AdelantoController.php:74`✓, `routes/web.php:161-163`✓ (recepción incluida) | `DELETE /adelantos/{id}` no exige PIN ni verifica que el movimiento ya esté revertido. Se puede revertir varias veces o revertir una reversión, y cada una genera un asiento de efectivo. Además, cualquier recepcionista crea adelantos para cualquier empleado sin PIN. | Sí, **Álvaro**: PIN de supervisor para crear y revertir. | Sí (movimiento y asiento de reversión de CxC, §5.3) | Abierto |
| SEG-06 | Media | Asistencia | `routes/web.php:101-102`✓ (no existe la ruta); `AsistenciaController::salida` | `POST /asistencia/salida` no tiene ruta aunque el método existe y `AGENTS.md` la documenta. Las horas trabajadas y extra nunca se calculan. | Sí, **Álvaro**: ¿se usa? Definir la ruta (con el control de SEG-04) o eliminar el método. | Indirecto (nómina) | Corregido en la fase A (A8): ruta `POST /asistencia/salida` en el grupo `alvaro,admin,recepcion,estilista` y regla de actor de S4 en `salida()`; prueba `Permisos/AsistenciaSalidaPorRolTest`. Pendiente de bitácora (D): quién registró la salida (hoy `registrado_por` solo guarda quién marcó la entrada) |
| SEG-07 | Media | Portal del colaborador | `routes/web.php:372-383`✓ | `/portal/login` y el grupo `portal` están anidados en `auth` (según la lectura original). El colaborador no puede entrar sin cuenta ERP, y un usuario ya logueado puede probar credenciales ajenas. El login no tiene `throttle`. | Sí, **Álvaro**: ¿los colaboradores deben entrar sin cuenta ERP? | No | Abierto |
| SEG-08 | Media | Retiros / cierre fiscal | `RetiroController::store` (`routes/web.php:212`✓), `PeriodoContableController.php:175`✓ | Los retiros del propietario (contra patrimonio 3.3) los registran `admin` o `contador` sin su PIN. (Desde A2, D1, `admin` ya no entra a `/retiros`: solo `alvaro` y `contador`; sigue sin PIN.) El cierre fiscal genera asientos de cierre sin confirmación ni PIN. | Sí, **Álvaro**: PIN de supervisor en ambas. | No | Abierto |
| SEG-09 | Media | Inventario | `InventarioController.php:144`✓ (`destroy`) | Hace soft delete sin revisar existencias, lotes ni kárdex. Un producto con saldo sale del inventario, pero su valor sigue en `1.1.4`/`1.1.5`. | Sí, **Álvaro / administrador**: bloquear si hay existencia, lotes abiertos o movimientos. | Indirecto (kárdex vs. mayor) | Abierto |
| SEG-10 | Media | Mesa de cambio / cobro de crédito | `MesaCambioController` (operar, tasa oficial), `VentaController` (`/ventas/{id}/cobrar`) | La tasa es libre (mínimo 1). Origen y destino pueden ser cualquier caja o banco, no solo los del usuario. Cualquier rol de caja puede insertar la tasa oficial. El cobro de crédito acepta la tasa y el método (BAC/Lafise) que escribe el cajero. Nada pide PIN. | Sí, **Álvaro**: límites de tasa y PIN. | Sí (afecta el diferencial 4.6/7.5) | Abierto. Líneas no re-verificadas. |
| SEG-11 | Media | Nómina / RRHH | `EmpleadoController`, `NominaController`, `AusenciaController` | Sin segunda firma: `admin` crea empleados, fija salarios, procesa y anula nómina y aprueba ausencias. | Sí, **Álvaro** | No | Abierto |
| SEG-12 | Media | Contabilidad | `AsientoManualController.php:66`✓ | `contador` crea y reversa asientos manuales, importa el catálogo validado y cierra periodos, todo sin PIN. El controlador tolera 0.01 de descuadre antes de la validación exacta. No se verificó si el servicio bloquea asientos manuales contra cajas o bancos. | Sí, **Álvaro y el contador** | Sí (regla de cuadre y asientos manuales) | Abierto |
| SEG-13 | Media | Clientes / API | `routes/web.php:71-72`✓ | `/api/clients` y `/api/items` están en `auth` para todos los roles. Un estilista puede editar `credit_limit`, `credit_days` y el grupo con descuento, y borrar clientes sin historial. `/api/items` es un scaffold vacío. Consumidores externos: desconocidos. | Sí, **Álvaro**: política por rol; quitar `items` si no hay consumidores. | No (afecta la regla de crédito) | Abierto |
| SEG-14 | Media | Respaldos | `RespaldoController.php:34-37`✓ | El dump incluye hashes de contraseñas y PIN, y la descarga no deja registro. Usa `env()` directo, que falla con `config:cache`. El restore HTTP está deshabilitado por `HttpRestoreGate`, pero no hay restauración verificada. | Sí, **Álvaro**: quién descarga y prueba de restore. | No | Abierto. **Bug funcional**: no se corrige todavía (decisión del propietario, 2026-12-19) |
| SEG-15 | Media | Superficie de laboratorio | `routes/web.php:47-57`✓ (`__pilot-demo`), `CashDemoBoundary::rejectLegacy()` en unos 20 puntos | Hay un segundo login dentro del producto y código de laboratorio mezclado con producción. No se leyeron `PilotDemoController` ni `CashDemoBoundary`. | Sí, **Álvaro**: qué se retira de la versión estable. | Indirecto (`rejectLegacy` toca ventas, bancos, adelantos, caja, retiros, cambio y asientos manuales) | Corregido (`84172a1`: middleware `VerificarUsuarioActivo`) |
| SEG-16 | Media | PIN supervisor | `AutorizaPinSupervisor.php:56`✓ | PIN de 4 a 6 dígitos, con 5 intentos por minuto por usuario. Con una cuenta de recepción se recorren los 10,000 posibles en unas 33 horas. Los fallos no se registran. `roles_supervisor=['alvaro']` hace de Álvaro el único aprobador: sin su PIN no se aprueba ni se anula nada. | Sí, **Álvaro** | No | Abierto |
| SEG-17 | Media | Configuración / seguridad de la instalación | `.env` | Esta copia tiene `APP_DEBUG=true`, `APP_ENV=local` y la base real con usuario `root`. Hay que verificar que el instalador del salón no lo herede. | Sí, quien arma el instalador | No | Abierto |
| SEG-18 | Baja | Ausencias | `AusenciaController.php:87-152` | Un `admin` puede aprobar su propia ausencia, y `observaciones` en `rechazar` no se valida. | Sí, **Álvaro** | No | Abierto |
| SEG-19 | Baja | Ventas (UI) | `VentaController.php:993`✓ | `puedeAprobar` incluye `admin`, pero solo `alvaro` puede aprobar. La ruta de anular (`routes/web.php:156`✓) permite `admin,recepcion,contador`, y lo que lo contiene es el PIN estricto. | No | No | Abierto |
| SEG-20 | Baja | Manejo de errores | `BancoController.php:224`✓ y `:395`✓, `MesaCambioController.php:232`✓ | Devuelven `$e->getMessage()` al usuario. Un error SQL expone la consulta. | No | No | Abierto |

### CAJ: caja y flujo de cobro

| ID | Sev. | Módulo | Archivo:línea | Descripción | Decisión de negocio | Cambia reglas contables | Estado |
|---|---|---|---|---|---|---|---|
| CAJ-01 | Alta | Arqueo | `CajaController.php:91`✓, `:109`✓, `:146` y `:184` (sin re-verificar) | Cerrar sin `monto_fisico` pasa la validación `nullable` y se toma como 0. Todo el efectivo se registra como faltante (cuenta 7.4). Abrir sin `monto_apertura` abre la caja en 0. | No | No (validación) | Corregido (`1869b81`: conteo NIO y USD obligatorio al abrir y al cerrar) |
| CAJ-02 | Alta | Arqueo / fondos | `CajaController.php:174-190`, `FondosService.php:114-137` | El teórico del arqueo no resta depósitos, transferencias ni compras de divisas, y no suma entradas (venta de USD, banco→caja). `FondosService` sí resta las salidas. Resultado: pérdidas duplicadas, falsos sobrantes y aperturas del día siguiente con efectivo que ya está en el banco. | Sí, **Álvaro y el contador**: definición única de "efectivo teórico". | Sí | Corregido (`61e637d`, `EfectivoTurnoService`; las salidas aún sin caja (gastos, compras, retiros, nómina…) se ligan en los commits 10-15 del plan) |
| CAJ-03 | Alta | Arqueo / aprobaciones | `Venta.php:112-128`, `CajaController.php:174-178`, `AprobacionService.php:127-165` | Con `monto_venta=1`, casi toda venta queda retenida y sus pagos solo se registran al aprobar. Si la cajera cierra antes de la aprobación, el efectivo queda fuera del arqueo. Al aprobar, `ING-*` debita 1.1.1 otra vez, así que el mayor tiene el doble del efectivo físico. | Sí, **Álvaro**: bloquear el cierre con ventas propias retenidas, o registrar el efectivo retenido como partida aparte. | Sí | Corregido (`4b9086e`: partida aparte; aprobar y rechazar después del cierre, ver `PLAN-ACTIVO.md`) |
| CAJ-04 | Alta | Fondos / concurrencia | `BancoController.php:168-171`, `MesaCambioController.php:284-287`, `FondosService.php:85-95` | La disponibilidad de efectivo se calcula sin bloquear la sesión. Dos depósitos simultáneos pasan ambos y la caja queda en negativo. Un depósito durante el cierre queda fuera del arqueo. | No | No | Corregido (`88b4442`: candado sobre la caja en depósito, transferencia y mesa de cambio; `52b1ceb` en los cobros) |
| CAJ-05 | Alta | Caja chica | `ContabilidadService.php:1193`✓ (`'CCH-'.time()`), `CajaChicaController.php:78-86`✓ | Dos gastos en el mismo segundo chocan con `numero_asiento` UNIQUE y dan error 500. El saldo se lee sin bloqueo, así que dos gastos simultáneos pasan con el mismo saldo. | No | Indirecto (cambia el formato de `numero_asiento`) | Corregido (`a0021b9`: número por id y fondo bloqueado) |
| CAJ-06 | Alta | Caja / registro de errores | `CajaController.php:132`✓, `:212`✓, `CajaChicaController.php:111`✓ | `'request' => $request->all()` escribe el `pin_supervisor` en texto claro en `storage/logs`. | No | No | Corregido (`c1d4f59`) |
| CAJ-07 | Media | Caja | `CajaController.php:22`✓ | `puedeGestionarMontos` solo incluye `admin` y `contador`. `alvaro` abre y cierra en modo automático y no puede contar el efectivo. Probable olvido de la reestructuración RBAC. | Sí, **Álvaro** | No | Corregido (`1869b81`: todos cuentan, también Álvaro) |
| CAJ-08 | Media | Divisas | `DivisaService.php:27-41`, migración `2026_08_05_225833` | `saldos_moneda` no tiene índice UNIQUE. `lockForUpdate()` no bloquea una fila inexistente, así que dos primeros cobros en USD simultáneos crean dos filas y parten el saldo. | No | No (migración) | Corregido (`8b6f519`) |
| CAJ-09 | Media | Divisas / cierre | `CajaController.php:192-198` | El cierre no trata los USD físicos. Quedan ligados a la sesión cerrada, y el turno siguiente arranca en 0 (un vuelto en USD falla y el arqueo los ignora). | Sí, **Álvaro**: exigir USD = 0 al cerrar, o traspasarlos. | No | Corregido (`1869b81`: se cuentan al cerrar y pasan a la apertura siguiente a su costo) |
| CAJ-10 | Media | Libro de pagos | `LibroPagosService.php:116`✓, `:138-143` | Si no hay caja abierta, el pago en USD se crea con su asiento 1.1.1.2 sin movimiento físico (`continue`). Un `catch (\Exception)` convierte cualquier error de base de datos en "no hay suficientes dólares". | No | No | Parcial (`52b1ceb`: sin caja abierta el cobro en efectivo se rechaza; el `catch` genérico sigue) |
| CAJ-11 | Media | Asiento de arqueo | `ContabilidadService.php:889`✓, `:905`✓, `:916`✓, `:1186-1187` | El faltante va a 7.4 y el sobrante acredita 7.3 (una cuenta de gasto). El catálogo del contador define Faltante en Caja como 1.1.6 y Sobrantes de Caja como 4.5.1 (ver FIN-01). `->first()->id` lanza un error nulo sin mensaje de dominio si falta la cuenta. | Sí, **el contador** | Sí | Abierto |
| CAJ-12 | Media | Caja chica | `CajaChicaController.php:61-115`, `routes/web.php:177-179`✓ | El gasto acredita 1.1.1, pero el arqueo no lo resta, no exige turno abierto y no tiene anulación ni reversión (contradice §5.3). El fondo de C$ 2,000 (`:36`) nunca se contabiliza. | Sí, **Álvaro y el contador**: requiere decisión de diseño. | Sí | Abierto |
| CAJ-13 | Media | Caja chica | `CajaChicaController.php:85`✓ | Hace `return back()` dentro de una transacción abierta, sin `rollBack()`. | No | No | Abierto |
| CAJ-14 | Media | Caja chica / permisos | `routes/web.php:177`✓ (`role:admin,contador,alvaro`), menú del layout, `AccesoFinanzasContadorTest::test_recepcion_mantiene_sus_rutas_de_caja` | La ruta excluye a recepción, pero el menú se la muestra y la prueba espera 200. Una de las tres es incorrecta. | Sí, **Álvaro**: ¿recepción usa caja chica? | No | Abierto |
| CAJ-15 | Media | Arqueo / controles | `CajaController` (cierre) | Para recepción el monto físico es igual al teórico, así que la diferencia siempre es 0. `admin` y `contador` digitan los montos sin segunda persona. | Sí, **Álvaro** | No | Corregido (`1869b81`: conteo ciego para todos; el primer conteo se congela y cambiarlo exige el PIN de otra persona) |
| CAJ-16 | Baja | Validación numérica | `payments.*.monto`, `monto_usd`, caja chica; `DivisaService.php:43-48`, `:84` | Aceptan más de 2 decimales. `DivisaService` opera con `float` y, sin guarda de monto ≤ 0, un cero con saldo cero da división entre cero. | No | No | Abierto |
| CAJ-17 | Baja | Caja chica | `CajaChicaController.php:24-43` | `GET /caja-chica` crea tipos de gasto y la caja y cambia el responsable. `firstOrCreate` con `estado` en la clave choca con `UNIQUE(codigo)` si la caja existe inactiva. | No | No | Abierto |
| CAJ-18 | Baja | Caja | `CajaController.php:127`, `:207` | `catch (\Exception)` devuelve un mensaje genérico. Las reglas de dominio no llegan al cajero, y los `Error` de PHP no se capturan. | No | No | Abierto |
| CAJ-19 | Baja | Caja / sesión | `AutenticacionController.php:65-86` | El bloqueo de logout es correcto. Si el usuario se desactiva con la caja abierta, la sesión queda abierta indefinidamente. | Sí, **Álvaro**: cierre forzoso. | No | Abierto |

### FIN: contabilidad y reglas de negocio

| ID | Sev. | Módulo | Archivo:línea | Descripción | Decisión de negocio | Cambia reglas contables | Estado |
|---|---|---|---|---|---|---|---|
| FIN-01 | Alta | Catálogo contable | `database/seeders/ContabilidadBaseSeeder.php` frente a `docs/Catalogo de cuentas proporcionado por el contador.xlsx` | El catálogo del código no coincide con el del contador (tabla siguiente). Se reporta sin corregir, como exige `CLAUDE.md`. Los CSV `docs/AC_05B4A_*` son un volcado de la base de desarrollo marcado "PENDIENTE DE CONFIRMACIÓN" y no sirven como referencia. | Sí, **el contador y Álvaro**: cuál catálogo manda. | Sí | Abierto |
| FIN-02 | Media | Ventas / aprobaciones | `config/salon.php:46`✓ (`monto_venta=1`), `roles_supervisor=['alvaro']` | Toda venta de `recepcion`, `admin` o `contador` desde C$ 1 queda retenida, y solo Álvaro la libera. `AGENTS.md` §6.1-6.2 dice que `admin` también es supervisor, lo cual es falso con la config actual. Mientras no se apruebe, la venta no tiene asiento, inventario ni comisión. | Sí, **Álvaro**: ¿es el umbral deseado? | Indirecto | Abierto |
| FIN-03 | Media | Ventas | `VentaController::store` | No hay idempotencia fuera del flujo de prestación compartida. Un doble envío podría crear dos ventas. **Hipótesis: no probada.** | No | No | Por confirmar con prueba |
| FIN-04 | Baja | Libro de pagos / vuelto USD | `LibroPagosService` | `monto` se redondea a 2 decimales y `valor_nio` es exacto. Al reconvertir pueden diferir por centavos. **Hipótesis: no probada.** | No | No | Por confirmar con prueba |
| FIN-05 | Media | Ventas / asiento de cobro | `ContabilidadService.php:281` (rama `else` de `$cuentaDestinoFondos`, líneas 276-283) | Cuando la venta no es `bac` ni `lafise` y la moneda es USD (`usd` o `dolar`), el fondo destino se resuelve con `getCuentaIdByCodigo('1.1.2')`. `1.1.2` es el grupo "Bancos": en `ContabilidadBaseSeeder` tiene `permite_movimiento = false`, y las cuentas de dólares en efectivo se contabilizan en `1.1.1.2` en el resto del servicio (líneas 241, 265, 634, 734). Un cobro en USD que cayera en esa rama debitaría una cuenta de grupo, no una subcuenta de caja o banco. **No se verificó si la rama es alcanzable ni si existen asientos así**: la consulta Q8 de `docs/consultas-catalogo.sql` lo comprueba. | Sí, **el contador**: a qué cuenta va un cobro en USD sin método bancario. | Sí (cambia la cuenta de destino del asiento) | Abierto. Se registra sin corregir (decisión del propietario, 2026-12-19). |
| FIN-06 | Baja | Balance / catálogo | `PeriodoContableController.php` (`CODIGO_UTILIDAD_EJERCICIO = '3.99'`, línea calculada del balance) | El balance agrega una línea "Utilidad / Pérdida del Ejercicio" con código `3.99` construida en memoria (`new CuentaContable`, nunca guardada). No existe en el catálogo ni en `config/cuentas.php`, y `CatalogoActualTest` (T2) fija ese código en el resultado. Si el catálogo del contador define otro código o tratamiento para la utilidad del ejercicio, hay que decidirlo en el despliegue 5+8; hoy es solo una constante de presentación y ningún asiento puede usarla. Excluida de `SinLiteralesContablesTest` con comentario. | Sí, **el contador**: código y tratamiento de la utilidad del ejercicio en el balance. | No (presentación) | Abierto. Registrado en el paso 3 del Plan A. |

**Diferencias entre el catálogo del código y el del contador (FIN-01):**

| Uso en el flujo | Código | Catálogo del contador |
|---|---|---|
| Ventas de productos | 4.4 Venta de Productos | 4.2 Venta de Productos (4.4 es "Clases VIP") |
| Descuentos | 4.5 Descuentos sobre Ventas | 4.5 es "Otros Ingresos"; descuentos es 4.5.2 |
| BAC | 1.1.2.2 | 1.1.2.5 (NIO) y 1.1.2.6 (USD); 1.1.2.2 es Lafise |
| Caja USD | 1.1.1.2 | No existe; 1.1.1.1 es "Caja Chica" |
| Retiros del propietario | 3.3 | 3.1.6 |
| Adelantos de salario | 1.1.6 | 1.1.7 (1.1.6 es "Faltante en Caja") |
| Faltante / sobrante de caja | 7.4 / 7.3 | 1.1.6 / 4.5.1 |

Coinciden 1.1.1, 1.1.2.1 (Lafise), 1.1.3, 1.1.4, 1.1.5, 4.1, 5.1 y 5.2. Las cuentas 4.6, 4.7, 7.x, 2.1.5 y 2.1.6 del código no aparecen en el xlsx.

### ENT: entorno y pruebas

| ID | Sev. | Módulo | Archivo:línea | Descripción | Decisión de negocio | Cambia reglas contables | Estado |
|---|---|---|---|---|---|---|---|
| ENT-01 | Alta | Pruebas | `.env.testing` (`SALON_TEST_DB_RESET_ALLOWED=0`), `tests/TestCase.php` | Ningún test con `RefreshDatabase` puede correr. `docs/PRUEBAS_SEGURAS.md` documenta solo un caso (0.6, 2026-11-12). No hay registro de una suite completa en verde. | Sí, **Álvaro**: autorizar el flag en `1` de forma temporal, solo contra `salon_erp_test`. | No | Abierto |
| ENT-02 | Alta | Pruebas | `tests/Feature/VentaPagosMixtosTest.php`, `VentaCicloVidaTest.php` | Probablemente obsoletas. Venden como `recepcion` y esperan una venta cobrada al instante, pero hoy queda retenida. Llaman a `anular` sin PIN y con `admin`. **Inferido por lectura, no ejecutado.** | No | No | Por confirmar |
| ENT-03 | Media | Cobertura | `tests/` | No encontré prueba dedicada para: aprobaciones y PIN, logout con caja abierta, `AdelantoController::destroy`, retiros, caja con PIN, reportes y respaldos (solo el gate del restore), notificaciones, `RrhhController`, propinas. Los tests de aprobación existentes solo usan `pendiente_aprobacion` como fixture. | No | No | Abierto |
| ENT-04 | Media | Scripts peligrosos | `tests/Support/isolation-snapshot.php`, `tests/Support/development-rebuild*.php` | Usan `root` sobre `salon_erp` (la base real). `isolation-snapshot` solo lee, pero `development-rebuild*` exigen la base real. No están en las suites. | No | No | Abierto |
| ENT-05 | Media | Pruebas frágiles | `AccountingPolicyInstallationTest.php:27` | Asume 79 migraciones registradas. Hay 86 archivos y `docs/` menciona 73. 22 archivos Feature no usan `RefreshDatabase` y 18 sí, así que el resultado depende del orden. Se corren mejor por grupos. | No | No | Abierto |
| ENT-06 | Media | Guardia de base | `tests/Support/TestDatabaseSafety.php`, `PilotDemoReadOnlyTest.php:53`, `AccountingBankChargeSimulationTest.php:85` | El guardia solo cubre clases que heredan de `Tests\TestCase`. PDO directo, `Artisan` y los ~20 `*-worker.php` no se revisaron. Dos pruebas cambian la config a `salon_erp` a propósito para comprobar el rechazo; falta confirmar que el rechazo ocurre antes de abrir conexión. | No | No | Abierto |
| ENT-07 | Media | Entorno local | `composer.json:50`✓ | El `php` del PATH es 8.5 y no tiene `pdo_mysql`. `composer test` ejecuta `config:clear` y luego `artisan test`, y los docs piden no usarlo. | No | No | Abierto |
| ENT-08 | Media | Respaldos de pruebas | `E:\salon-erp-backups` (solo lectura) | Falta verificar hoy que `salon_erp_tester` solo tenga permisos sobre `salon_erp_test` (la barrera real, en MySQL). No hay evidencia de un respaldo reciente de `salon_erp`. El dump de `salon_erp_test` que cita `docs/` no se comprobó. | Sí, **Álvaro**: respaldo previo a correr la suite. | No | Abierto |

### DOC: documentación, origen del instalador y legacy

| ID | Sev. | Módulo | Archivo:línea | Descripción | Decisión de negocio | Cambia reglas contables | Estado |
|---|---|---|---|---|---|---|---|
| DOC-01 | Media | Documentación | `AGENTS.md` §3, §4, §6 | Desactualizado en varios puntos: dice que `admin` tiene bypass (solo `alvaro`); que `tests/` solo tiene ejemplos (existen pruebas reales); que `admin` también supervisa (la config dice `['alvaro']`); que `routes/api.php` declara `apiResource` (está vacío, las rutas viven en `web.php`); y que existe `POST /asistencia/salida`. | No | No | **Corregido** (2026-12-19): `AGENTS.md` reducido a reglas esenciales con esos puntos corregidos; el detalle, con anotaciones "Corrección DOC-01", pasó a `docs/ARQUITECTURA.md` y `docs/REGLAS-FINANCIERAS.md`. También se corrigió el rol de `/aprobaciones` (`role:alvaro`) y el umbral por defecto (`monto_venta = 1`). Quedan como decisión de Álvaro: caja chica para recepción y quién puede anular ventas (ver `docs/PLAN-ACTIVO.md`) |
| DOC-02 | Baja | Documentación | `docs/pendientes-demo-a-principal.md`, `AutenticacionController.php:65-86` | Dice que falta el bloqueo de logout, pero ya existe en el principal. Falta confirmar que sea idéntico al de la demo y añadir un test. El rediseño del balance sigue pendiente. | No | No | Abierto |
| DOC-03 | Media | Documentación | `docs/` | Unos 110 archivos de fases (H, AC, LAB, DEMO) sin índice que distinga lo vigente de lo histórico. | No | No | Abierto |
| DOC-04 | Media | Instalador | `E:\salon-pilot-build`, `E:\salon-lab-w15` | No se encontró un instalador `.exe` de la app. El único `.exe` propio es `IsoCreator.exe`. `CLAUDE.md` dice que estas carpetas documentan el `.exe`, y eso no se confirma. `salon-pilot-build/app` es una tercera copia del código. | Sí, **Álvaro**: dónde y con qué herramienta se genera el `.exe`. | No | Abierto |
| DOC-05 | Baja | Mantenibilidad / legacy | `ContabilidadService` (2101 líneas), `VentaController` (1003), closure `/pos` (`routes/web.php:131`✓) | Reglas concentradas en archivos grandes. `/agenda` ya se movió a `CitaController` (commit `df7a672`). Código legacy sin decisión: `Nomina` antigua, flujo antiguo de CxP, scaffold `/api/items`. | Sí, **Álvaro**: qué se elimina. No borrar sin confirmación. | No | Abierto |

## Decisiones pendientes

| # | Decisión | De quién | Hallazgos |
|---|---|---|---|
| 1 | ¿Cuál catálogo de cuentas manda: el del código o el del contador? Hay que decidir caso por caso (4.2/4.4, 4.5, BAC, caja USD, 3.3 vs 3.1.6, 1.1.6 vs 1.1.7, 7.3/7.4). | Contador y Álvaro | FIN-01, CAJ-11 |
| 2 | Definición única de "efectivo teórico" del turno (depósitos, transferencias, compras y ventas de USD, caja chica, ventas retenidas). | Álvaro y contador | CAJ-02, CAJ-03, CAJ-12 |
| 3 | Ventas retenidas al cerrar caja: bloquear el cierre, o tratar el efectivo como partida aparte. | Álvaro | CAJ-03 |
| 4 | ¿Se mantiene `monto_venta=1` y Álvaro como único aprobador y supervisor de PIN? ¿Qué pasa si Álvaro no está? | Álvaro | FIN-02, SEG-16, SEG-19 |
| 5 | Qué puede hacer `admin` sobre usuarios: crear `contador` y `recepcion` sí, `alvaro` no (supuesto). Contraseña y PIN de Álvaro solo por él. | Álvaro | SEG-01 |
| 6 | Qué roles ven los datos financieros del panel BI. | Álvaro | SEG-03 |
| 7 | PIN de supervisor en: adelantos (crear y revertir), retiros, cierre fiscal, mesa de cambio, cobro de crédito, asientos manuales, mermas y compras. | Álvaro | SEG-05, 08, 10, 12 |
| 8 | Quién puede registrar asistencia de otros, y si se activa `salida` (activada en A8; la regla de S4 queda a validar). | Álvaro | SEG-04, SEG-06 |
| 9 | ¿Recepción usa caja chica? Hay que alinear ruta, menú y prueba. | Álvaro | CAJ-14 |
| 10 | ¿`alvaro` cuenta el efectivo en su propio cierre? | Álvaro | CAJ-07 |
| 11 | Qué se hace con los USD físicos al cerrar el turno. | Álvaro | CAJ-09 |
| 12 | Diseño de caja chica: conexión con la caja física, reversión del gasto y contabilización del fondo de C$ 2,000. | Álvaro y contador | CAJ-12 |
| 13 | ¿Los colaboradores entran al portal sin cuenta ERP? | Álvaro | SEG-07 |
| 14 | Qué se retira de la versión estable: `__pilot-demo`, `CashDemoBoundary`, `/api/items`, `Nomina` antigua, CxP antiguo. | Álvaro | SEG-13, 15, DOC-05 |
| 15 | Política de respaldos: quién descarga el SQL, y prueba de restore en una base desechable. | Álvaro | SEG-14, ENT-08 |
| 16 | Autorizar `SALON_TEST_DB_RESET_ALLOWED=1` temporal y el respaldo previo, y si se corren primero los 9 archivos financieros o toda la suite. | Álvaro | ENT-01, ENT-08 |
| 17 | Dónde se genera el `.exe` del salón y de qué carpeta toma el código. | Álvaro | DOC-04 |
| 18 | Si se exige validar fondos disponibles en pagos de compra al contado (hoy no se valida, `AGENTS.md` §5.9). | Álvaro | Documentado, sin ID propio |

## No verificado

**Ejecución**
- No se ejecutó ninguna prueba ni consulta a la base de datos. Todos los hallazgos salen de leer código.
- No se verificó hoy el preflight de MySQL: que `salon_erp_tester` exista, sus `GRANTS`, y que `SELECT` sobre `salon_erp.users` falle.
- No se comprobó si las pruebas existentes pasan o fallan hoy (ENT-02 es inferencia).
- Las hipótesis FIN-03 (doble envío) y FIN-04 (redondeo del vuelto USD) no están probadas.
- CAJ-02 a CAJ-04 se derivan del código. Ninguno se reprodujo.

**Código no leído o no leído a fondo**
- `PilotDemoController`, `PilotDemoAccess`, `CashDemoBoundary` y las rutas `CashRefund*`/`CashDemo*` (desactivadas por `config/salon.php`).
- `ProveedorController`, `ServicioController`, `FormulaController` y `RrhhController::propinasStore`.
- Las vistas Blade.
- `AccountIntegrityService` y `ContabilidadService`: si bloquean asientos manuales contra cajas o bancos.
- `config/backups.php` (por el código, el restore HTTP está desactivado por defecto).
- Los ~20 `*-worker.php` de concurrencia y `TestDatabaseSafety` para código que no herede de `TestCase`.
- `AGENTS.md` §5.x frente al código, y si los portes de la demo coinciden con el principal.

**Referencias de código**
- Las líneas sin ✓ no se re-verificaron el 2026-12-19. De SEG-07 se verificaron las líneas de las rutas del portal (`routes/web.php:372-383`), pero no su anidación dentro de `auth`; esa viene de la lectura original.

**Carpetas auxiliares**
- No se leyó `E:\salon-lab-w01\secrets` (credenciales DPAPI). No se revisó el contenido de los binarios de `salon-lab-w15` ni de `salon-pilot-build`.
- No se pudo confirmar dónde se genera el instalador `.exe` (DOC-04).
- No se comparó el código de la demo contra el principal.

**Aplicabilidad**
- Los puntos de `.env` (SEG-17) describen esta copia de desarrollo, no la instalación del salón.

## Hallazgos nuevos durante la fase de seguridad (2026-12-19)

| ID | Gravedad | Dónde | Descripción | Estado |
|---|---|---|---|---|
| SEG-13 | Alta | `VentaController::store` | Cada venta escribía en `storage/logs` todos los headers y cookies (sesión y CSRF). | Corregido (`c1d4f59`: solo `user_id` y ruta) |
| SEG-14 | Media | `EmpleadoController::update` | Sin expediente `employees` y sin `salario_fijo` en el formulario da 500 (`salario_base` null). | Abierto. **Bug funcional**: no se corrige todavía (decisión del propietario, 2026-12-19) |
| SEG-15 | Media | Middleware `auth` | Un usuario dado de baja con la sesión ya abierta sigue dentro; solo S1 bloquea el login nuevo. | Corregido (`84172a1`: middleware `VerificarUsuarioActivo`) |
| SEG-16 | Baja | `storage/logs` | Los logs anteriores a S5 pueden contener PIN, claves y cookies. Rotar PIN y purgar logs (acción del propietario). | Abierto |

## Observaciones de la fase A (2026-12-20)

Puntos que documentaron los agentes al implementar A2 a A8. No se corrigieron en la fase A, y ninguno cambia reglas contables.

| # | Observación | Propuesta o destino |
|---|---|---|
| a | `CitaController::destroy` está vacío: responde 200 sin borrar ni cancelar nada. | Borrado o cancelación con bitácora en la fase D (D2, D9) |
| b | Una salida de asistencia no posterior a la entrada no se guarda ni se recalcula, y responde 200 como si se hubiera registrado (sin horas calculadas). | Proponer 422 |
| c | `$request->validate()` fuera de `/api` redirige (302) en lugar de responder 422 JSON; afecta `AsistenciaController::store()` y `POST /ventas/{id}/anular`. `salida()` ya responde 422 explícito. | Unificar el manejo de errores de validación para las rutas web que usa `fetch()` |
| d | El dashboard muestra al contador el conteo de citas del día, aunque D2 le quita la agenda. | Preguntar a Álvaro (ver `PLAN-ACTIVO.md`) |
| e | En `/historial-ventas` el modal ya dice "PIN de Álvaro", pero apertura, cierre y caja chica siguen diciendo "PIN de seguridad". | Fase D (PIN por acción) |
| f | `welcome.blade.php` enlaza a `/dashboard` (plantilla sin uso). | Retirar o corregir con el código legacy |
| g | Pint marca `ClienteController.php` (imports y operadores) desde antes de A4. | Formato, en un commit aparte |
| h | `/bancos` responde 500 en `salon_erp_test` por falta de la moneda base NIO sembrada; sus páginas solo se pueden probar en autorización. | Sembrar la moneda en las fixtures (ver el arreglo de fixtures de REQUISITOS §6) |
| i | `VentaCicloVidaTest` anula como `admin` sin PIN: está obsoleta (ver `PLAN-ACTIVO.md`, aviso del paso 1). | Reescribir con retención y PIN, o retirar |
| j | `clients/show.blade.php` sigue mostrando a recepción el grupo y las condiciones de crédito (solo lectura). | Decidir si se oculta (D3 limita lo que recepción puede modificar, no lo que ve) |
| k | `salon_erp_test` tiene 3 rojos preexistentes en `SaleCancellationEvidenceTest` (`test_paid_service_without_bom_needs_no_stock_return`, `test_credit_sale_has_applied_stock_without_payments`, `test_approved_sale_reverses_once_and_keeps_fractional_algorithm`). | Ya estaban en el baseline medido el 2026-12-20 antes de editar |
