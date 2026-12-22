<?php

namespace App\Http\Controllers;

use App\Services\BitacoraService;
use App\Traits\AutorizaPinSupervisor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use App\Models\Servicio;
use App\Models\ServicioCategoria;
use App\Models\ServicioVariante;
use App\Models\PlantillaImpuesto;

/**
 * FASE 1 ADMINISTRACIÓN: catálogo de servicios con inteligencia de precios.
 * Categorías para reportes, variantes de precio (Corto/Medio/Largo), buffer de
 * limpieza para la agenda, plantilla de impuestos y cálculo de costo dinámico
 * de insumos (marginado en la vista desde Servicio::costoInsumos()).
 */
class ServicioController extends Controller
{
    use AutorizaPinSupervisor;

    public function index()
    {
        $servicios = Servicio::with(['categoria', 'plantillaImpuesto', 'variantes', 'formulas.articulo'])
            ->orderBy('name', 'asc')
            ->get();

        $categorias = ServicioCategoria::orderBy('name', 'asc')->get();
        $plantillas = PlantillaImpuesto::orderBy('name', 'asc')->get();

        return view('services.index', compact('servicios', 'categorias', 'plantillas'));
    }

    public function store(Request $request)
    {
        $validator = Validator::make($request->all(), $this->reglas());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        DB::beginTransaction();

        try {
            $servicio = Servicio::create($this->datos($request));
            $this->guardarVariantes($servicio, $request->input('variantes'));

            // Fase D: el precio inicial (y el de sus variantes) queda en la bitácora; el motivo es opcional en el alta.
            app(BitacoraService::class)->registrar('servicio.precio', [
                'documento_tipo' => 'servicio',
                'documento_id' => $servicio->id,
                'motivo' => $request->input('motivo'),
                'antes' => null,
                'despues' => $this->preciosServicio($servicio) + ['name' => $servicio->name],
            ]);

            DB::commit();

            return response()->json(['message' => 'Servicio creado exitosamente'], 201);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json(['error' => 'Error al guardar el servicio. Contacte al administrador.'], 500);
        }
    }

    public function update(Request $request, $id)
    {
        $servicio = Servicio::findOrFail($id);

        $validator = Validator::make($request->all(), $this->reglas());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        DB::beginTransaction();

        try {
            $preciosAntes = $this->preciosServicio($servicio);
            $servicio->update($this->datos($request));
            $this->guardarVariantes($servicio, $request->input('variantes'));
            $preciosDespues = $this->preciosServicio($servicio);

            // Fase D: un cambio del precio base o de las variantes (precio, alta o baja) exige motivo.
            // Sin motivo se revierte todo y responde 422.
            if ($preciosAntes !== $preciosDespues) {
                app(BitacoraService::class)->registrar('servicio.precio', [
                    'documento_tipo' => 'servicio',
                    'documento_id' => $servicio->id,
                    'motivo' => $this->motivoDeCambio($request),
                    'antes' => $preciosAntes + ['name' => $servicio->name],
                    'despues' => $preciosDespues,
                ]);
            }

            DB::commit();

            return response()->json(['message' => 'Servicio actualizado correctamente']);
        } catch (ValidationException $e) {
            // /servicios no está en shouldRenderJsonWhen (bootstrap/app.php): se responde el 422 JSON a mano.
            DB::rollBack();

            return response()->json(['errors' => $e->errors()], 422);
        } catch (\Throwable $e) {
            DB::rollBack();
            report($e);

            return response()->json(['error' => 'Error al actualizar el servicio. Contacte al administrador.'], 500);
        }
    }

    /**
     * Baja de un servicio (lógica: las facturas viejas conservan su servicio). Fase D: motivo obligatorio y
     * rastro en la bitácora con la ficha antes de la baja. Exige además el PIN de un autorizador (Álvaro o su
     * delegado; también Álvaro teclea el suyo), igual que eliminar un producto: el servicio sale de la caja.
     */
    public function destroy(Request $request, $id)
    {
        $validator = Validator::make($request->all(), ['motivo' => 'required|string|min:5|max:255']);
        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Antes de abrir la transacción: un pin_fallido queda en la bitácora aunque la baja no ocurra. /servicios no
        // está en shouldRenderJsonWhen (bootstrap/app.php): el 422 del PIN se responde en JSON a mano.
        try {
            $autorizacion = $this->autorizarAccion($request, 'servicio.eliminar', ['documento_tipo' => 'servicio', 'documento_id' => (int) $id]);
        } catch (ValidationException $e) {
            return response()->json(['errors' => $e->errors()], 422);
        }

        DB::transaction(function () use ($id, $request, $autorizacion) {
            $servicio = Servicio::whereKey($id)->lockForUpdate()->firstOrFail();

            // Ya dado de baja: nada cambia, nada se registra.
            if (! $servicio->is_active) {
                return;
            }

            $ficha = ['name' => $servicio->name, 'price' => round((float) $servicio->price, 2), 'is_active' => true];
            $servicio->update(['is_active' => false]);

            app(BitacoraService::class)->registrar('servicio.eliminar', $autorizacion->paraBitacora() + [
                'documento_tipo' => 'servicio',
                'documento_id' => $servicio->id,
                'motivo' => $request->input('motivo'),
                'antes' => $ficha,
                'despues' => ['is_active' => false],
            ]);
        });

        return response()->json(['message' => 'Servicio dado de baja']);
    }

    /** Precio base y precio/nombre de cada variante (lo comparable de un cambio de precios). */
    private function preciosServicio(Servicio $servicio): array
    {
        $servicio->refresh();

        return [
            'price' => round((float) $servicio->price, 2),
            'variantes' => ServicioVariante::where('service_id', $servicio->id)->orderBy('id')->get()
                ->mapWithKeys(fn ($v) => [$v->id => ['name' => $v->name, 'price' => round((float) $v->price, 2)]])->all(),
        ];
    }

    private function motivoDeCambio(Request $request): string
    {
        $motivo = trim((string) $request->input('motivo'));
        $minimo = (int) config('bitacora.motivo_minimo', 5);
        if (mb_strlen($motivo) < $minimo) {
            throw ValidationException::withMessages([
                'motivo' => "Un cambio de precio exige el motivo (mínimo {$minimo} caracteres).",
            ]);
        }

        return $motivo;
    }

    /** Alta rápida de categorías desde el catálogo de servicios */
    public function storeCategoria(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'name' => 'required|string|max:120|unique:service_categories,name',
            'description' => 'nullable|string|max:255',
            'color' => 'nullable|string|max:20',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $categoria = ServicioCategoria::create([
            'name' => trim($request->name),
            'description' => $request->description,
            'color' => $request->color,
        ]);

        return response()->json(['message' => 'Categoría creada', 'categoria' => $categoria], 201);
    }

    private function reglas(): array
    {
        return [
            'name' => 'required|string|max:255',
            'price' => 'required|numeric|min:0',
            'duration' => 'required|integer|min:5', // Mínimo 5 minutos
            'description' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
            'motivo' => 'nullable|string|max:255', // Fase D: obligatorio solo si cambia un precio (se exige en update)
            'service_category_id' => 'nullable|integer|exists:service_categories,id',
            'tax_template_id' => 'nullable|integer|exists:tax_templates,id',
            'cleanup_minutes' => 'nullable|integer|min:0|max:480',
            // VARIANTES DE PRECIO: repeater del formulario
            'variantes' => 'nullable|array|max:20',
            'variantes.*.id' => 'nullable|integer',
            'variantes.*.name' => 'required_with:variantes|string|max:100',
            'variantes.*.price' => 'required_with:variantes|numeric|min:0',
            'variantes.*.duration' => 'nullable|integer|min:5|max:600',
            'variantes.*.is_active' => 'nullable|boolean',
        ];
    }

    private function datos(Request $request): array
    {
        $datos = $request->only([
            'name', 'price', 'duration', 'description', 'is_active',
            'service_category_id', 'tax_template_id',
        ]);

        $datos['cleanup_minutes'] = (int) $request->input('cleanup_minutes', 0);
        $datos['price'] = (float) $datos['price'];
        $datos['duration'] = (int) $datos['duration'];

        return $datos;
    }

    /**
     * Sincroniza el repeater de variantes: crea, actualiza y elimina las que
     * el administrador quitó del formulario. Las facturas históricas conservan
     * su precio (FK nullOnDelete en sale_details.service_variant_id).
     */
    private function guardarVariantes(Servicio $servicio, $variantes): void
    {
        if (!is_array($variantes)) {
            $variantes = [];
        }

        $idsConservar = [];

        foreach (array_values($variantes) as $index => $data) {
            if (empty($data['name']) || !isset($data['price']) || $data['price'] === '') {
                continue;
            }

            $payload = [
                'name' => trim($data['name']),
                'price' => (float) $data['price'],
                'duration' => isset($data['duration']) && (int) $data['duration'] > 0 ? (int) $data['duration'] : null,
                'is_active' => (bool) ($data['is_active'] ?? true),
                'sort_order' => $index,
            ];

            if (!empty($data['id'])) {
                $variante = ServicioVariante::where('service_id', $servicio->id)->find($data['id']);

                if ($variante) {
                    $variante->update($payload);
                    $idsConservar[] = $variante->id;
                    continue;
                }
            }

            $nueva = $servicio->variantes()->create($payload);
            $idsConservar[] = $nueva->id;
        }

        ServicioVariante::where('service_id', $servicio->id)
            ->whereNotIn('id', $idsConservar)
            ->delete();
    }
}
