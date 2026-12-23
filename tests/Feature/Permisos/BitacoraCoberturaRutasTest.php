<?php

namespace Tests\Feature\Permisos;

use Illuminate\Routing\Route;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\TestCase;

/**
 * Fase D: cobertura de la bitacora sobre las rutas que ESCRIBEN (POST, PUT, PATCH, DELETE) de contabilidad,
 * inventario, caja, nomina y usuarios.
 *
 * Toda ruta del alcance debe estar en INSTRUMENTADAS (con la o las acciones del catalogo de
 * config/bitacora.php que registra) o en EXCEPCIONES (con tipo y justificacion). Una ruta nueva sin clasificar
 * hace fallar la prueba: obliga a decidir si deja rastro o por que no.
 *
 * Tipos de excepcion (solo para rutas que NO mueven dinero ni inventario):
 *  - sin_efecto: no persiste nada relevante o el controlador es un esqueleto vacio.
 *  - pendiente:  HUECO CONOCIDO. No deja rastro en la bitacora; se declara aqui para que sea visible y se cierre
 *                en un bloque posterior (ver docs/PLAN-ACTIVO.md, "Bitacora: huecos pendientes").
 *  El tipo "documento" (la operacion guarda su usuario y basta) se RETIRO el 2026-12-22: regla del propietario, toda
 *  accion que mueve dinero o inventario deja su fila en la bitacora aunque el documento guarde su usuario.
 *
 * Regla del 2026-12-22 (endurecida): las rutas de MUEVEN_DINERO_O_INVENTARIO deben estar instrumentadas con la accion
 * indicada y no pueden figurar como excepcion ni como hueco. Ademas, ninguna excepcion puede llamar desde su metodo de
 * controlador a servicios que muevan dinero o inventario (test_ninguna_excepcion_llama_a_servicios_financieros).
 *
 * Limite honesto de la comprobacion: verifica que la accion exista en el catalogo y que el archivo del controlador
 * (o el servicio declarado en REGISTRA_EN_SERVICIO) la registre. Que la accion se ejecute con sus datos lo prueban las
 * pruebas por accion (ver test_cada_accion_del_catalogo_tiene_una_prueba). El guardia de excepciones solo ve llamadas
 * directas desde el metodo del controlador: una llamada indirecta (a traves de otra clase propia) no se detecta.
 */
class BitacoraCoberturaRutasTest extends TestCase
{
    /**
     * Rutas que mueven dinero o inventario => acciones que DEBEN registrar (todas deben estar en INSTRUMENTADAS).
     * Agregar aqui toda ruta nueva que toque caja, bancos, divisas, inventario, CxC/CxP, compras, ventas o nomina.
     */
    private const MUEVEN_DINERO_O_INVENTARIO = [
        'POST sales' => ['venta.crear'],
        'POST sales/bill-appointment/{appointment}' => ['venta.crear'],
        'POST ventas/{id}/cobrar' => ['venta.cobrar'],
        'POST ventas/{id}/anular' => ['venta.anular'],
        'POST adelantos' => ['adelanto.crear'],
        'DELETE adelantos/{id}' => ['adelanto.revertir'],
        'POST mesa-cambio/operar' => ['cambio.operar'],
        'POST bancos/depositar' => ['banco.movimiento'],
        'POST bancos/transferir' => ['banco.movimiento'],
        'POST bancos/cargo' => ['banco.movimiento'],
        'POST bancos/abono' => ['banco.movimiento'],
        'POST inventario/comprar' => ['compra.registrar'],
        'POST compras/{id}/anular' => ['compra.anular'],
        'POST cuentas-por-pagar/abonar' => ['cxp.abono'],
        'POST retiros' => ['retiro.registrar'],
        'POST contabilidad/gasto' => ['gasto.registrar'],
        'POST caja-chica/gasto' => ['caja_chica.gasto'],
        'POST caja/abrir' => ['caja.abrir'],
        'POST caja/cerrar' => ['caja.cerrar'],
        'POST nomina/procesar' => ['nomina.procesar'],
        'POST nomina/corrida/{id}/anular' => ['nomina.anular'],
        'POST rrhh/propinas' => ['propina.registrar'],
        'POST mermas' => ['inventario.merma'],
        'POST inventario/kardex/apertura' => ['inventario.apertura'],
        'POST aprobaciones/venta/{id}/aprobar' => ['aprobacion.venta'],
        'POST aprobaciones/venta/{id}/rechazar' => ['aprobacion.venta'],
        'POST aprobaciones/compra/{id}/aprobar' => ['aprobacion.compra'],
        'POST aprobaciones/compra/{id}/rechazar' => ['aprobacion.compra'],
        'POST asientos' => ['asiento.manual'],
        'POST asientos/{id}/reversar' => ['asiento.reversar'],
    ];

    /** Acciones de operacion (regla del 2026-12-22) => archivo de servicio donde se registran, si no es el controlador. */
    private const REGISTRA_EN_SERVICIO = [
        'compra.registrar' => 'app/Services/CompraService.php',
        'compra.anular' => 'app/Services/CompraService.php',
        'cxp.abono' => 'app/Services/PagoProveedorService.php',
        'nomina.procesar' => 'app/Services/NominaService.php',
    ];

    /** Acciones de operacion de la regla del 2026-12-22: se registran con registrarOperacion('accion', ...). */
    private const ACCIONES_DE_OPERACION = [
        'cambio.operar', 'banco.movimiento', 'venta.crear', 'venta.cobrar', 'compra.registrar', 'compra.anular',
        'cxp.abono', 'retiro.registrar', 'gasto.registrar', 'adelanto.crear', 'nomina.procesar', 'propina.registrar',
    ];

    /** Lo que un metodo de controlador exceptuado NO puede llamar: servicios que mueven dinero o inventario. */
    private const PATRON_SERVICIOS_FINANCIEROS = '/\b(ContabilidadService|DivisaService|InventarioService|CompraService|FondosService|LibroPagosService|PagoProveedorService|AprobacionService|CierreService|StockLedger)\b|->contabilizar\w*\(|[nN]ominaService->(procesar|anular)\(|\bFacturaCompra::create|\bPago(Proveedor)?::create/';

    /** Alcance: modulo => prefijos de URI (la URI o cualquier subruta). */
    private const ALCANCE = [
        'contabilidad' => ['asientos', 'periodos', 'contabilidad', 'catalogo', 'retiros', 'bancos', 'cuentas-por-pagar'],
        'inventario' => ['inventario', 'mermas', 'compras', 'proveedores', 'servicios', 'formulas', 'api/items'],
        'caja' => ['caja', 'caja-chica', 'adelantos', 'mesa-cambio', 'ventas', 'sales', 'aprobaciones'],
        'nomina' => ['nomina', 'rrhh/propinas'],
        'usuarios' => ['empleados', 'autorizaciones', 'portal/perfil'],
    ];

    /** ruta => acciones del catalogo que registra. */
    private const INSTRUMENTADAS = [
        // contabilidad
        'POST asientos' => ['asiento.manual'],
        'POST asientos/{id}/reversar' => ['asiento.reversar'],
        'POST periodos/{periodo}/cierre' => ['periodo.cierre'],
        // inventario
        'POST inventario' => ['inventario.precio'],
        'PUT inventario/{id}' => ['inventario.precio'],
        'DELETE inventario/{id}' => ['producto.eliminar'],
        'POST inventario/kardex/apertura' => ['inventario.apertura'],
        'POST mermas' => ['inventario.merma'],
        'POST servicios' => ['servicio.precio'],
        'PUT servicios/{id}' => ['servicio.precio'],
        'DELETE servicios/{id}' => ['servicio.eliminar'],
        'POST formulas' => ['servicio.formula'],
        'PUT formulas/{id}' => ['servicio.formula'],
        'DELETE formulas/{id}' => ['servicio.formula'],
        // caja y ventas: cada venta, cada cobro y cada anulacion dejan fila (ademas del descuento manual)
        'POST caja/abrir' => ['caja.abrir'],
        'POST caja/cerrar' => ['caja.cerrar'],
        'POST caja-chica/gasto' => ['caja_chica.gasto'],
        'POST ventas/{id}/anular' => ['venta.anular'],
        'POST ventas/{id}/cobrar' => ['venta.cobrar'],
        'POST sales' => ['venta.crear', 'descuento.manual'],
        'POST sales/bill-appointment/{appointment}' => ['venta.crear', 'descuento.manual'],
        'POST adelantos' => ['adelanto.crear'],
        'POST mesa-cambio/operar' => ['cambio.operar'],
        'POST aprobaciones/venta/{id}/aprobar' => ['aprobacion.venta'],
        'POST aprobaciones/venta/{id}/rechazar' => ['aprobacion.venta'],
        'POST aprobaciones/compra/{id}/aprobar' => ['aprobacion.compra'],
        'POST aprobaciones/compra/{id}/rechazar' => ['aprobacion.compra'],
        // usuarios
        'POST portal/perfil/password' => ['usuario.editar'],
        'POST empleados' => ['usuario.crear'],
        'PUT empleados/{id}' => ['usuario.editar'],
        'DELETE empleados/{id}' => ['usuario.baja'],
        'POST autorizaciones' => ['autorizadores.editar'],
        // nomina
        'POST nomina/procesar' => ['nomina.procesar'],
        'POST nomina/corrida/{id}/anular' => ['nomina.anular'],
        'POST rrhh/propinas' => ['propina.registrar'],
        'DELETE adelantos/{id}' => ['adelanto.revertir'],
        // bancos, compras, pagos a proveedores y salidas de fondos
        'POST bancos/{cuenta_bancaria}/conciliacion' => ['banco.conciliacion'],
        'POST bancos/depositar' => ['banco.movimiento'],
        'POST bancos/transferir' => ['banco.movimiento'],
        'POST bancos/cargo' => ['banco.movimiento'],
        'POST bancos/abono' => ['banco.movimiento'],
        'POST bancos/metodos-pago' => ['banco.metodo_pago'],
        'POST inventario/comprar' => ['compra.registrar'],
        'POST compras/{id}/anular' => ['compra.anular'],
        'POST cuentas-por-pagar/abonar' => ['cxp.abono'],
        'POST retiros' => ['retiro.registrar'],
        'POST contabilidad/gasto' => ['gasto.registrar'],
        'POST mesa-cambio/tasa-oficial' => ['tasa.oficial'],
        // proveedores
        'POST proveedores' => ['proveedor.cambio'],
        'PUT proveedores/{id}' => ['proveedor.cambio'],
        'DELETE proveedores/{id}' => ['proveedor.cambio'],
        // catalogo de cuentas
        'POST catalogo' => ['catalogo.cuenta'],
        'PUT catalogo/{id}' => ['catalogo.cuenta'],
        'DELETE catalogo/{id}' => ['catalogo.cuenta'],
        'POST catalogo/importar' => ['catalogo.cuenta'],
    ];

    /** ruta => [tipo, justificacion]. */
    private const EXCEPCIONES = [
        // ---- contabilidad
        'POST periodos' => ['sin_efecto', 'Alta de un periodo vacio (nombre, fechas, estado abierto): no mueve saldos ni asientos y rechaza solapamientos. El cierre, que si es irreversible, esta instrumentado (periodo.cierre).'],
        'POST contabilidad/politicas/ensayo/{target}/{action}' => ['pendiente', 'Solo opera en modo ensayo (el controlador exige la identidad SQL de ensayo, AC-04B2B1); sin bitacora. Se decide junto con el codigo de modo prueba (PLAN-ACTIVO, fase de entrega, punto 2).'],
        // ---- inventario y catalogos operativos
        'POST servicios/categorias' => ['sin_efecto', 'Alta de una etiqueta de agrupacion para reportes; sin precio, saldo ni inventario.'],
        'POST api/items' => ['sin_efecto', 'ArticuloController es un esqueleto vacio (ningun metodo hace nada); el catalogo real es /inventario.'],
        'PUT|PATCH api/items/{item}' => ['sin_efecto', 'ArticuloController es un esqueleto vacio (ningun metodo hace nada); el catalogo real es /inventario.'],
        'DELETE api/items/{item}' => ['sin_efecto', 'ArticuloController es un esqueleto vacio (ningun metodo hace nada); el catalogo real es /inventario.'],
        // ---- nomina (las rutas que mueven dinero estan instrumentadas; aqui solo lo que no lo mueve)
        'POST nomina/previsualizar' => ['sin_efecto', 'Paso de vista previa del wizard: calcula y no persiste (el paso que escribe es procesar, instrumentado como nomina.procesar).'],
        'POST nomina/estructuras' => ['pendiente', 'Alta de estructura salarial (define como se calcula la nomina) sin bitacora. No mueve dinero: lo mueve procesar, que si deja fila.'],
        'POST nomina/estructuras/{id}/toggle' => ['pendiente', 'Activa o desactiva una estructura salarial sin bitacora. No mueve dinero: lo mueve procesar, que si deja fila.'],
        // ---- usuarios
    ];

    private const METODOS_ESCRITURA = ['POST', 'PUT', 'PATCH', 'DELETE'];

    /** @return array<string, Route> clave "METODOS uri" => ruta, solo las del alcance */
    private function rutasDelAlcance(): array
    {
        $rutas = [];
        foreach (RouteFacade::getRoutes()->getRoutes() as $ruta) {
            $metodos = array_values(array_filter($ruta->methods(), fn ($m) => in_array($m, self::METODOS_ESCRITURA, true)));
            if ($metodos === []) {
                continue;
            }
            $uri = ltrim($ruta->uri(), '/');
            if ($this->modulo($uri) === null) {
                continue;
            }
            $rutas[implode('|', $metodos).' '.$uri] = $ruta;
        }
        ksort($rutas);

        return $rutas;
    }

    private function modulo(string $uri): ?string
    {
        foreach (self::ALCANCE as $modulo => $prefijos) {
            foreach ($prefijos as $prefijo) {
                if ($uri === $prefijo || str_starts_with($uri, $prefijo.'/')) {
                    return $modulo;
                }
            }
        }

        return null;
    }

    public function test_el_alcance_enumera_rutas_de_los_cinco_modulos(): void
    {
        $modulos = [];
        foreach (array_keys($this->rutasDelAlcance()) as $clave) {
            $modulos[$this->modulo(explode(' ', $clave, 2)[1])] = true;
        }

        $this->assertEqualsCanonicalizing(array_keys(self::ALCANCE), array_keys($modulos));
        $this->assertGreaterThan(60, count($this->rutasDelAlcance()), 'El recorrido de rutas devolvio demasiado poco: revisar el alcance.');
    }

    public function test_toda_ruta_de_escritura_deja_rastro_o_esta_exceptuada_con_justificacion(): void
    {
        $sinClasificar = [];
        foreach (array_keys($this->rutasDelAlcance()) as $clave) {
            $instrumentada = array_key_exists($clave, self::INSTRUMENTADAS);
            $exceptuada = array_key_exists($clave, self::EXCEPCIONES);
            if (! $instrumentada && ! $exceptuada) {
                $sinClasificar[] = $clave;
            }
            $this->assertFalse($instrumentada && $exceptuada, "{$clave} esta a la vez instrumentada y exceptuada.");
        }

        $this->assertSame([], $sinClasificar, "Rutas de escritura sin bitacora ni excepcion justificada:\n  ".implode("\n  ", $sinClasificar));
    }

    public function test_no_hay_entradas_obsoletas_en_las_listas(): void
    {
        $existentes = array_keys($this->rutasDelAlcance());
        $obsoletas = array_values(array_diff(
            array_merge(array_keys(self::INSTRUMENTADAS), array_keys(self::EXCEPCIONES)),
            $existentes,
        ));

        $this->assertSame([], $obsoletas, "Entradas que ya no corresponden a una ruta del alcance:\n  ".implode("\n  ", $obsoletas));
    }

    public function test_las_rutas_instrumentadas_registran_acciones_reales_del_catalogo(): void
    {
        $catalogo = config('bitacora.acciones');
        $rutas = $this->rutasDelAlcance();

        foreach (self::INSTRUMENTADAS as $clave => $acciones) {
            $this->assertNotEmpty($acciones, $clave);
            $clase = $rutas[$clave]->getControllerClass();
            $this->assertNotNull($clase, "{$clave} no apunta a un controlador (closure).");
            $archivo = (string) file_get_contents((new \ReflectionClass($clase))->getFileName());

            foreach ($acciones as $accion) {
                $this->assertArrayHasKey($accion, $catalogo, "{$clave}: la accion {$accion} no esta en config/bitacora.php.");
                if (in_array($accion, self::ACCIONES_DE_OPERACION, true)) {
                    // Las acciones de operacion (2026-12-22) las comprueba, con mas rigor, test_las_acciones_de_operacion_se_registran...
                    continue;
                }
                $this->assertStringContainsString('BitacoraService', $archivo, "{$clave}: {$clase} no usa BitacoraService.");
                $this->assertStringContainsString('->registrar(', $archivo, "{$clave}: {$clase} no llama a registrar().");
                $this->assertStringContainsString("'{$accion}'", $archivo, "{$clave}: {$clase} no menciona la accion {$accion}.");
            }
        }
    }

    public function test_las_excepciones_tienen_tipo_y_justificacion(): void
    {
        foreach (self::EXCEPCIONES as $clave => [$tipo, $justificacion]) {
            // "documento" ya no existe: guardar el usuario en el documento no exime de dejar fila en la bitacora.
            $this->assertContains($tipo, ['sin_efecto', 'pendiente'], "{$clave}: tipo invalido (el tipo 'documento' se retiro el 2026-12-22).");
            $this->assertGreaterThanOrEqual(40, mb_strlen($justificacion), "{$clave}: la justificacion es demasiado corta.");
        }
    }

    public function test_toda_ruta_que_mueve_dinero_o_inventario_esta_instrumentada_y_no_es_excepcion_ni_hueco(): void
    {
        $rutas = $this->rutasDelAlcance();
        $problemas = [];
        foreach (self::MUEVEN_DINERO_O_INVENTARIO as $clave => $esperadas) {
            if (! array_key_exists($clave, $rutas)) {
                $problemas[] = "{$clave}: la ruta ya no existe; ajustar MUEVEN_DINERO_O_INVENTARIO.";

                continue;
            }
            if (array_key_exists($clave, self::EXCEPCIONES)) {
                $problemas[] = "{$clave}: mueve dinero o inventario y figura como excepcion ({$this->tipoDeExcepcion($clave)}).";
            }
            $registradas = self::INSTRUMENTADAS[$clave] ?? [];
            foreach ($esperadas as $accion) {
                if (! in_array($accion, $registradas, true)) {
                    $problemas[] = "{$clave}: debe registrar {$accion} y no esta instrumentada con ella.";
                }
            }
        }

        $this->assertSame([], $problemas, "Rutas que mueven dinero o inventario sin su fila de bitacora:\n  ".implode("\n  ", $problemas));
    }

    public function test_ninguna_excepcion_ni_hueco_es_de_tipo_documento_ni_mueve_dinero(): void
    {
        $mueven = array_keys(self::MUEVEN_DINERO_O_INVENTARIO);
        $this->assertSame([], array_values(array_intersect($mueven, array_keys(self::EXCEPCIONES))));
        $this->assertSame([], array_keys(array_filter(self::EXCEPCIONES, fn ($e) => $e[0] === 'documento')), "El tipo 'documento' se retiro.");
    }

    public function test_ninguna_excepcion_llama_a_servicios_financieros(): void
    {
        $rutas = $this->rutasDelAlcance();
        $sospechosas = [];
        foreach (self::EXCEPCIONES as $clave => $_) {
            $this->assertArrayHasKey($clave, $rutas, "{$clave}: excepcion de una ruta que no existe.");
            $accion = $rutas[$clave]->getAction();
            $clase = $rutas[$clave]->getControllerClass();
            if ($clase === null) {
                $sospechosas[] = "{$clave}: es un closure; no se puede comprobar que no mueva dinero (moverlo a un controlador o instrumentarlo).";

                continue;
            }
            $metodo = str_contains((string) ($accion['uses'] ?? ''), '@') ? explode('@', $accion['uses'])[1] : '__invoke';
            $cuerpo = $this->cuerpoDelMetodo($clase, $metodo);
            if (preg_match(self::PATRON_SERVICIOS_FINANCIEROS, $cuerpo, $m)) {
                $sospechosas[] = "{$clave}: {$clase}::{$metodo} llama a '{$m[0]}' (mueve dinero o inventario: debe instrumentarse, no exceptuarse).";
            }
        }

        $this->assertSame([], $sospechosas, "Excepciones que parecen mover dinero o inventario:\n  ".implode("\n  ", $sospechosas));
    }

    public function test_las_acciones_de_operacion_se_registran_con_registrar_operacion_en_el_controlador_o_servicio_declarado(): void
    {
        $rutas = $this->rutasDelAlcance();
        $catalogo = config('bitacora.acciones');
        foreach (self::ACCIONES_DE_OPERACION as $accion) {
            $this->assertArrayHasKey($accion, $catalogo, "{$accion} no esta en config/bitacora.php.");
            $archivos = [];
            foreach (self::MUEVEN_DINERO_O_INVENTARIO as $clave => $acciones) {
                if (in_array($accion, $acciones, true) && isset($rutas[$clave]) && ($clase = $rutas[$clave]->getControllerClass())) {
                    $archivos[] = (new \ReflectionClass($clase))->getFileName();
                }
            }
            if (isset(self::REGISTRA_EN_SERVICIO[$accion])) {
                $archivos[] = base_path(self::REGISTRA_EN_SERVICIO[$accion]);
            }
            $this->assertNotEmpty($archivos, "{$accion}: ninguna ruta de MUEVEN_DINERO_O_INVENTARIO la usa.");

            $registrada = false;
            foreach ($archivos as $archivo) {
                // registrarOperacion('accion' o un auxiliar propio que lo envuelva (registrarOperacionVenta, ...Compra).
                $registrada = $registrada || preg_match("/->registrarOperacion\w*\(\s*'".preg_quote($accion, '/')."'/", (string) file_get_contents($archivo)) === 1;
            }
            $this->assertTrue($registrada, "{$accion}: no se encontro registrarOperacion('{$accion}', ...) en ".implode(', ', array_map('basename', $archivos)).'.');
        }
    }

    private function tipoDeExcepcion(string $clave): string
    {
        return self::EXCEPCIONES[$clave][0] ?? 'ninguno';
    }

    /** Codigo fuente de un metodo (de su linea de inicio a la de fin), para buscar llamadas directas. */
    private function cuerpoDelMetodo(string $clase, string $metodo): string
    {
        $reflejo = new \ReflectionMethod($clase, $metodo);
        $lineas = file($reflejo->getFileName());

        return implode('', array_slice($lineas, $reflejo->getStartLine() - 1, $reflejo->getEndLine() - $reflejo->getStartLine() + 1));
    }

    public function test_cada_accion_del_catalogo_tiene_una_prueba(): void
    {
        $archivos = [];
        foreach (['Feature', 'Unit'] as $carpeta) {
            $iterador = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(base_path('tests/'.$carpeta), \FilesystemIterator::SKIP_DOTS));
            foreach ($iterador as $archivo) {
                if ($archivo->getExtension() === 'php' && $archivo->getFilename() !== basename(__FILE__)) {
                    $archivos[$archivo->getPathname()] = (string) file_get_contents($archivo->getPathname());
                }
            }
        }

        $sinPrueba = [];
        foreach (array_keys(config('bitacora.acciones')) as $accion) {
            $cubierta = false;
            foreach ($archivos as $contenido) {
                if (preg_match("/['\"]".preg_quote($accion, '/')."['\"]/", $contenido)) {
                    $cubierta = true;
                    break;
                }
            }
            if (! $cubierta) {
                $sinPrueba[] = $accion;
            }
        }

        $this->assertSame([], $sinPrueba, "Acciones del catalogo que ninguna prueba menciona:\n  ".implode("\n  ", $sinPrueba));
    }

    public function test_los_huecos_pendientes_estan_a_la_vista(): void
    {
        $pendientes = array_keys(array_filter(self::EXCEPCIONES, fn ($e) => $e[0] === 'pendiente'));

        // Si esta cifra baja es porque se instrumento un hueco (bien: ajustar y quitarlo de EXCEPCIONES).
        // Si sube, alguien agrego un hueco nuevo: debe quedar documentado en docs/PLAN-ACTIVO.md.
        // Hoy son 3 y ninguno mueve dinero ni inventario: la politica de ensayo y las dos operaciones de estructuras salariales.
        $this->assertCount(3, $pendientes, "Huecos pendientes:\n  ".implode("\n  ", $pendientes));
    }
}
