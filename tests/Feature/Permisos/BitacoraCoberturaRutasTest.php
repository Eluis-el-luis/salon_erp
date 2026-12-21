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
 * Tipos de excepcion:
 *  - documento:  la operacion crea un documento/asiento inmutable que guarda al actor y se corrige solo con reversion.
 *  - sin_efecto: no persiste nada relevante o el controlador es un esqueleto vacio.
 *  - pendiente:  HUECO CONOCIDO. No deja rastro en la bitacora; se declara aqui para que sea visible y se cierre
 *                en un bloque posterior (ver docs/PLAN-ACTIVO.md, "Bitacora: huecos pendientes").
 *
 * Limite honesto de la comprobacion: verifica que la accion exista en el catalogo y que el archivo del controlador
 * la registre (literal de la accion + BitacoraService). Que la accion se ejecute con sus datos lo prueban las
 * pruebas por accion (ver test_cada_accion_del_catalogo_tiene_una_prueba).
 */
class BitacoraCoberturaRutasTest extends TestCase
{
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
        // caja y ventas (la venta en si es un documento; la bitacora cubre el descuento manual y la anulacion)
        'POST caja/abrir' => ['caja.abrir'],
        'POST caja/cerrar' => ['caja.cerrar'],
        'POST caja-chica/gasto' => ['caja_chica.gasto'],
        'POST ventas/{id}/anular' => ['venta.anular'],
        'POST sales' => ['descuento.manual'],
        'POST sales/bill-appointment/{appointment}' => ['descuento.manual'],
        'POST aprobaciones/venta/{id}/aprobar' => ['aprobacion.venta'],
        'POST aprobaciones/venta/{id}/rechazar' => ['aprobacion.venta'],
        'POST aprobaciones/compra/{id}/aprobar' => ['aprobacion.compra'],
        'POST aprobaciones/compra/{id}/rechazar' => ['aprobacion.compra'],
        // usuarios
        'POST empleados' => ['usuario.crear'],
        'PUT empleados/{id}' => ['usuario.editar'],
        'DELETE empleados/{id}' => ['usuario.baja'],
        'POST autorizaciones' => ['autorizadores.editar'],
    ];

    /** ruta => [tipo, justificacion]. */
    private const EXCEPCIONES = [
        // ---- contabilidad
        'POST periodos' => ['sin_efecto', 'Alta de un periodo vacio (nombre, fechas, estado abierto): no mueve saldos ni asientos y rechaza solapamientos. El cierre, que si es irreversible, esta instrumentado (periodo.cierre).'],
        'POST contabilidad/gasto' => ['documento', 'Genera un asiento contable con usuario_id y fecha; los asientos no se editan ni se borran, se corrigen con asiento.reversar (instrumentado).'],
        'POST contabilidad/politicas/ensayo/{target}/{action}' => ['pendiente', 'Solo opera en modo ensayo (el controlador exige la identidad SQL de ensayo, AC-04B2B1); sin bitacora. Se decide junto con el codigo de modo prueba (PLAN-ACTIVO, fase de entrega, punto 2).'],
        'POST catalogo' => ['pendiente', 'Alta de cuenta del catalogo contable sin bitacora. Los cambios del catalogo se instrumentan en la fase de catalogo (CLAUDE.md: no tocar codigos fuera de ella).'],
        'PUT catalogo/{id}' => ['pendiente', 'Edicion de cuenta del catalogo contable sin bitacora (ver POST catalogo).'],
        'DELETE catalogo/{id}' => ['pendiente', 'Baja de cuenta del catalogo contable sin bitacora (ver POST catalogo).'],
        'POST catalogo/importar' => ['pendiente', 'Importacion masiva del catalogo sin bitacora (ver POST catalogo).'],
        'POST retiros' => ['documento', 'El retiro del propietario guarda user_id y su asiento contra patrimonio 3.3; no se borra, se corrige con reversion.'],
        'POST bancos/{cuenta_bancaria}/conciliacion' => ['pendiente', 'La conciliacion se guarda solo con diferencia C$ 0.00, pero no deja en la bitacora quien la guardo ni cuando.'],
        'POST bancos/abono' => ['documento', 'Asiento CBA-* con usuario_id; los movimientos bancarios no se borran (REGLAS-FINANCIERAS 5.7).'],
        'POST bancos/cargo' => ['documento', 'Asiento CBA-* con usuario_id; los movimientos bancarios no se borran (REGLAS-FINANCIERAS 5.7).'],
        'POST bancos/depositar' => ['documento', 'Movimiento bancario y asiento con usuario_id; no se borra, se corrige con reversion.'],
        'POST bancos/transferir' => ['documento', 'Movimiento bancario y asiento con usuario_id (incluye la comision bancaria); no se borra, se corrige con reversion.'],
        'POST cuentas-por-pagar/abonar' => ['documento', 'El abono a proveedor se registra con el usuario que lo hizo (CuentaPorPagarController pasa auth()->id()) y su asiento; no se borra.'],
        // ---- inventario y catalogos operativos
        'POST inventario/comprar' => ['documento', 'La factura de compra (CompraService) guarda usuario_id y genera kardex, lotes, CxP y asiento; se corrige solo con compras/{id}/anular.'],
        'POST compras/{id}/anular' => ['documento', 'La anulacion exige motivo, queda en las notas de auditoria de la factura con el usuario (aprobada_por) y revierte sin borrar.'],
        'POST proveedores' => ['pendiente', 'Alta de proveedor (incluye condiciones de credito) sin bitacora.'],
        'PUT proveedores/{id}' => ['pendiente', 'Cambio de datos y condiciones de credito del proveedor sin bitacora.'],
        'DELETE proveedores/{id}' => ['pendiente', 'Baja de proveedor sin bitacora ni motivo registrado.'],
        'POST servicios/categorias' => ['sin_efecto', 'Alta de una etiqueta de agrupacion para reportes; sin precio, saldo ni inventario.'],
        'POST api/items' => ['sin_efecto', 'ArticuloController es un esqueleto vacio (ningun metodo hace nada); el catalogo real es /inventario.'],
        'PUT|PATCH api/items/{item}' => ['sin_efecto', 'ArticuloController es un esqueleto vacio (ningun metodo hace nada); el catalogo real es /inventario.'],
        'DELETE api/items/{item}' => ['sin_efecto', 'ArticuloController es un esqueleto vacio (ningun metodo hace nada); el catalogo real es /inventario.'],
        // ---- caja
        'POST adelantos' => ['documento', 'El movimiento CxC y su asiento (ContabilidadService::contabilizarAdelantoCXC) guardan usuario_id; no se borran.'],
        'DELETE adelantos/{id}' => ['pendiente', 'Revierte un movimiento CxC sin pedir motivo ni dejar rastro del actor en la bitacora.'],
        'POST mesa-cambio/operar' => ['documento', 'La operacion de divisas y su asiento guardan usuario_id; saldos por moneda y ubicacion bajo lockForUpdate; no se borra.'],
        'POST mesa-cambio/tasa-oficial' => ['pendiente', 'Cambia la tasa oficial sin dejar rastro del actor en la bitacora.'],
        'POST ventas/{id}/cobrar' => ['documento', 'El cobro entra al libro de pagos de la venta y genera su asiento con usuario_id; se corrige con venta.anular (instrumentado).'],
        // ---- nomina
        'POST nomina/previsualizar' => ['sin_efecto', 'Paso de vista previa del wizard: calcula y no persiste (el paso que escribe es procesar).'],
        'POST nomina/procesar' => ['documento', 'La corrida guarda creado_por y genera colillas y asiento NOM-*; no se borra, se corrige con anulacion (REV-NOM-*).'],
        'POST nomina/corrida/{id}/anular' => ['pendiente', 'Guarda motivo_anulacion y el asiento REV-NOM-*, pero no registra en la bitacora quien anulo; candidata a nomina.anular.'],
        'POST nomina/estructuras' => ['pendiente', 'Alta de estructura salarial (define como se calcula la nomina) sin bitacora.'],
        'POST nomina/estructuras/{id}/toggle' => ['pendiente', 'Activa o desactiva una estructura salarial sin bitacora.'],
        'POST rrhh/propinas' => ['pendiente', 'Registro de propinas (custodia 1.1.1.3 / 2.1.6) sin bitacora.'],
        // ---- usuarios
        'POST portal/perfil/password' => ['pendiente', 'La ruta apunta a PortalColaboradorController::updatePassword, que no existe (daria 500). Al implementarlo debe registrar el cambio de contrasena (sin guardarla).'],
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
            $this->assertStringContainsString('BitacoraService', $archivo, "{$clave}: {$clase} no usa BitacoraService.");
            $this->assertStringContainsString('->registrar(', $archivo, "{$clave}: {$clase} no llama a registrar().");

            foreach ($acciones as $accion) {
                $this->assertArrayHasKey($accion, $catalogo, "{$clave}: la accion {$accion} no esta en config/bitacora.php.");
                $this->assertStringContainsString("'{$accion}'", $archivo, "{$clave}: {$clase} no menciona la accion {$accion}.");
            }
        }
    }

    public function test_las_excepciones_tienen_tipo_y_justificacion(): void
    {
        foreach (self::EXCEPCIONES as $clave => [$tipo, $justificacion]) {
            $this->assertContains($tipo, ['documento', 'sin_efecto', 'pendiente'], "{$clave}: tipo invalido.");
            $this->assertGreaterThanOrEqual(40, mb_strlen($justificacion), "{$clave}: la justificacion es demasiado corta.");
        }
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
        $this->assertCount(16, $pendientes, "Huecos pendientes:\n  ".implode("\n  ", $pendientes));
    }
}
