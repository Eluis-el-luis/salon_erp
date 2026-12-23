<?php

use App\Http\Controllers\AdelantoController;
use App\Http\Controllers\AprobacionController;
use App\Http\Controllers\AsientoManualController;
use App\Http\Controllers\AsistenciaController;
use App\Http\Controllers\AusenciaController;
use App\Http\Controllers\AutenticacionController;
use App\Http\Controllers\AutorizacionController;
use App\Http\Controllers\BancoController;
use App\Http\Controllers\CajaChicaController;
use App\Http\Controllers\CajaController;
use App\Http\Controllers\ClienteController;
use App\Http\Controllers\CitaController;
use App\Http\Controllers\ArticuloController;
use App\Http\Controllers\ContabilidadController;
use App\Http\Controllers\CuentaContableController;
use App\Http\Controllers\CuentaPorPagarController;
use App\Http\Controllers\EmpleadoController;
use App\Http\Controllers\FacturaCompraController;
use App\Http\Controllers\FormulaController;
use App\Http\Controllers\InventarioController;
use App\Http\Controllers\MermaController;
use App\Http\Controllers\MesaCambioController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NominaController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PeriodoContableController;
use App\Http\Controllers\PortalColaboradorController;
use App\Http\Controllers\ProveedorController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\RespaldoController;
use App\Http\Controllers\RetiroController;
use App\Http\Controllers\RrhhController;
use App\Http\Controllers\ServicioController;
use App\Http\Controllers\VentaController;
use App\Models\Articulo;
use App\Models\Cita;
use App\Models\Cliente;
use App\Models\Servicio;
use App\Models\Usuario;
use Illuminate\Support\Facades\Route;

// =================================================================
// RUTAS PÚBLICAS (No requieren sesión)
// =================================================================
// Solo consulta/revisión del arnés aislado; no confirmación financiera HTTP.
Route::prefix('__pilot-demo')->middleware(\App\Http\Middleware\PilotDemoAccess::class)->group(function(){
    Route::get('/login',[\App\Http\Controllers\PilotDemoController::class,'login'])->name('pilot.demo.login');
    Route::post('/login',[\App\Http\Controllers\PilotDemoController::class,'authenticate'])->middleware('throttle:5,1');
    Route::post('/logout',[\App\Http\Controllers\PilotDemoController::class,'logout'])->name('pilot.demo.logout');
    Route::get('/',[\App\Http\Controllers\PilotDemoController::class,'index'])->name('pilot.demo.index');
    Route::post('/review',[\App\Http\Controllers\PilotDemoController::class,'review'])->name('pilot.demo.review');
    if(defined('SALON_HTTP_SYNTHETIC_CHARGE')&&SALON_HTTP_SYNTHETIC_CHARGE===\App\Support\AccountingHttpSimulationBoundary::CONTRACT){
        Route::post('/confirm',[\App\Http\Controllers\PilotDemoController::class,'confirm'])->middleware('throttle:30,1')->name('pilot.demo.confirm');
    }
    Route::get('/lookup',[\App\Http\Controllers\PilotDemoController::class,'lookup'])->name('pilot.demo.lookup');
    Route::get('/operations/{uuid}',[\App\Http\Controllers\PilotDemoController::class,'document'])->name('pilot.demo.document');
});
Route::get('/login', [AutenticacionController::class, 'mostrarFormularioLogin'])->name('login');
Route::post('/login', [AutenticacionController::class, 'login'])->middleware('throttle:5,1');
Route::post('/logout', [AutenticacionController::class, 'logout'])->name('logout');

// =================================================================
// TODAS LAS RUTAS PROTEGIDAS (Requieren inicio de sesión)
// =================================================================
Route::middleware(['auth'])->group(function () {

    // Compatibilidad de URL: items con todos los roles autenticados; clientes con los mismos
    // permisos que el módulo web (D3, ver abajo) y citas con los de la agenda (D2). Sesión y CSRF del grupo web.
    Route::prefix('api')->group(function () {
        // Clientes (D3): ver, crear y editar para alvaro, admin y recepcion (recepción solo contacto,
        // el servidor ignora grupo y crédito); borrar solo alvaro y admin. estilista y contador sin acceso.
        Route::middleware('role:alvaro,admin,recepcion')->group(function () {
            Route::apiResource('clients', ClienteController::class)->except(['destroy']);
        });
        Route::middleware('role:alvaro,admin')->group(function () {
            Route::apiResource('clients', ClienteController::class)->only(['destroy']);
        });
        Route::apiResource('items', ArticuloController::class);

        // Agenda (D2): lectura para alvaro, admin, recepcion y estilista (ve todas las
        // citas); el contador no tiene acceso. alvaro entra por bypass, se enumera por claridad.
        Route::middleware('role:alvaro,admin,recepcion,estilista')->group(function () {
            Route::apiResource('appointments', CitaController::class)->only(['index', 'show']);
        });
        // Escritura (crear, cambiar estado, editar detalles): sin estilista ni contador. D11: las citas
        // no se borran; se cancelan y se reactivan por estado (PUT/PATCH {status}), por eso no hay destroy.
        Route::middleware('role:alvaro,admin,recepcion')->group(function () {
            Route::put('appointments/{appointment}/details', [CitaController::class, 'updateDetails']);
            Route::apiResource('appointments', CitaController::class)->except(['index', 'show', 'destroy']);
        });
    });

    // -------------------------------------------------------------
    // NIVEL 1: GENERAL (Todos los roles autenticados)
    // -------------------------------------------------------------
    // Agendar citas, ver clientes y marcar asistencia
    // son operaciones básicas que todo el equipo necesita hacer.
    // NOTA: El dashboard (/) NO está aquí; requiere rol financiero.

    // -------------------------------------------------------------
    // DASHBOARD BI (SPA asíncrona): endpoints JSON del Centro de Mando.
    // Viven en web.php (no en api.php) a propósito: la sesión web + CSRF
    // protege estos datos y el frontend del panel no usa tokens Sanctum.
    // Fuente de datos: Libro Mayor vía DashboardService.
    // -------------------------------------------------------------
    Route::prefix('panel/api')->name('panel.')->group(function () {
        // Lectura financiera (S3/SEG-03): solo alvaro y contador, como el dashboard (/).
        Route::middleware('role:alvaro,contador')->group(function () {
            // Payload BI del rango (KPIs del mayor, serie, métodos, ranking, meta)
            Route::get('datos', [PanelController::class, 'datos'])->name('datos');
            // Quick View (modal) de un movimiento de caja con su asiento
            Route::get('movimientos/{id}', [PanelController::class, 'movimiento'])->name('movimiento');
            // Bitácora de acciones sensibles (D4): el alcance del contador se fuerza en el controlador.
            Route::get('bitacora', [PanelController::class, 'bitacora'])->name('bitacora');
        });
        // Meta mensual dinámica (solo administrador)
        Route::post('meta', [PanelController::class, 'guardarMeta'])->middleware('role:admin')->name('meta');
    });

    // Agenda (D2): lectura para alvaro, admin, recepcion y estilista; contador sin acceso.
    Route::get('/agenda', [CitaController::class, 'agenda'])->middleware('role:alvaro,admin,recepcion,estilista');

    // Asistencia (D4): alvaro, admin, recepcion y estilista; el contador no tiene RRHH.
    Route::middleware('role:alvaro,admin,recepcion,estilista')->group(function () {
        Route::get('/asistencia', [AsistenciaController::class, 'index']);
        Route::post('/asistencia', [AsistenciaController::class, 'store']);
        Route::post('/asistencia/salida', [AsistenciaController::class, 'salida']);
    });

    // Notificaciones (API para campanita en navbar - todos los roles autenticados)
    Route::prefix('notificaciones/api')->name('notificaciones.api.')->group(function () {
        Route::get('count', [NotificationController::class, 'count'])->name('count');
        Route::get('list', [NotificationController::class, 'list'])->name('list');
        Route::post('{id}/read', [NotificationController::class, 'markRead'])->name('read');
        Route::post('read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    });

    // Vista completa de notificaciones (Ver todas)
    Route::get('/notificaciones', [NotificationController::class, 'index'])->name('notificaciones.index');

    // Clientes (D3): estilista y contador sin módulo. recepción ve, crea y edita solo
    // contacto (ClienteController ignora grupo y crédito); borrar solo admin y alvaro.
    Route::middleware('role:alvaro,admin,recepcion')->group(function () {
        Route::get('/clientes', [ClienteController::class, 'index']);
        Route::post('/clientes', [ClienteController::class, 'store']);
        Route::put('/clientes/{id}', [ClienteController::class, 'update']);
        // CUSTOMER 360: perfil financiero del cliente (citas, facturas, CxC)
        Route::get('/clientes/{id}', [ClienteController::class, 'show']);
    });
    Route::delete('/clientes/{id}', [ClienteController::class, 'destroy'])->middleware('role:alvaro,admin');

    // -------------------------------------------------------------
    // NIVEL 2: CAJA Y RECEPCIÓN (Acceso: recepción, contador y admin)
    // -------------------------------------------------------------
    // Manejo de dinero, punto de venta y cuentas por cobrar. Con la
    // reestructuración RBAC, 'admin' ya no tiene bypass global: se enumera
    // explícitamente (es gestión operativa de caja). 'alvaro' entra por bypass.

    Route::middleware(['role:recepcion,contador,admin'])->group(function () {

        Route::get('/pos', function () {
            // Fase 1 Administración: variantes de precio y fórmulas (BOM) para
            // el selector de variantes y el editor de consumo real en el POS.
            $servicios = Servicio::with(['variantes', 'formulas.articulo'])
                ->where('is_active', true)
                ->orderBy('name', 'asc')
                ->get();
            $productos = Articulo::where('type', '!=', 'servicio')->orderBy('producto', 'asc')->get();
            $clientes = Cliente::with('grupo')->orderBy('name', 'asc')->get();

            $contratoCompartido = app(\App\Services\PrestacionCompartidaService::class)->disponible();
            $participantesCompartidos = $contratoCompartido ? \App\Models\Usuario::where('is_active', true)->orderBy('name')->get(['id','name']) : collect();
            return view('sales.pos', compact('servicios', 'productos', 'clientes', 'contratoCompartido', 'participantesCompartidos'));
        });

        Route::post('/sales', [VentaController::class, 'store']);
        // D13: el contador no factura citas (no tiene agenda); recepcion y admin sí, alvaro por bypass.
        Route::post('/sales/bill-appointment/{appointment}', [VentaController::class, 'facturarCita'])->middleware('role:recepcion,admin');

        Route::get('/historial-ventas', [VentaController::class, 'index']);
        Route::get('/ventas/{id}/ticket', [VentaController::class, 'ticket']);
        Route::get('/ventas/{id}/documento', [VentaController::class, 'documento']);
        Route::post('/ventas/{id}/cobrar', [VentaController::class, 'cobrar']);
        // DOBLE CONFIRMACIÓN: anular requiere PIN de supervisor dentro del
        // controlador (modo estricto). D5: admin y recepción pueden intentar la
        // anulación (alvaro por bypass); el contador no anula. Sólo se ejecuta
        // con el PIN de un rol supervisor.
        Route::post('/ventas/{id}/anular', [VentaController::class, 'anular'])->middleware('role:admin,recepcion');

        // Mis aprobaciones pendientes (para cajeros/recepción)
        Route::get('/mis-aprobaciones', [VentaController::class, 'misAprobaciones'])->name('ventas.mis-aprobaciones');

        Route::get('/adelantos', [AdelantoController::class, 'index']);
        Route::post('/adelantos', [AdelantoController::class, 'store']);
        Route::delete('/adelantos/{id}', [AdelantoController::class, 'destroy']);

        Route::get('/caja/arqueo', [CajaController::class, 'index']);
        Route::post('/caja/abrir', [CajaController::class, 'open']);
        Route::post('/caja/cerrar', [CajaController::class, 'close']);

        Route::get('/mesa-cambio', [MesaCambioController::class, 'index']);
        Route::post('/mesa-cambio/operar', [MesaCambioController::class, 'store']);
        Route::post('/mesa-cambio/tasa-oficial', [MesaCambioController::class, 'registrarTasaOficial'])->name('mesa.tasa.oficial');
    });

    // -------------------------------------------------------------
    // CAJA CHICA (D10): recepcion, admin, contador y alvaro (propietario). Cada gasto exige el PIN
    // de un autorizador (nunca el propio); recepcion no pasa a ser responsable de la caja.
    // -------------------------------------------------------------
    Route::middleware(['role:recepcion,admin,contador,alvaro'])->group(function () {
        Route::get('/caja-chica', [CajaChicaController::class, 'index']);
        Route::post('/caja-chica/gasto', [CajaChicaController::class, 'store']);
    });

    // -------------------------------------------------------------
    // NIVEL 3: FINANZAS
    // -------------------------------------------------------------
    // RBAC reestructurado (octubre 2026):
    //  - CONTABILIDAD (diario, gasto, mayor, resultados, balance, catálogo,
    //    asientos manuales y periodos/cierre fiscal): EXCLUSIVA de 'alvaro'
    //    y del 'contador' (auditoría financiera). El administrador recibe 403
    //    si intenta acceder por URL directa.
    //  - REPORTES, BANCOS Y CxP: 'admin' y 'contador' (operación financiera
    //    diaria); 'alvaro' entra por bypass global. Los RETIROS del propietario
    //    van aparte (alvaro y contador, D1).
    Route::middleware(['role:admin,contador'])->group(function () {

        // Reportes Financieros
        Route::get('/reportes', [ReporteController::class, 'index']);
        Route::get('/reportes/excel', [ReporteController::class, 'exportExcel']);
        Route::get('/reportes/pdf', [ReporteController::class, 'exportPdf']);

        Route::get('/cuentas-por-pagar', [CuentaPorPagarController::class, 'index']);
        Route::post('/cuentas-por-pagar/abonar', [CuentaPorPagarController::class, 'store']);

        Route::get('/bancos', [BancoController::class, 'index']);
        Route::post('/bancos/depositar', [BancoController::class, 'depositar']);
        Route::post('/bancos/transferir', [BancoController::class, 'transferir']);
        Route::post('/bancos/cargo', [BancoController::class, 'registrarCargo'])->name('bancos.cargo');
        Route::post('/bancos/abono', [BancoController::class, 'registrarAbono'])->name('bancos.abono');
        Route::get('/bancos/{cuenta_bancaria}/libro', [BancoController::class, 'libro'])->name('bancos.libro');
        Route::get('/bancos/{cuenta_bancaria}/conciliacion', [BancoController::class, 'conciliacion'])->name('bancos.conciliacion');
        Route::post('/bancos/{cuenta_bancaria}/conciliacion', [BancoController::class, 'guardarConciliacion'])->name('bancos.conciliar');
    });

    // RETIROS DEL PROPIETARIO (D1): solo 'alvaro' (bypass) y 'contador'.
    // 'admin' recibe 403 aunque conserve reportes, bancos y CxP.
    Route::middleware(['role:alvaro,contador'])->group(function () {
        Route::get('/retiros', [RetiroController::class, 'index']);
        Route::post('/retiros', [RetiroController::class, 'store']);
    });

    // CONTABILIDAD: bloque exclusivo del rol Álvaro + Contador (auditoría
    // financiera). Un administrador que acceda por URL directa obtiene 403.
    // El Dashboard Gerencial BI (Centro de Mando) también requiere acceso
    // financiero porque lee exclusivamente del Libro Mayor (§5.10 AGENTS.md).
    Route::middleware(['role:alvaro,contador'])->group(function () {

        // AC-04B2B1: el controlador exige además bootstrap/identidad SQL de ensayo.
        Route::get('/contabilidad/politicas/ensayo', [\App\Http\Controllers\AccountingAdministrationController::class,'index'])->name('accounting.administration.index');
        Route::get('/contabilidad/politicas/ensayo/{version}', [\App\Http\Controllers\AccountingAdministrationController::class,'review'])->name('accounting.administration.review');
        Route::post('/contabilidad/politicas/ensayo/{target}/{action}', [\App\Http\Controllers\AccountingAdministrationController::class,'record'])->whereIn('action',['approve','enable','revoke'])->name('accounting.administration.record');

        // Dashboard Gerencial BI (Centro de Mando)
        Route::get('/', [PanelController::class, 'index']);

        // Contabilidad
        Route::get('/contabilidad', [ContabilidadController::class, 'diario']);
        Route::post('/contabilidad/gasto', [ContabilidadController::class, 'storeGasto']);
        Route::get('/contabilidad/mayor', [ContabilidadController::class, 'mayor']);
        Route::get('/contabilidad/resultados', [ContabilidadController::class, 'resultados'])->name('contabilidad.resultados');
        Route::get('/contabilidad/balance', [PeriodoContableController::class, 'balanceGeneral'])->name('contabilidad.balance');

        // Catálogo de Cuentas
        Route::prefix('catalogo')->name('catalogo.')->group(function () {
            Route::get('/', [CuentaContableController::class, 'index'])->name('index');
            Route::get('/tree', [CuentaContableController::class, 'tree'])->name('tree');
            Route::post('/', [CuentaContableController::class, 'store'])->name('store');
            Route::put('/{id}', [CuentaContableController::class, 'update'])->name('update');
            Route::delete('/{id}', [CuentaContableController::class, 'destroy'])->name('destroy');
            Route::get('/plantilla', [CuentaContableController::class, 'descargarPlantilla'])->name('plantilla');
            Route::post('/importar', [CuentaContableController::class, 'importar'])->name('importar');
            Route::get('/exportar', [CuentaContableController::class, 'exportar'])->name('exportar');
        });

        // Asientos Manuales
        Route::prefix('asientos')->name('asientos.')->group(function () {
            Route::get('/', [AsientoManualController::class, 'index'])->name('index');
            Route::get('/crear', [AsientoManualController::class, 'create'])->name('create');
            Route::post('/', [AsientoManualController::class, 'store'])->name('store');
            Route::get('/{id}', [AsientoManualController::class, 'show'])->name('show');
            Route::post('/{id}/reversar', [AsientoManualController::class, 'reversar'])->name('reversar');
        });

        // Periodos Contables y Cierre Fiscal
        Route::prefix('periodos')->name('periodos.')->group(function () {
            Route::get('/', [PeriodoContableController::class, 'index'])->name('index');
            Route::get('/create', [PeriodoContableController::class, 'create'])->name('create');
            Route::post('/', [PeriodoContableController::class, 'store'])->name('store');
            Route::get('/{periodo}', [PeriodoContableController::class, 'show'])->name('show');
            Route::post('/{periodo}/cierre', [PeriodoContableController::class, 'cierreFiscal'])->name('cierre');
        });
    });

    // -------------------------------------------------------------
    // MESA DE APROBACIONES (gobernanza): SOLO Álvaro (Propietario)
    // -------------------------------------------------------------
    // Transacciones retenidas ('pendiente_aprobacion'): al aprobar se ejecutan
    // los efectos físicos y el asiento contable; al rechazar quedan anuladas
    // con motivo de auditoría.
    Route::middleware(['role:alvaro'])->group(function () {
        Route::get('/aprobaciones', [AprobacionController::class, 'index'])->name('aprobaciones.index');
        Route::post('/aprobaciones/venta/{id}/aprobar', [AprobacionController::class, 'aprobarVenta'])->name('aprobaciones.venta.aprobar');
        Route::post('/aprobaciones/venta/{id}/rechazar', [AprobacionController::class, 'rechazarVenta'])->name('aprobaciones.venta.rechazar');
        Route::post('/aprobaciones/compra/{id}/aprobar', [AprobacionController::class, 'aprobarCompra'])->name('aprobaciones.compra.aprobar');
        Route::post('/aprobaciones/compra/{id}/rechazar', [AprobacionController::class, 'rechazarCompra'])->name('aprobaciones.compra.rechazar');

        // Autorizadores por acción (D8): solo Álvaro elige a quién delega cada PIN.
        Route::get('/autorizaciones', [AutorizacionController::class, 'index'])->name('autorizaciones.index');
        Route::post('/autorizaciones', [AutorizacionController::class, 'update'])->name('autorizaciones.update');

        // Fase 2a: cuenta bancaria que recibe cada método de pago no efectivo por moneda (sin ella, ese cobro se rechaza).
        Route::post('/bancos/metodos-pago', [BancoController::class, 'guardarMetodosPago'])->name('bancos.metodos_pago');
    });

    // -------------------------------------------------------------
    // NIVEL 3b: LECTURA DE NÓMINA E INVENTARIO (D4) - admin y contador
    // -------------------------------------------------------------
    // El contador es de SOLO LECTURA en nómina e inventario (kárdex, alertas de
    // caducidad, mermas y detalle de compras); no entra a proveedores, a
    // /nomina/wizard ni a RRHH. Todo lo que escribe y las pantallas de captura
    // siguen en el grupo role:admin de abajo. Álvaro entra por bypass.
    Route::middleware(['role:admin,contador'])->group(function () {
        Route::get('/nomina', [NominaController::class, 'index']);
        Route::get('/nomina/estructuras', [NominaController::class, 'estructuras']);
        Route::get('/nomina/corrida/{id}', [NominaController::class, 'corrida']);
        Route::get('/nomina/colilla/{id}', [NominaController::class, 'colilla']);
        // Colilla de planillas legacy (pre-HRMS), solo lectura
        Route::get('/nomina/legacy/{id}/ticket', [NominaController::class, 'ticketLegacy']);

        Route::get('/inventario', [InventarioController::class, 'index']);
        Route::get('/inventario/kardex', [InventarioController::class, 'kardex']);
        Route::get('/inventario/kardex/excel', [InventarioController::class, 'kardexExcel'])->name('inventario.kardex.excel');
        Route::get('/inventario/kardex/pdf', [InventarioController::class, 'kardexPdf'])->name('inventario.kardex.pdf');
        Route::get('/inventario/alertas-caducidad', [InventarioController::class, 'alertasCaducidad'])->name('inventario.alertas.caducidad');
        Route::get('/mermas', [MermaController::class, 'index']);

        // Factura de compra: detalle auditable (la anulación sigue solo admin)
        Route::get('/compras/{id}', [FacturaCompraController::class, 'show'])->name('compras.show');
    });

    // -------------------------------------------------------------
    // NIVEL 4: GESTIÓN DEL NEGOCIO (Administrador; Álvaro entra por bypass)
    // -------------------------------------------------------------
    // Operaciones críticas del negocio que ningún otro empleado debe ver:
    // recursos humanos, inventario, catálogos operativos y respaldos.
    Route::middleware(['role:admin'])->group(function () {

        // Recursos Humanos y Nómina (HRMS corporativo)
        Route::get('/empleados', [EmpleadoController::class, 'index']);
        Route::post('/empleados', [EmpleadoController::class, 'store']);
        Route::put('/empleados/{id}', [EmpleadoController::class, 'update']);
        Route::delete('/empleados/{id}', [EmpleadoController::class, 'destroy']);

        // Dashboard RRHH, Perfil 360, Turnos y Propinas
        Route::get('/rrhh', [RrhhController::class, 'index']);
        Route::get('/rrhh/colaborador/{id}', [RrhhController::class, 'perfil']);
        Route::get('/rrhh/turnos', [RrhhController::class, 'turnos']);
        Route::post('/rrhh/turnos', [RrhhController::class, 'turnosStore']);
        Route::put('/rrhh/turnos/{id}', [RrhhController::class, 'turnosUpdate']);
        Route::post('/rrhh/turnos/asignar', [RrhhController::class, 'turnosAsignar']);
        Route::get('/rrhh/propinas', [RrhhController::class, 'propinas']);
        Route::post('/rrhh/propinas', [RrhhController::class, 'propinasStore']);

        // Gestión de Permisos (Leave Management)
        Route::get('/ausencias', [AusenciaController::class, 'index']);
        Route::post('/ausencias', [AusenciaController::class, 'store']);
        Route::post('/ausencias/{id}/aprobar', [AusenciaController::class, 'aprobar']);
        Route::post('/ausencias/{id}/rechazar', [AusenciaController::class, 'rechazar']);
        Route::post('/ausencias/{id}/cancelar', [AusenciaController::class, 'cancelar']);

        // Nómina: wizard con previsualización, corridas y estructuras (D4: las lecturas
        // de nómina están en el grupo de solo lectura de más abajo; aquí, captura y escritura)
        Route::get('/nomina/wizard', [NominaController::class, 'wizard']);
        Route::post('/nomina/previsualizar', [NominaController::class, 'previsualizar']);
        Route::post('/nomina/procesar', [NominaController::class, 'procesar']);
        Route::post('/nomina/estructuras', [NominaController::class, 'estructurasStore']);
        Route::post('/nomina/estructuras/{id}/toggle', [NominaController::class, 'estructurasToggle']);
        Route::post('/nomina/corrida/{id}/anular', [NominaController::class, 'anular']);

        // Control de Inventario y Proveedores (D4: las lecturas de inventario, kárdex,
        // mermas y compras están en el grupo de solo lectura; aquí, captura y escritura)
        Route::post('/inventario', [InventarioController::class, 'store']);
        Route::put('/inventario/{id}', [InventarioController::class, 'update']);
        Route::delete('/inventario/{id}', [InventarioController::class, 'destroy']);
        Route::get('/inventario/comprar', [InventarioController::class, 'createCompra']);
        Route::post('/inventario/comprar', [InventarioController::class, 'registrarCompra']);
        Route::post('/mermas', [MermaController::class, 'store']);
        Route::post('/inventario/kardex/apertura', [InventarioController::class, 'registrarApertura'])->name('inventario.kardex.apertura');

        // Anulación de facturas de compra con reversión
        Route::post('/compras/{id}/anular', [FacturaCompraController::class, 'anular'])->name('compras.anular');

        Route::get('/proveedores', [ProveedorController::class, 'index']);
        Route::get('/proveedores/{id}', [ProveedorController::class, 'show'])->name('proveedores.show');
        Route::post('/proveedores', [ProveedorController::class, 'store']);
        Route::put('/proveedores/{id}', [ProveedorController::class, 'update']);
        Route::delete('/proveedores/{id}', [ProveedorController::class, 'destroy']);

        // Configuración de Catálogos y Fórmulas
        Route::get('/servicios', [ServicioController::class, 'index']);
        Route::post('/servicios', [ServicioController::class, 'store']);
        Route::put('/servicios/{id}', [ServicioController::class, 'update']);
        Route::delete('/servicios/{id}', [ServicioController::class, 'destroy']);
        // Fase 1: alta rápida de categorías de servicios
        Route::post('/servicios/categorias', [ServicioController::class, 'storeCategoria']);

        Route::get('/formulas', [FormulaController::class, 'index']);
        Route::post('/formulas', [FormulaController::class, 'store']);
        Route::put('/formulas/{id}', [FormulaController::class, 'update']);
        Route::delete('/formulas/{id}', [FormulaController::class, 'destroy']);

        // Fase 1: grupos de clientes (fidelización y descuento automático)
        Route::post('/clientes/grupos', [ClienteController::class, 'storeGrupo']);

        // Seguridad del Sistema
        Route::get('/backups', [RespaldoController::class, 'index']);
        Route::get('/backups/descargar', [RespaldoController::class, 'download']);
        Route::post('/backups/restaurar', [RespaldoController::class, 'restore']);
    });

    Route::prefix('portal')->name('portal.')->group(function () {
        Route::get('/login', [PortalColaboradorController::class, 'showLogin'])->name('login');
        Route::post('/login', [PortalColaboradorController::class, 'login'])->name('login.post');
        Route::post('/logout', [PortalColaboradorController::class, 'logout'])->name('logout');

        Route::middleware(['auth'])->group(function () {
            Route::get('/dashboard', [PortalColaboradorController::class, 'dashboard'])->name('dashboard');
            Route::get('/comisiones', [PortalColaboradorController::class, 'comisiones'])->name('comisiones');
            Route::get('/nominas', [PortalColaboradorController::class, 'nominas'])->name('nominas');
            Route::get('/adelantos', [PortalColaboradorController::class, 'adelantos'])->name('adelantos');
            Route::get('/perfil', [PortalColaboradorController::class, 'perfil'])->name('perfil');
            Route::post('/perfil/password', [PortalColaboradorController::class, 'updatePassword'])->name('perfil.password');
        });
    });
});
