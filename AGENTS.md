# AGENTS.md - Salon ERP

Reglas esenciales. El detalle vive en `docs/ARQUITECTURA.md` (mapa del código, módulos, rutas, implementación) y `docs/REGLAS-FINANCIERAS.md` (reglas financieras, de inventario y de autorización completas). Si algo de aquí contradice al código, gana el código y se corrige el documento. `CLAUDE.md` tiene prioridad sobre este archivo.

## 1. Propósito

Salon ERP es el sistema operativo, administrativo y financiero de Álvaro Rugama Make Up Studio. No es un POS aislado: ventas, caja, inventario, nómina, CxC/CxP, bancos, divisas y contabilidad están relacionados y requieren trazabilidad de extremo a extremo. Al modificarlo se conservan la integridad financiera y de inventario, la compatibilidad con los datos existentes y una operación clara para cada rol.

## 2. Stack y mapa mínimo

Laravel (PHP) con MySQL; Blade, Alpine.js y Vite. Las versiones de `composer.json` y `package.json` son la referencia; la presencia de Sanctum no prueba que una ruta API esté protegida.

- `routes/web.php`: interfaz, autenticación, grupos por rol y los endpoints `/api/*` (clients, items, appointments) y `/panel/api/*`, todos con sesión web y CSRF. `routes/api.php` está vacío.
- `app/Services/`: reglas financieras y de inventario (`ContabilidadService`, `DivisaService`, `FondosService`, `InventarioService`, `CompraService`, `NominaService`, `AprobacionService`). Hay lógica en closures de `routes/web.php` y en archivos grandes (`ContabilidadService`, `VentaController`): seguir el flujo concreto antes de asumir una capa uniforme.
- Los nombres físicos de tablas conservan nombres heredados en inglés (`sales`, `items`, `advances`, `cash_sessions`): inspeccionar modelos y migraciones.
- `public/build/` lo genera Vite: no se edita a mano.

## 3. Reglas financieras (detalle: `docs/REGLAS-FINANCIERAS.md` §5)

- **Partida doble y atomicidad (§5.1):** toda operación que cambie una posición financiera guarda sus movimientos y su asiento en una operación atómica. Nunca confirmar un asiento desequilibrado: `validarCuadre()` compara centavos enteros, sin tolerancia. Si falla un paso, se revierte todo. Identificar quién es dueño de la transacción y no agregar commits prematuros. Importes a dos decimales; tasas y costos a seis.
- **Catálogo y períodos (§5.2):** resolver cuentas contra el catálogo (`Cuentas::id()` / `config/cuentas.php`); no inventar ni sustituir códigos en controladores. Los retiros del propietario van contra patrimonio `3.3`, nunca a gasto. Un período cerrado bloquea la operación; no saltarse ese bloqueo.
- **Reversión y borrado (§5.3):** nunca borrado físico de movimientos financieros, asientos, pagos, CxC/CxP ni registros de auditoría. Se corrige con movimiento y asiento de reversión vinculados. Las facturas no se borran: `VentaController::anular()` (motivo obligatorio, PIN de autorizador, queda en la bitácora) las pasa a `anulada` con asientos espejo `REV-*`. Una ruta `DELETE` no autoriza borrado físico.
- **Multimoneda (§5.4):** NIO es la moneda base. Saldo segregado por moneda y ubicación; `DivisaService` solo dentro de una transacción (`lockForUpdate()`); `costo_promedio_ponderado` es `decimal(15,6)`. No regresar al asiento de cambio anterior (salida de USD a costo promedio; diferencial a `4.6`/`7.5`). Los importes de `pagos` están siempre en NIO (`valor_nio`); no re-normalizar con la tasa de un pago en USD.
- **Inventario (§5.5, §5.9):** FIFO con `lockForUpdate()` dentro de una transacción; el kárdex (`stock_ledger_entries`) es inmutable y su saldo corrido se escribe con `StockLedger::registrar()`. El COGS lo dicta el ledger, nunca `precio_c` ni el promedio posterior al consumo. No dejar inventario negativo. Compras solo por `CompraService`; la anulación de compra revierte sin borrar.
- **Nómina y comisiones (§5.6):** la nómina consume comisiones congeladas (`ComisionGenerada`), no recalcula con el porcentaje actual. Wizard `previsualizar` → `procesar` (atómico) en `NominaService`. Nunca una colilla con neto negativo. El asiento `NOM-*` debe mantener el cuadre de `tests/Feature/NominaCorridaTest.php`. La anulación genera `REV-NOM-*` y reabre comisiones, propinas y cuotas; nunca se borran colillas. Las propinas pasan por custodia `1.1.1.3` / `2.1.6`.
- **Bancos (§5.7):** comisión bancaria al gasto `6.9` dentro del asiento de la transferencia; cargos/abonos directos con asiento `CBA-*`; la conciliación solo se guarda con diferencia C$ 0.00 y nunca auto-contabiliza la diferencia; movimientos bancarios no se borran. Cuentas nuevas: sembrarlas, no hardcodearlas.
- **Clientes y servicios (§5.8):** la guarda de crédito (`Cliente::motivoBloqueoCredito()`) se evalúa dentro de la transacción con `lockForUpdate()`; un `discount` explícito prevalece sobre el del grupo; en el asiento de venta el HABER de ingresos es el BRUTO (el descuento va a `4.5`); el IVA aún no entra al asiento; la reversión de inventario usa los consumos guardados (`consumosDeDetalle()`).
- **Dashboard (§5.10):** el panel lee solo del Libro Mayor (`DashboardService`), excluyendo siempre `cierre_fiscal`, con el mismo criterio que el Estado de Resultados. No regresar a sumas de `sales`.

## 4. Autenticación y autorización (detalle: `docs/REGLAS-FINANCIERAS.md` §6)

- Solo **`alvaro`** (Propietario) tiene bypass global en `RoleMiddleware`; **`admin` no tiene bypass** y entra solo donde se enumera. La firma de `RoleMiddleware::handle` es variádica (`string ...$roles`): no regresar a un solo parámetro. Al cambiar permisos, evaluar el bypass de `alvaro` explícitamente.
- Matriz vigente tras la fase A (fuente de los requisitos: `docs/REQUISITOS-Y-DECISIONES.md` §0, D1-D9; `alvaro` entra siempre por bypass):
  - Contabilidad (diario, mayor, resultados, balance, catálogo, asientos, periodos, cierre, gasto contable, políticas de ensayo), dashboard `/` y `/panel/api/datos|movimientos|bitacora` → `alvaro`, `contador` (la bitácora del contador, solo lo contable).
  - Retiros del propietario → `alvaro`, `contador` (`admin` no). Reportes, CxP, bancos → `admin`, `contador`, `alvaro`.
  - POS, ventas, historial, cobrar, arqueo/apertura/cierre de caja, adelantos, mesa de cambio → `recepcion`, `contador`, `admin`, `alvaro`. Anular venta → `admin`, `recepcion`, `alvaro` (el contador no, D5), con PIN de supervisor. Facturar una cita (`POST /sales/bill-appointment/{cita}`) → `recepcion`, `admin`, `alvaro` (el contador no, D13).
  - Caja chica (`/caja-chica`, `/caja-chica/gasto`, D10) → `recepcion`, `admin`, `contador`, `alvaro`. Cada gasto exige el PIN de un autorizador (modo estricto, hoy solo Álvaro), nunca el propio. Recepción no queda como responsable de la caja (`CajaChicaController::index`).
  - Inventario, compras, proveedores, mermas, fórmulas/servicios, respaldos, RRHH, empleados, ausencias, turnos, propinas, nómina (wizard, procesar, estructuras, anular) → `admin`, `alvaro`. Excepción D4: `contador` con solo lectura de nómina (corridas, colillas, estructuras, legacy) e inventario (inventario, kárdex y exportaciones, alertas de caducidad, `/mermas` GET, `/compras/{id}`); sin `/nomina/wizard`, sin compras ni proveedores, sin RRHH.
  - `/aprobaciones` y `/autorizaciones` (matriz acción × autorizadores) → solo `alvaro`.
  - Agenda y `/api/appointments`: lectura `alvaro`, `admin`, `recepcion`, `estilista` (ve todas las citas); escritura (crear, cambiar estado, editar) `alvaro`, `admin`, `recepcion`; `contador` sin acceso (D2). Las citas **no se borran** (D11): se cancelan (`cancelada`, `no_asistio`) y se reactivan (`pendiente`) por estado; no existe `DELETE /api/appointments/{id}`.
  - Clientes (web y `/api/clients`): ver, crear y editar `alvaro`, `admin`, `recepcion` (recepción solo contacto: el servidor ignora `customer_group_id`, `credit_limit` y `credit_days` sin 403); borrar `alvaro`, `admin`; `estilista` y `contador` sin módulo (D3). `POST /clientes/grupos` → `admin`, `alvaro`.
  - Asistencia (`GET`/`POST /asistencia`, `POST /asistencia/salida`) → `alvaro`, `admin`, `recepcion`, `estilista`; el contador no. Marcan a otros `alvaro`, `admin`, `recepcion`; el resto solo la propia (S4). Una salida no posterior a la entrada responde 422 y no guarda nada.
  - Notificaciones y portal → todos con sesión. Inicio por rol (`Usuario::rutaInicio()`): `alvaro` y `contador` `/`, `admin` `/bancos`, `recepcion` `/pos`, `estilista` `/agenda`.
- Menú (`layouts/app.blade.php`): si se mueve una ruta de grupo, actualizar su entrada. `MenuCoherenteConRutasTest` comprueba que el menú no muestre enlaces que la ruta niega.
- **PIN por acción y bitácora (fase D):** la única puerta es `AutorizaPinSupervisor::autorizarAccion($request, 'clave', $contexto)` (rate limit 5/min; el antiguo `autorizarPin()` se retiró). La política de cada acción (si vale el PIN propio, si Álvaro queda exento) vive en `config/bitacora.php` (`pin`); los autorizadores delegados, en la tabla `accion_autorizadores`, que solo `alvaro` edita en `/autorizaciones` (Álvaro siempre autoriza). `config('salon.seguridad.roles_supervisor')` y `aprobaciones.roles_supervisor` siguen en `['alvaro']`. Exigen PIN de autorizador: anular venta, eliminar producto, dar de baja un servicio (`servicio.eliminar`, también Álvaro teclea el suyo), descuento manual (Álvaro exento del PIN, no del motivo), abrir caja (también Álvaro teclea el suyo), gasto de caja chica y aprobar/rechazar ventas y compras retenidas. El cierre de caja conserva el PIN propio. **Llamar a `autorizarAccion` antes de abrir la transacción** para que un `pin_fallido` sobreviva al rollback.
- **Bitácora (`bitacora_acciones`, inmutable):** `BitacoraService::registrar()` se llama **dentro de la transacción de la acción** (si hay rollback, la fila desaparece) con quién la pidió, quién autorizó, pantalla, documento, motivo y valores antes/después (nunca PIN ni contraseñas). Exigen motivo (mín. 5): anular venta, eliminar producto, descuento manual, asiento manual y su reversión, merma, apertura de kárdex, cierre de caja con diferencia, rechazos de aprobación, cierre de período, **cambio** de precio de artículo o servicio (el alta se registra sin motivo), baja de servicio, baja de proveedor, anulación de una corrida de nómina (`nomina.anular`), reversión de un movimiento de adelanto (`adelanto.revertir`, que además no se puede revertir dos veces), editar o eliminar una cuenta del catálogo (`catalogo.cuenta`; el alta y la importación lo aceptan sin exigirlo), baja de usuario y cambio de usuario en rol, correo, sueldo, comisiones, contraseña o PIN (solo se guarda que cambiaron, nunca el valor). Las acciones del catálogo son las de `config/bitacora.php` (tabla con controlador y prueba en `docs/BITACORA-ACCIONES.md`); una acción nueva sensible se agrega allí y se instrumenta con prueba. `tests/Feature/Permisos/BitacoraCoberturaRutasTest.php` falla si una ruta POST/PUT/PATCH/DELETE de contabilidad, inventario, caja, nómina o usuarios no registra en la bitácora ni está en su lista de excepciones con justificación: al agregar una ruta de escritura, clasificarla allí. El panel (`/`, pestaña Bitácora; `GET /panel/api/bitacora`) la lee: `alvaro` ve todo; `contador` solo lo contable ejecutado, **filtrado en el servidor**.
- **Pre-aprobación:** toda venta de un rol que no sea `alvaro` queda en `pendiente_aprobacion` (umbral `monto_venta = 1`) sin tocar inventario, pagos, divisas, comisiones ni contabilidad hasta que `alvaro` la apruebe con PIN. `AprobacionService::aprobarVenta` ejecuta todo.
- El logout está bloqueado con una `SesionCaja` abierta; la caja no se abre ni cierra sola. El bloqueo avisa en cualquier pantalla (`with('error')` + `cerrar_caja_url`, botón «Cerrar mi caja» hacia `/caja/arqueo`).
- **Decisiones pendientes de Álvaro** (no asumir): si `/ventas/{id}/anular` (D5: ruta `admin,recepcion`, el contador fuera, PIN de supervisor en modo estricto) debe restringirse aún más; portal del colaborador dentro del grupo `auth` (no describirlo como login independiente). `/asistencia/salida` ya tiene ruta desde A8 (SEG-06 corregido).

## 5. Datos, migraciones y seeders (detalle: `docs/ARQUITECTURA.md`)

- Las migraciones son la fuente de verdad del esquema. No editar una ya ejecutada en un entorno compartido: agregar una correctiva y reversible, salvo que el usuario confirme que es solo local. Preservar la idempotencia de las migraciones de compatibilidad. `php artisan migrate` se detiene hoy en la migración `2026_11_16_000003` (guarda de `salon_erp_test`): las nuevas se aplican con `--path` (ver `docs/PLAN-ACTIVO.md`).
- Las cuentas complementarias las siembra `CuentasComplementariasSeeder` (idempotente); no depender de migraciones que inserten cuentas condicionadas a que el catálogo exista.
- Revisar seeders antes de cambiar catálogo contable, monedas, roles o datos iniciales. El enum `users.role` y la tabla `roles` deben permanecer sincronizados.
- `README.md` referencia `PROJECT_CONTEXT.md` y `DOCUMENTACION_TECNICA.md`; confirmar que existen antes de enlazarlos. `Como_trabajar.md` aporta mandamientos de negocio: mantenerlo consistente y, ante contradicción, verificar la implementación antes de relajar una restricción.

## 6. Convenciones para implementar cambios

1. Lee instrucciones aplicables y sigue el flujo desde ruta hasta controlador, servicio, modelos y migración. No infieras reglas sólo por el nombre de una clase.
2. Mantén el cambio enfocado y compatible con estilo/idioma local. La interfaz y comentarios existentes mezclan español e inglés; no hagas conversiones masivas no solicitadas.
3. Valida entrada en el límite HTTP, pero mantén invariantes financieras/de inventario en la capa de dominio/servicio para que no dependan de una sola pantalla.
4. Usa transacciones y locks al coordinar saldos, existencias, lotes y asientos que puedan sufrir concurrencia.
5. Para cambios de base de datos, contempla `up()` y `down()`, datos existentes, FKs, precisión decimal e idempotencia cuando corresponda.
6. Añade pruebas cercanas al comportamiento afectado. Prioridad: cuadre exacto, rollback, reversión, saldo insuficiente, límites de rol y consistencia de inventario.
7. No afirmar que una regla está cubierta por tests sin verificarlo: existen pruebas reales, pero con fallos de línea base (`docs/BASELINE-FALLOS-e7f3e06.txt`). Ejecuta el test más específico y reporta bloqueos de entorno.
8. No tocar `vendor/`, `public/build/`, secretos ni `.env` salvo solicitud explícita.
9. DIÁLOGOS: no usar `alert()`, `confirm()` ni `prompt()` nativos ni modales de confirmación o PIN propios; usar el diálogo único `window.Dialogo` (`aviso`, `confirmar`, `motivo`, `pin`; `resources/js/dialogo.js`) o los atributos `data-dialogo-*` en formularios. `DialogoUnicoTest` falla si reaparece un nativo. Un `fetch` fuera de `api/*`, `panel/api/*` o `/inventario` no recibe 422 JSON de `validate()` (redirige): responder el 422 a mano, como hacen `ServicioController` y `AdelantoController`.
10. BLADE (Laravel 13): no usar `@php($var = ...)` inline; usar siempre `@php ... @endphp`. Escapar las expresiones de Alpine.js que Blade confundiría con PHP (`@{{ ... }}`), nunca `{{ expresionAlpine }}`.

## 7. Comandos (Windows, PowerShell)

- Instalar: `composer install` y `npm install`. Compilar frontend: `npm run build` (tras tocar `resources/js/*`; recargar con Ctrl+F5). Desarrollo: `composer run dev`.
- Pruebas: `php artisan test --filter=NombreDePrueba` (nunca contra la base real; ver `CLAUDE.md`). Formato: `vendor/bin/pint --test <ruta>`.
- `composer setup` ejecuta migraciones con `--force`: revisar `.env` y la base antes.
- No ejecutar `migrate:fresh`, restauraciones, seed destructivo ni comandos que borren o reemplacen datos sin autorización explícita y confirmación de la base destino.

## 8. Verificación mínima por tipo de cambio

- Regla financiera: prueba de asiento balanceado/desbalanceado y rollback; comprobar referencia y período.
- Venta/caja/divisas: verificar pagos mixtos, vuelto, moneda base, cuentas destino y saldos por ubicación.
- Inventario: verificar artículo, volumen abierto, FIFO de lotes, existencia negativa y costo.
- Nómina/comisión: verificar comisión congelada de la venta, cuotas/deducciones y asiento.
- Permisos/rutas: verificar usuario sin sesión, rol permitido, rol denegado y el bypass de `alvaro`.
- Blade/JS/CSS: compilar con Vite y comprobar estados vacíos, errores de validación y uso responsive del flujo afectado.
- Migración: comprobar aplicación y reversión en una base de prueba apropiada; no usar producción como entorno de validación.
