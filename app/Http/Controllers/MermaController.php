<?php

namespace App\Http\Controllers;

use App\Exceptions\ContabilidadException;
use App\Models\Articulo;
use App\Models\Merma;
use App\Services\BitacoraService;
use App\Services\ContabilidadService;
use App\Services\InventarioService;
use App\Support\Cuentas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class MermaController extends Controller
{
    public function index()
    {
        $mermas = Merma::with('articulo', 'usuario')->orderBy('fecha', 'desc')->get();
        $articulos = Articulo::where('type', '!=', 'servicio')->orderBy('producto', 'asc')->get();

        return view('inventory.mermas', compact('mermas', 'articulos'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'item_id' => 'required|exists:items,id',
            'fecha' => 'required|date',
            'tipo' => 'required|in:unidad,volumen',
            'cantidad' => 'required|numeric|min:0.01',
            'motivo' => 'required|string|min:5|max:255',
        ]);

        $nivelInicial = DB::transactionLevel();
        DB::beginTransaction();

        try {
            (new InventarioService)->bloquearUsuarios([auth()->id()]);
            $articulo = (new InventarioService)->bloquearArticulos([$validated['item_id']])->get($validated['item_id']);
            if (! $articulo) {
                throw new ContabilidadException('El artículo ya no está disponible.');
            }
            if(app(\App\Services\InventarioFraccionableService::class)->exige($articulo)) {
                \App\Support\InventoryDecimal::scaled($validated['cantidad'],$validated['tipo']==='unidad'?0:2,$validated['tipo']==='unidad'?99999999:9999999999);
            }
            $cantidad = $validated['cantidad'];
            $antes = ['existencia_actual' => (float) $articulo->existencia_actual, 'current_volume' => (float) $articulo->current_volume];

            // La merma se registra PRIMERO (para trazabilidad en el kárdex);
            // el descuento físico, lotes FIFO y valor al costo real los resuelve
            // el InventarioService (misma ruta que ventas y reversiones).
            $merma = Merma::create([
                'item_id' => $articulo->id,
                'fecha' => $validated['fecha'],
                'tipo' => $validated['tipo'],
                'cantidad' => $cantidad,
                'valor' => 0,
                'motivo' => $validated['motivo'],
                'user_id' => auth()->id(),
            ]);

            $inventario = new InventarioService;
            $valor = $inventario->registrarMerma($articulo, $validated['tipo'], $cantidad, $merma->id);

            $merma->update(['valor' => round($valor, 2)]);

            $codigoInventario = ($validated['tipo'] === 'volumen' || $articulo->is_fractionable || $articulo->type !== 'producto_venta')
                ? Cuentas::codigo('inventario_insumos')
                : Cuentas::codigo('inventario_mercaderia');

            $contabilidad = new ContabilidadService;
            if(\App\Services\CapturaConsumoService::activa())$codigoInventario=$contabilidad->codigoInventarioArticulo($articulo);
            $contabilidad->contabilizarMerma($merma->fresh(), $codigoInventario);

            $articulo->refresh();
            app(BitacoraService::class)->registrar('inventario.merma', [
                'documento_tipo' => 'merma',
                'documento_id' => $merma->id,
                'motivo' => $validated['motivo'],
                'antes' => $antes + ['item_id' => $articulo->id, 'producto' => $articulo->producto],
                'despues' => [
                    'existencia_actual' => (float) $articulo->existencia_actual,
                    'current_volume' => (float) $articulo->current_volume,
                    'tipo' => $validated['tipo'],
                    'cantidad' => (float) $cantidad,
                    'valor' => round($valor, 2),
                ],
            ]);

            DB::commit();

            return back()->with('success', 'Merma registrada y contabilizada correctamente.');
        } catch (ContabilidadException $e) {
            DB::rollBack($nivelInicial);

            return back()->withErrors(['error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            // Incluye niveles internos que un Error contable haya dejado abiertos.
            DB::rollBack($nivelInicial);
            Log::error('Error al registrar merma de inventario', [
                'exception' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
                'request' => \App\Support\LogSeguro::peticion($request),
            ]);

            return back()->withErrors(['error' => 'Error al registrar la merma. Contacte al administrador.']);
        }
    }
}
