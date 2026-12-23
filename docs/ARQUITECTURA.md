# Arquitectura, módulos y rutas - Salon ERP

Texto movido literalmente desde `AGENTS.md` (secciones 3, 4, 7 y el detalle de las secciones 5.10, 6 y 6.4), salvo las correcciones marcadas como **Corrección DOC-01**. Las reglas financieras y de autorización están en `docs/REGLAS-FINANCIERAS.md`; las reglas esenciales, en `AGENTS.md`. Si algo contradice al código, gana el código y se corrige este archivo.

## 3. Arquitectura y mapa del código

La aplicación usa MVC de Laravel con servicios para reglas financieras y de inventario. La separación no es completa: algunas pantallas y consultas siguen implementadas directamente como closures en rutas, por lo que antes de asumir una capa uniforme hay que seguir el flujo concreto.

- `routes/web.php`: interfaz administrativa, autenticación y grupos de acceso por rol.
- `routes/api.php`: vacío. **Corrección DOC-01:** los recursos JSON de clientes, artículos y citas (`/api/clients`, `/api/items`, `/api/appointments`) se registran con `apiResource` en `routes/web.php:70-74`, dentro del grupo `auth` (sesión web y CSRF).
- `bootstrap/app.php`: registra rutas, endpoint de salud, alias `role` y formato JSON de errores bajo `api/*`.
- `app/Http/Controllers/`: casos de uso HTTP, validación, persistencia y coordinación de servicios.
- `app/Http/Middleware/RoleMiddleware.php`: autorización por rol; **Corrección DOC-01:** solo `alvaro` tiene bypass global (`RoleMiddleware.php:36`); `admin` entra únicamente donde se enumera.
- `app/Models/`: modelos Eloquent y relaciones del dominio.
- `app/Services/ContabilidadService.php`: asientos, integración financiera, períodos y cuadre.
- `app/Services/DivisaService.php`: saldos físicos de moneda y costo promedio ponderado.
- `app/Services/FondosService.php`: bóvedas de fondos (cajas de turno y cuentas bancarias), disponibilidad de efectivo por turno y resolución de la subcuenta contable de cada ubicación.
- `app/Services/InventarioService.php`: consumo de productos, insumos fraccionados y lotes FIFO.
- `app/Services/NominaService.php`: motor HRMS de nómina (liquidación por colillas con estructuras salariales, cap de adelantos, cierre de comisiones/propinas y anulación con reversión).
- `app/Exceptions/ContabilidadException.php`: error de dominio contable.
- `database/migrations/`: esquema e historial de cambios; revisar migraciones existentes antes de crear otra.
- `database/seeders/`: datos iniciales, incluidos roles y catálogo contable base.
- `resources/views/`: pantallas Blade agrupadas por módulo; `resources/js/app.js` y `resources/css/app.css` son los puntos de entrada frontend.
- `tests/`: pruebas PHPUnit. **Corrección DOC-01:** existen pruebas reales (caracterización contable, seguridad, finanzas, nómina, aisladas en `tests/Isolated`), pero la suite tiene fallos de línea base (`docs/BASELINE-FALLOS-e7f3e06.txt`); verificar la cobertura de cada flujo antes de afirmarla.
- `public/build/`: salida generada por Vite; no editar manualmente.

Los nombres de tablas y algunos campos conservan nombres heredados en inglés (`sales`, `items`, `advances`), mientras que el dominio y la interfaz mezclan español e inglés. Inspeccionar los modelos y migraciones, no deducir el nombre físico de una tabla por el nombre de una clase.


## 4. Módulos y principales puntos de entrada

| Área | Puntos de entrada principales | Responsabilidad |
| --- | --- | --- |
| Autorización por acción y bitácora (fase D) | `AutorizaPinSupervisor::autorizarAccion`, `BitacoraService`, `Autorizacion`, `BitacoraAccion`, `AccionAutorizador`, `AutorizacionController` (`/autorizaciones`, solo `alvaro`), `config/bitacora.php` | Política de PIN por acción y catálogo de acciones en `config/bitacora.php`; delegados en `accion_autorizadores`; bitácora inmutable `bitacora_acciones` escrita dentro de la transacción de cada acción (`pin_fallido` fuera de ella). Migraciones `2026_12_21_000001` y `000002` (aplicar con `--path`). |
| Panel, agenda y citas | `PanelController`, `DashboardService`, ruta `/agenda`, `CitaController`, `Cita`, `Cliente`, `Servicio` | Dashboard Gerencial BI leído del Libro Mayor (§5.10) con endpoints SPA en `/panel/api/*`, agenda diaria y citas. La agenda web actualmente consulta modelos desde una closure; el API usa `CitaController`. Acceso (fase A, D2): lectura para `alvaro`, `admin`, `recepcion` y `estilista` (ve todas las citas); escritura para `alvaro`, `admin` y `recepcion`; el `contador` no tiene acceso. Las citas no se borran (D11): se cancelan y reactivan por estado con `AgendaService::cambiarEstado`, que registra cada cambio en la bitácora; la ruta `DELETE` se retiró. El dashboard `/` y `/panel/api/datos|movimientos|bitacora` son solo `alvaro` y `contador`; la pestaña Bitácora de «Movimientos» (`GET /panel/api/bitacora`, cursor) muestra todo a `alvaro` y al contador solo lo contable ejecutado, filtrado en el servidor. |
| Clientes (Fase 1 Admin) | `ClienteController`, `Cliente`, `ClienteGrupo` (`customer_groups`) | Directorio comercial con Perfil 360 (`/clientes/{id}`: métricas, citas, facturas y CxC), grupos de fidelización con descuento automático en POS (`discount_percent`), límite de crédito (`credit_limit`), días de crédito (`credit_days`) y bloqueo de facturación a crédito por límite excedido o facturas vencidas (ver §5.8). Acceso (fase A, D3): ver, crear y editar `alvaro`, `admin` y `recepcion` (recepción solo contacto; `ClienteController` ignora `customer_group_id`, `credit_limit` y `credit_days` sin responder 403); borrar solo `alvaro` y `admin`; `estilista` y `contador` sin módulo. |
| POS y ventas | `VentaController`, `Venta`, `DetalleVenta`, `Pago` | Venta de servicios/productos, libro de pagos (pagos mixtos y vuelto multimoneda en `pagos`), ticket, facturación de cita vía redirección al POS, inventario, comisiones y asiento contable. Ciclo de vida del documento (`status`): `borrador` (cotización sin efectos), `emitida` (crédito/CxC, cobro posterior en `/ventas/{id}/cobrar`), `pagada`, `anulada` (`/ventas/{id}/anular`; **Corrección DOC-01:** D5: la ruta admite `admin` y `recepcion` (alvaro por bypass; el contador recibe 403) y el controlador exige el PIN de un supervisor, hoy solo `alvaro`, que Álvaro teclea siempre). |
| Caja y caja chica | `CajaController`, `SesionCaja`, `CajaChicaController`, `CajaChica`, `MovimientoCajaChica` | Apertura/cierre, arqueo (el efectivo teórico se calcula desde el libro de pagos, vía `Venta::efectivoNioNeto()`), movimientos de efectivo y gastos menores. |
| Inventario y compras (SCM corporativa) | `InventarioController`, `FacturaCompraController`, `CompraService`, `Articulo`, `Lote`, `StockLedger` (`stock_ledger_entries`), `FacturaCompra` (`purchase_invoices`) + líneas, `InventarioService` | Kárdex INMUTABLE con saldo corrido valorado a costo promedio móvil (toda entrada/salida es un registro auditable; el inventario no se edita), lotes FIFO con caducidad y enlace a su línea de compra, formulario de Ingreso de Mercadería con IVA de compra y landed cost, apertura de kárdex para stock heredado y alertas de stock. El COGS del POS lo dicta el ledger (ver §5.9). Acceso (fase A, D4): escritura `admin` y `alvaro`; el `contador` solo lee inventario, kárdex (y exportaciones), alertas de caducidad, `GET /mermas` y `GET /compras/{id}`, sin compras ni proveedores. |
| Recetas y mermas (Fase 1 Admin) | `FormulaController`, `FormulaServicio`, `ConsumoVenta` (`sale_detail_consumptions`), `MermaController`, `Merma` | BOM dinámico: la fórmula es el consumo ESTÁNDAR para márgenes (`Servicio::costoInsumos()` valorado a costo de lotes) y el consumo REAL se fotografía por línea de venta en el POS; `InventarioService::consumosDeDetalle()` resuelve real→estándar para descontar y revertir (ver §5.8). Bajas por merma. |
| Catálogo de servicios (Fase 1 Admin) | `ServicioController`, `Servicio`, `ServicioVariante` (`service_variants`), `ServicioCategoria` (`service_categories`), `PlantillaImpuesto` (`tax_templates`) | Servicios con inteligencia de precios: categoría para reportes, variantes de precio (Corto/Medio/Largo) con trazabilidad en `sale_details.service_variant_id`, `cleanup_minutes` (buffer de agenda separado de la ejecución) y plantilla fiscal enlazada (metadato; el IVA aún no entra al asiento). |
| Empleados, comisiones y nómina | `RrhhController`, `EmpleadoController`, `AusenciaController`, `NominaController`, `NominaService`, `Empleado`, `Turno`/`AsignacionTurno`, `TipoAusencia`/`Ausencia`, `Propina`, `EstructuraSalarial`, `CorridaNomina`/`ColillaNomina`/`DetalleColilla`, `Usuario`, `EsquemaComision`, `EsquemaRango`, `ComisionGenerada`, `Nomina` (legacy), `AsistenciaController` | Dashboard RRHH y Perfil 360 (`/rrhh`), expediente de colaboradores, turnos y asignaciones, permisos/aprobaciones (`/ausencias`), propinas en custodia, wizard de nómina con previsualización, colillas imprimibles, anulación con reversión y estructuras salariales. La asistencia (`alvaro`, `admin`, `recepcion`, `estilista`; el contador no) alimenta tardanzas y horas extra. Acceso (fase A, D4): RRHH, empleados, ausencias, turnos y propinas son `admin` y `alvaro`; el `contador` solo lee la nómina (corridas, colillas, estructuras y legacy), sin `/nomina/wizard`. |
| Adelantos / CxC | `AdelantoController`, `Adelanto`, `AdelantoCuota` | Saldos de empleados/clientes, cuotas y reversión de movimientos. |
| Proveedores / CxP (SCM corporativa) | `ProveedorController`, `CuentaPorPagarController`, `Proveedor` (Perfil 360 `/proveedores/{id}`), `CuentaPorPagar`, `PagoProveedor`, `FacturaCompra` | Directorio con saldo AP en tiempo real (SIEMPRE derivado de las CxP abiertas, nunca un campo guardado), monto vencido, facturas de compra, pagos emitidos, mermas de sus artículos y catálogo suministrado; borrado bloqueado con historia financiera (§5.3). Las CxP del flujo antiguo siguen visibles como histórico. |
| Bancos | `BancoController`, `CuentaBancaria`, `MovimientoBancario`, `Transferencia`, `ConciliacionBancaria`, `FondosService` | Dashboard multimoneda (NIO/USD), libro mayor con saldo corriendo, depósitos, transferencias entre bóvedas con comisión (gasto 6.9), cargos/abonos bancarios con asiento (`CBA-*`) y conciliación contra extracto (sólo cierra con diferencia 0). Cada cuenta bancaria apunta a su subcuenta del mayor vía `cuenta_contable_id`. |
| Retiros | `RetiroController`, `RetiroPropietario` | Retiros patrimoniales (movimiento contra patrimonio `3.3`, nunca gasto operativo). Solo `alvaro` y `contador` (fase A, D1); `admin` recibe 403. |
| Mesa de cambio | `MesaCambioController`, `Moneda`, `SaldoMoneda`, `OperacionCambio`, `DiferencialCambiario`, `TipoCambio`, `DivisaService`, `FondosService` | Operaciones NIO/USD con trazabilidad de bóvedas (origen que entrega vs. destino que recibe), costo promedio ponderado, tasa oficial BCN (`tipos_cambio`) vs. tasa de calle y diferencial contable al instante (`4.6` ganancia / `7.5` pérdida). |
| Contabilidad | `ContabilidadController`, `ContabilidadService`, `CuentaContableController`, `AsientoManualController`, `PeriodoContableController` | Libro diario/mayor, estados, catálogo, centros de costo, reversión y cierre fiscal. El Estado de Resultados filtra por mes (`?mes=YYYY-MM`, default el mes en curso; `?mes=todo` para el histórico completo) leyendo la fecha del asiento y excluyendo siempre los asientos `cierre_fiscal`. **Fase B:** resultados, balance, cierre fiscal, panel, formulario de gasto y caja chica clasifican por `cuentas_contables.tipo` con `App\Support\ClaseCuenta` (signo de la clase; «otros egresos» = gastos bajo `grupo_otros_egresos`), no por el prefijo del código; el balance suma en centavos. Quedan con prefijo, a propósito, dos herramientas de diagnóstico que describen la clasificación heredada: `AccountingCatalogueInventory` (campos `legacy`) y el adaptador de `AccountingReportExtractor`. |
| Reportes y respaldos | `ReporteController`, `RespaldoController` | Reportes/exportaciones y respaldo/restauración SQL. Verificar impacto antes de restaurar datos. |
| Portal de colaborador | `PortalColaboradorController`, `PortalColaboradorConfig`, `PortalColaboradorToken` | Consulta de comisiones, nóminas, cuotas y perfil con token de sesión propio. Consultar también la limitación de rutas en §6. |


## Dashboard BI: implementación (detalle de la sección 5.10)

- ENDPOINTS SPA (`/panel/api/*`, en `routes/web.php` dentro de `auth`, NO en `api.php` a propósito): `GET /panel/api/datos?rango=hoy|semana|mes|anio` (nombre `panel.datos`: payload completo de KPIs, serie, métodos, ranking y meta), `GET /panel/api/movimientos/{id}` (nombre `panel.movimiento`: Quick View JSON del ticket con items, libro de pagos, anulación y asientos `ING-*`/`COG-*`/`REV-*` vinculados) y `POST /panel/api/meta` (`panel.meta`, solo `role:admin`). Viven en web.php porque la sesión web + CSRF protege los datos y el frontend no usa tokens Sanctum. `bootstrap/app.php` amplió `shouldRenderJsonWhen` a `panel/api/*`: sin sesión el SPA recibe 401 JSON (nunca un redirect HTML que `fetch()` seguiría en silencio).
- INTERACCIÓN ASÍNCRONA: los filtros Hoy/Semana/Mes/Año son botones Alpine (`x-data="dashboard(@js($estado), @js([...flags]))"`) que hacen `fetch()` y mutan el estado sin recargar; los gráficos Chart.js (dependencia npm `chart.js`, importado en `resources/js/dashboard.js`, SIN CDN) se crean una vez y solo mutan `data` + `update()`. REGLA DE INTEGRACIÓN ALPINE+CHART.JS: las instancias de Chart viven en variables DE MÓDULO (`let chartVentas/chartPagos`), jamás en el estado reactivo del componente — el Proxy de Alpine intercepta los objetos internos de Chart.js y `update()` explota con "Maximum call stack size exceeded" o "Cannot set properties of undefined (setting 'fullSize')" al cambiar de rango. `renderizarGraficos()` destruye y recrea la instancia si el canvas quedó desconectado del DOM. El filtro actualiza la URL con `history.replaceState` (deep-link `?rango=`) y `resolverRango` acepta `año` por compatibilidad y lo normaliza a `anio`. Serie temporal: hoy → últimos 7 días; semana → lunes-domingo; mes → días del mes; año → 12 meses (periodos futuros en cero). Hidratación con `@js()` (nunca `@json` en atributos) y fallbacks SSR dentro de cada `x-text` para evitar destello vacío antes de hidratar. Tras tocar `resources/js/*` correr `npm run build` y recargar con Ctrl+F5 (el bundle cambia de hash).
- DRILL-DOWN: todo KPI financiero enlaza al Estado de Resultados del mes (`/contabilidad/resultados?mes=YYYY-MM`), Inventario crítico enlaza a `/inventario?stock=critico` (nuevo filtro `whereColumn('existencia_actual','<=','stock_min')` en `InventarioController::index`) y Agenda a `/agenda`. Los enlaces solo se renderizan si el rol tiene acceso (flags `puedeFinanzas`/`puedeCaja`/`puedeInventario`/`puedeEditarMeta` calculados en `PanelController::index`; el admin con bypass nunca ve 403 desde el panel). Clic en una fila de "Últimos Movimientos" abre el modal Quick View con detalle del ticket, pagos (incl. vueltos), motivo de anulación y enlaces a los asientos contables (`/asientos/{id}`, solo finanzas).
- META MENSUAL DINÁMICA: tabla `company_targets` (migración `2026_10_15_000001_create_company_targets_table`, reversible; `periodo` = primer día del mes, UNIQUE) sustituye el valor fijo de `config('salon.meta_mensual')`. La resolución vive en `CompanyTarget::montoParaMes()` (regla de dominio): meta exacta del mes → última meta anterior heredada → fallback `config` para instalaciones nuevas. El admin la edita inline en el widget (lapiz → `POST /panel/api/meta`), y el AVANCE siempre es ingreso clase 4 del mes según el mayor (no sumas de `sales`), independiente del rango activo.
- RESILIENCIA Y DIAGNÓSTICO DEL PANEL (octubre 2026): `DashboardService::metaMes()` atrapa `QueryException` y cae al fallback de `config` — el dashboard NUNCA debe devolver 500 por una migración pendiente de `company_targets` (lección del 25/10/2026: la vista 500-eaba en producción local porque la migración existía solo en `salon_erp_test`; el SPA lo mostraba como banner rojo). Al desplegar la rama `feature/panel` en una base nueva o actualizada, correr `php artisan migrate` ANTES de usar el panel. El banner de error del SPA ahora autodiagnostica: 401 → "Tu sesión expiró. Recarga la página…"; otros estados → "No se pudo actualizar el panel (HTTP xxx)"; y deja `console.error('[Dashboard BI] …')` con el detalle para el diagnóstico en consola.
- Optimizado contra N+1: ranking en UNA consulta agrupada con join (`sale_details` + `services` + `sales` filtradas por `ESTADOS_DEVENGADOS` y rango), Últimos Movimientos con eager loading de columnas mínimas (`cajero:id,name,role`, `cliente:id,name`) + `withCount` de pagos, y KPIs/serie/métodos en consultas únicas con `CASE` por clase contable.
- Cobertura: `tests/Feature/DashboardGerencialTest.php` (9 pruebas: KPIs del mayor excluyendo compras/cierre fiscal, venta anulada = 0 vía espejo, serie diaria semanal y mensual anual, cobros por método desde cuentas de fondos, meta dinámica con guardia de rol y fallback config, Quick View con ticket/pagos/asientos, filtro de inventario crítico y 401 sin sesión).

## Rutas y autenticación: detalle por módulo

- Las rutas web administrativas están dentro de `auth`, salvo el bloque inicial de login/logout. Desde la fase A (2026-12-20) las rutas base ya no son "para todos": el dashboard `/` es `alvaro`/`contador`, la agenda y la asistencia `alvaro`/`admin`/`recepcion`/`estilista` (asistencia sin contador), los clientes `alvaro`/`admin`/`recepcion`. Solo notificaciones y portal son para todos con sesión.
- El menú del layout (`layouts/app.blade.php`) filtra cada elemento con `roles => [...]` según el rol del usuario (el rol `alvaro` ve todo por bypass); los enlaces que un rol no puede abrir ya no se le muestran (sin excepciones desde A10: recepción usa caja chica, D10). Si mueves una ruta de grupo, actualizar también su entrada en el menú; `tests/Feature/Permisos/MenuCoherenteConRutasTest.php` compara menú y rutas por rol. El logo y el login llevan a `Usuario::rutaInicio()`: `alvaro` y `contador` `/`, `admin` `/bancos`, `recepcion` `/pos`, `estilista` `/agenda`.
- **Corrección DOC-01:** `routes/api.php` está vacío; los `apiResource` de `clients`, `items` y `appointments` están en `routes/web.php:70-91` (prefijo `api`, dentro del grupo `auth`). Desde la fase A `clients` y `appointments` llevan `role:` como la interfaz web (clientes D3: ver, crear y editar `alvaro,admin,recepcion`, borrar `alvaro,admin`; citas D2: lectura `alvaro,admin,recepcion,estilista`, escritura `alvaro,admin,recepcion`); `items` solo exige sesión. No asumir autorización por rol en otros endpoints sin verificar el middleware efectivo.
- Hay una discrepancia importante en el portal: `/portal/login` y el resto del grupo `portal` están anidados dentro del grupo web `auth`, aunque el controlador además valida un token de portal propio guardado en sesión. No describir el login del colaborador como independiente del login administrativo hasta corregir y probar esa configuración.
- Antes de alterar rutas, verificar nombres, verbos, middleware y precedencia. Las definiciones históricamente duplicadas del catálogo contable y de la consulta de un período ya fueron consolidadas (octubre 2026); quedan closures con lógica de agenda/POS.
- Rutas bancarias (octubre 2026, grupo `role:admin,contador`): `GET /bancos`, `POST /bancos/depositar`, `POST /bancos/transferir`, `POST /bancos/cargo`, `POST /bancos/abono`, `GET /bancos/{cuenta_bancaria}/libro`, `GET|POST /bancos/{cuenta_bancaria}/conciliacion` (nombres `bancos.*`). El binding del parámetro debe llamarse `cuenta_bancaria` para que Laravel resuelva `CuentaBancaria`.
- Mesa de cambio (grupo `role:recepcion,contador,admin`): `GET /mesa-cambio`, `POST /mesa-cambio/operar` y `POST /mesa-cambio/tasa-oficial` (nombre `mesa.tasa.oficial`). Cobertura de pruebas: `tests/Feature/BancosMesaCambioTest.php` (17 pruebas de cuadre, rollback, comisiones y conciliación) y `tests/Feature/AccesoFinanzasContadorTest.php` (pruebas de permisos financieros por rol y filtro mensual del Estado de Resultados).
- HRMS (octubre 2026, grupo `role:admin`; **fase A, D4:** las lecturas de nómina `GET /nomina`, `/nomina/estructuras`, `/nomina/corrida/{id}`, `/nomina/colilla/{id}` y `/nomina/legacy/{id}/ticket` pasaron a un grupo de solo lectura `role:admin,contador`; el wizard, `previsualizar`, `procesar`, estructuras (`POST`), `toggle` y `anular` siguen `role:admin`; el contador no entra a `/rrhh`, empleados, ausencias, turnos ni propinas): dashboard y perfil `GET /rrhh`, `GET /rrhh/colaborador/{id}`; turnos `GET|POST /rrhh/turnos`, `PUT /rrhh/turnos/{id}`, `POST /rrhh/turnos/asignar`; propinas `GET|POST /rrhh/propinas`; permisos `GET|POST /ausencias` y `POST /ausencias/{id}/aprobar|rechazar|cancelar`; nómina `GET /nomina`, `GET /nomina/wizard`, `POST /nomina/previsualizar`, `POST /nomina/procesar`, `GET /nomina/corrida/{id}`, `POST /nomina/corrida/{id}/anular`, `GET /nomina/colilla/{id}`, `GET|POST /nomina/estructuras`, `POST /nomina/estructuras/{id}/toggle` y la colilla legacy `GET /nomina/legacy/{id}/ticket`. Las rutas antiguas `POST /nomina/generar` y `GET /nomina/{id}/ticket` fueron reemplazadas por el wizard (definir primero las rutas estáticas para no colisionar con `{id}`).
- Asistencia (fase A, D4: `role:alvaro,admin,recepcion,estilista`; el contador no): `GET|POST /asistencia` registra la entrada (con cálculo de tardanza contra el turno vigente) y **`POST /asistencia/salida`** (ruta agregada en A8, hallazgo SEG-06 corregido) registra la salida y calcula horas trabajadas/extras con la misma regla de actor. Desde S4, recepción, admin y alvaro pueden marcar a otros; el resto solo su propia asistencia (`registrado_por`, que guarda quién marcó la entrada; quién registró la salida queda para la bitácora de la fase D). El expediente de colaboradores (`/empleados`) sincroniza automáticamente el registro `employees` del colaborador al crear, editar o dar de baja.
- Fase 1 Administración (octubre 2026): `GET /clientes/{id}` (Perfil 360; desde D3 en `role:alvaro,admin,recepcion`, ya no nivel general); `POST /clientes/grupos` (grupos de fidelización), `POST /servicios/categorias` (categorías) y `PUT /formulas/{id}` (edición inline del consumo estándar) en el grupo `role:admin`. La carga del POS (`GET /pos`, `role:recepcion,contador,admin`) ahora eager-carga `variantes` y `formulas.articulo` para el selector de variantes y el editor de consumo real; el carrito acepta `variant_id` y `consumo[]` y `/ventas/{id}/documento` los devuelve. Cobertura: `tests/Feature/AdminClientesServiciosTest.php` (12 pruebas: límite/vencidas de crédito, descuento por grupo, variantes y BOM real/estándar con reversión exacta).
- Cadena de Suministro / AP (octubre 2026, grupo `role:admin`; **fase A, D4:** `GET /inventario`, `/inventario/kardex` (+ `excel` y `pdf`), `/inventario/alertas-caducidad`, `GET /mermas` y `GET /compras/{id}` también admiten `contador` en un grupo de solo lectura `role:admin,contador`; compras, anulación, apertura de kárdex, mermas `POST` y proveedores siguen `role:admin`): compras `GET /inventario/comprar` + `POST /inventario/comprar` (crea `purchase_invoices` completa vía `CompraService`; respuesta JSON con `factura_id`), factura `GET /compras/{id}` (nombre `compras.show`) y `POST /compras/{id}/anular` (`compras.anular`, motivo obligatorio), kárdex `POST /inventario/kardex/apertura` (`inventario.kardex.apertura`) y proveedor `GET /proveedores/{id}` (`proveedores.show`). El kárdex (`GET /inventario/kardex`) lee el ledger inmutable con saldo corrido y mantiene las exportaciones `inventario.kardex.excel|pdf`. Cobertura: `tests/Feature/CadenaSuministroApTest.php` (9 pruebas: ciclo de compra con IVA/landed, costo promedio móvil, COGS real en venta, merma al costo real, Perfil 360 + guardia de borrado, bloqueos y reversión de anulación, apertura de kárdex y humo de vistas).
- **MESA DE APROBACIONES (gobernanza, octubre 2026, grupo `role:alvaro`; **Corrección DOC-01:** antes decía `role:alvaro,admin`, ver `routes/web.php:276`)**: `GET /aprobaciones`, `POST /aprobaciones/venta/{id}/aprobar`, `POST /aprobaciones/venta/{id}/rechazar`, `POST /aprobaciones/compra/{id}/aprobar`, `POST /aprobaciones/compra/{id}/rechazar`. Las transacciones retenidas en `pendiente_aprobacion` NO tocan contabilidad ni inventario hasta que un supervisor (hoy solo Álvaro, `config/salon.php`) las apruebe con **doble confirmación por PIN**.
- Dashboard BI (octubre 2026, grupo `auth`, ver §5.10): `GET /panel/api/datos`, `GET /panel/api/movimientos/{id}` (nombres `panel.*`; **Corrección DOC-01:** desde S3/SEG-03 con `role:alvaro,contador`, `routes/web.php:106-113`) y `POST /panel/api/meta` con `role:admin`. El drill-down de inventario usa `GET /inventario?stock=critico` (`role:admin,contador` de solo lectura desde D4). Los endpoints BI sin sesión devuelven 401 JSON (no redirect). Cobertura: `tests/Feature/DashboardGerencialTest.php`.

## Comportamientos de implementación (noviembre 2026)

#### 6.4.1. Campo PIN en Perfil de Colaborador
- **EmpleadoController**: Añadido campo `pin_seguridad` (nullable, 4-6 dígitos, hasheado) en validación de `store` y `update`. Solo se actualiza si se envía valor nuevo.
- **Vista employees/index.blade.php**: Campo "PIN de Seguridad (4-6 dígitos)" en modal de creación/edición con validación solo numérica (`pinKeydown`).
- El PIN se guarda encriptado con `Hash::make()` y nunca se muestra en edición (campo vacío por seguridad).


#### 6.4.3. Fix Botones PIN: `$event.target` vs `$el`
- **Problema**: En Alpine.js, `$el` refiere al elemento raíz del componente, no al botón clickeado. `$el.closest('form')` fallaba al no encontrar el formulario.
- **Solución**: Cambiado a `$event.target.closest('form')` en todas las vistas:
  - `resources/views/cash/index.blade.php` (abrir/cerrar caja)
  - `resources/views/petty_cash/index.blade.php` (gasto caja chica)
  - `resources/views/sales/index.blade.php` (anular factura)
  - `resources/views/aprobaciones/index.blade.php` (aprobar/rechazar ventas y compras)

#### 6.4.4. Bloqueo de Logout con Caja Abierta
- **AutenticacionController::logout()**: Antes de cerrar sesión, verifica si el usuario tiene una `SesionCaja` abierta (`estado='abierta'`). Si existe, **bloquea el logout** y redirige a `/login` con error: *"Tienes una caja abierta. Debes cerrar tu turno (arqueo) antes de cerrar sesión."*
- Esto evita que la caja quede abierta en la base de datos sin control y previene confusión al iniciar sesión con otro usuario.

#### 6.4.5. Caja NO se Auto-Abre ni Auto-Cierra
- **Comportamiento**: La `SesionCaja` permanece en `estado='abierta'` hasta que el usuario hace clic explícito en "Cerrar Turno y Arqueo" (con PIN). No hay lógica de auto-cierre en logout ni auto-apertura en login.
- Si un usuario cierra sesión sin cerrar caja, la caja sigue abierta en BD. Al intentar entrar otro usuario, ve su propia caja (o formulario para abrirla). El bloqueo de logout (§6.4.4) obliga a cerrar caja antes de salir.

#### 6.4.6. Bloqueo Efectivo de Logout con Caja Abierta (noviembre 2026)
- **Problema**: `AutenticacionController::logout()` verificaba si había caja abierta y flasheaba un error, pero **seguía cerrando la sesión** y redirigiendo a `/login`.
- **Corrección**: Ahora el método **previene el logout completamente** si existe una `SesionCaja` con `estado='abierta'` para el usuario. Retorna `redirect()->back()->withErrors(...)` sin llamar a `Auth::logout()`. Solo permite el logout si no hay caja abierta.
- **Archivo modificado**: `app/Http/Controllers/AutenticacionController.php` (método `logout`).


#### 6.4.8. Sistema de Notificaciones Dinámicas por Rol (noviembre 2026) ⭐ **NUEVO COMPLETO**
- **Objetivo**: Cada rol recibe notificaciones específicas, relevantes y automáticas. Álvaro tiene control total pero **NO recibe notificaciones de sus propias acciones** (auto-filtrado).
- **Arquitectura**:
  - **Tabla**: `notifications` (migración `2026_11_06_191459`)
  - **Modelo**: `App\Models\Notification` (scopes `unread`, `forType`, relación `user`)
  - **Servicio**: `App\Services\NotificationService` (centraliza tipos, roles, prioridades, iconos, eventos automáticos)
  - **Trait**: `App\Traits\Notificable` (métodos `notify*()` listos para usar en controladores/servicios)
  - **Controlador API**: `App\Http\Controllers\NotificationController` (`/notificaciones/api/*`)
  - **Componente Alpine**: `resources/js/notification-bell.js` → `Alpine.data('notificationBell')` (helpers dinámicos `getNotificationClasses`, `isVentaType`, `isRechazoType`, etc.)
  - **Vistas**: Campanita dropdown + Badges contextuales en menú + Vista completa `/notificaciones`

- **Tipos de notificación por rol** (40+ tipos):
  | Categoría | Tipos clave | Roles | Prioridad |
  |---|---|---|---|
  | **Álvaro (Propietario)** | `venta_pendiente_aprobacion`, `compra_pendiente_aprobacion`, `alerta_critica`, `reporte_diario` | `alvaro` (auto-filtrado: NO se notifica a sí mismo) | high/urgent |
  | **Administrador** | `stock_critico`, `stock_agotado`, `compra_pendiente_aprobacion_admin`, `caja_sin_cerrar`, `caja_diferencia`, `empleado_nuevo`, `ausencia_pendiente`, `nomina_pendiente`, `respaldo_faltante`, `merma_registrada` | `admin`, `alvaro` | normal/high |
  | **Contador** | `cxp_vencida`, `cxp_por_vencer`, `cxc_vencida`, `cxc_por_vencer`, `conciliacion_pendiente`, `cierre_contable`, `asiento_desbalanceado`, `banco_movimiento`, `iva_declaracion` | `contador`, `admin`, `alvaro` | high |
  | **Recepción/Caja** | `venta_aprobada`, `venta_rechazada`, `cita_nueva`, `cita_cancelada`, `cliente_cxc_vencida`, `cotizacion_solicitada` | `recepcion`, `contador`, `admin`, `alvaro` | normal/high |
  | **Estilista** | `cita_asignada`, `cita_modificada`, `comision_ganada`, `comision_pagada`, `propina_recibida` | Estilista específico (vía `createForStylist`) | normal |

- **Eventos automáticos implementados** (vía `Notificable` trait):
  - **Ventas**: `notifyVentaPendiente()`, `notifyVentaAprobada()`, `notifyVentaRechazada()`
  - **Compras**: `notifyCompraPendiente()`
  - **Stock**: `notifyStockCritico()`, `notifyStockAgotado()` (desde `InventarioService`)
  - **Caja**: `notifyCajaSinCerrar()`, `notifyCajaDiferencia()`
  - **Citas**: `notifyCitaNueva()`, `notifyCitaCancelada()`, `notifyCitaReagendada()` (+ notifica a estilista)
  - **CxP/CxC**: `notifyCxpVencida()`, `notifyCxpPorVencer()`, `notifyCxcVencida()`
  - **RRHH**: `notifyAusenciaPendiente()`, `notifyNominaPendiente()`, `notifyComisionGanada()`, `notifyPropinaRecibida()`
  - **Sistema**: `notifyRespaldoFaltante()`, `notifyConciliacionPendiente()`, `notifyCierreContable()`, `notifyAlertaCritica()`

- **Filtrado inteligente**:
  - `createByType(..., excludeActor: true)` → Si el actor es Álvaro, **NO se le notifica** a él mismo
  - Notificaciones de cajero/estilista van directo al usuario (`createForCashier`, `createForStylist`)

- **Canales duales**:
  1. **Campanita (Navbar)**: Dropdown con lista, iconos/colores dinámicos, click→marca leída+navega, "Marcar todas"
  2. **Badges contextuales (Menú)**: Contadores rojos en cada item (`/aprobaciones`, `/inventario`, `/caja/arqueo`, `/adelantos`, `/cuentas-por-pagar`, `/mis-aprobaciones`, etc.)
  3. **Vista completa**: `/notificaciones` con paginación, iconos SVG por tipo, paginación

- **Endpoints API** (`routes/web.php`, grupo `auth`):
  - `GET /notificaciones/api/count` → `{ count: N }`
  - `GET /notificaciones/api/list` → `{ notifications: [...] }`
  - `POST /notificaciones/api/{id}/read` → marca una como leída
  - `POST /notificaciones/api/read-all` → marca todas como leídas
  - `GET /notificaciones` → Vista completa con paginación

- **Archivos nuevos/modificados**:
  - `database/migrations/2026_11_06_191459_create_notifications_table.php`
  - `app/Models/Notification.php`
  - `app/Services/NotificationService.php` (40+ tipos, prioridades, iconos, eventos automáticos)
  - `app/Traits/Notificable.php` (trait reutilizable con métodos `notify*()`)
  - `app/Http/Controllers/NotificationController.php`
  - `resources/js/notification-bell.js` (helpers dinámicos: `getNotificationClasses`, `isVentaType`, `isRechazoType`, `isStockType`, `isCxType`, `isCitaType`, `isComisionType`, `isRRHHType`, `isBancoType`, `isAlertaType`, `isDefaultType`)
  - `resources/js/app.js` (registro componente)
  - `resources/views/layouts/app.blade.php` (campanita dinámica + badges en menú + ocultar Dashboard + brand URL por rol)
  - `resources/views/notifications/index.blade.php` (vista completa con 40+ iconos SVG)
  - `routes/web.php` (rutas API + `/notificaciones` + `/mis-aprobaciones`)
  - `app/Http/Controllers/VentaController.php` (usa `Notificable`, llama `notifyVentaPendiente()`)
  - `app/Http/Controllers/AutenticacionController.php` (redirige a `Usuario::rutaInicio()`: `/` para `alvaro` y `contador`, `/bancos` para `admin`, `/agenda` para `estilista`, `/pos` para `recepcion`)
  - `resources/views/layouts/app.blade.php` (brand URL dinámica por rol)

#### 6.4.9. Vista "Mis Aprobaciones" para Cajeros/Recepción (noviembre 2026)
- **Objetivo**: El vendedor (recepcion/cajera) ve SOLO sus propias ventas retenidas, con estado en tiempo real.
- **Ruta**: `/mis-aprobaciones` (grupo `role:recepcion,contador,admin`)
- **Controlador**: `VentaController::misAprobaciones()` → filtra `cashier_id = auth()->id()` y estados `pendiente_aprobacion`, `pagada`, `anulada`
- **Vista**: `resources/views/sales/mis-aprobaciones.blade.php`
- **Menú**: "Finanzas → Mis Aprobaciones" (icono reloj) visible para `recepcion`, `contador`, `admin`
- **Estados mostrados**:
  - **Pendiente aprobación** (ámbar): "Esperando..." - botón deshabilitado
  - **Aprobada y contabilizada** (verde): Botones **"Ver Ticket"** (target="_blank") y "Detalle"
  - **Rechazada/Anulada** (rojo): Botón "Ver motivo"
- **Flujo completo**:
  1. Recepción hace venta en POS → queda `pendiente_aprobacion`
  2. Ve en "Mis Aprobaciones" → estado "Pendiente aprobación"
  3. Álvaro aprueba en `/aprobaciones` → venta pasa a `pagada` (inventario + asiento + ticket)
  4. Recepción recarga "Mis Aprobaciones" → ve 🟢 **"Ver Ticket"** → Click → **Ticket generado**

#### 6.4.10. Sesiones Multi-Rol (Limitación del Navegador)
- **Problema**: Cookies de sesión se comparten entre pestañas del mismo navegador. No se pueden mantener dos roles simultáneos (ej. `recepcion` y `alvaro`) en pestañas distintas.
- **Soluciones para testear**:
  1. **Navegadores distintos**: Chrome (recepcion) + Firefox (alvaro)
  2. **Modo Incógnito/Privado**: Una ventana normal + una incógnita
  3. **Perfiles de usuario**: Chrome "Añadir perfil" → perfiles aislados con cookies separadas
  4. **Extensiones**: "SessionBox", "Multi-Account Containers" (Firefox)
- **En producción**: No es problema real, cada usuario físico usa su propio dispositivo/sesión.


## Datos, migraciones y documentación (detalle)


- Las migraciones son la fuente de verdad del esquema versionado. Revisar tablas/constraints/índices actuales y migraciones cercanas antes de modificar modelos o generar migraciones nuevas.
- No editar migraciones que ya se hayan ejecutado en entornos compartidos; agregar migración correctiva reversible, salvo que el usuario confirme que el cambio es sólo local y no desplegado.
- Hay migraciones de compatibilidad que verifican existencia de columnas/tablas. Preservar idempotencia cuando sea parte del propósito de esa migración.
- Revisar seeders antes de cambiar catálogo contable, monedas, roles o datos iniciales. `ContabilidadBaseSeeder` es parte relevante de la configuración del motor contable. Las subcuentas complementarias del motor (`1.1.1.1`, `1.1.1.2`, `1.1.1.3` Propinas en Custodia, `1.1.2.3`, `1.1.2.4`, `1.1.7` IVA Crédito Fiscal (Compras), `2.1.5` Retenciones por Pagar, `2.1.6` Propinas por Pagar, `4.6`, `4.7`, `6.8` Mermas y Desperdicios, `6.9`, `7.5`) las inserta `CuentasComplementariasSeeder` (idempotente, invocado también por la migración corporativa y por los tests, porque el catálogo base se siembra después de migrar en instalaciones nuevas). Nótese que `6.8` y `1.1.7` solo existían antes si el catálogo ya estaba sembrado al correr su migración original: NO depender de migraciones que inserten cuentas condicionadas a que el catálogo exista, usar el seeder. La migración `2026_10_14_000001_scm_ap_corporativo` crea `purchase_invoices`, `purchase_invoice_lines` y `stock_ledger_entries`, amplía `providers`/`cuentas_por_pagar`/`lotes` y es reversible (`down()` revierte enum y FKs en orden). `RrhhBaseSeeder` (idempotente, invocado por la migración HRMS, por `db:seed` y por los tests) siembra tipos de ausencia, turnos por defecto y la estructura salarial "Planilla Estándar del Salón". `AdminCatalogoSeeder` (idempotente, invocado por la migración de fase 1 de Administración, por `db:seed` y por los tests) siembra grupos de clientes (Regular/VIP/Mayorista), categorías de servicios (Cabello/Maquillaje/Uñas/Tratamientos/Otros) y plantillas de impuestos (Exento/IVA 15%).
- `README.md` describe instalación general, pero referencia `PROJECT_CONTEXT.md` y `DOCUMENTACION_TECNICA.md`, que no figuran en la estructura actual del workspace. Confirmar su existencia antes de enlazarlos o tratarlos como fuentes vigentes.
- METAS DEL DASHBOARD (octubre 2026): la migración `2026_10_15_000001_create_company_targets_table` crea `company_targets` (`periodo` date UNIQUE = primer día del mes, `monto` decimal(15,2), `moneda`, `creado_por` FK nullable a users) y es reversible. No requiere seeder: sin filas el panel usa el fallback `config('salon.meta_mensual')` vía `CompanyTarget::montoParaMes()` (§5.10). `package.json` incluye la dependencia npm `chart.js` (importada por `resources/js/dashboard.js`); tras actualizarla correr `npm run build` — el CDN de Chart.js del dashboard fue eliminado.
- `Como_trabajar.md` aporta mandamientos de negocio adicionales. Mantenerlo consistente con este archivo cuando se modifiquen reglas financieras; si hay contradicción, verificar implementación y pedir precisión antes de relajar una restricción financiera.

