<?php

namespace App\Http\Controllers;

use App\Models\AccionAutorizador;
use App\Models\Usuario;
use App\Services\BitacoraService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Autorizadores por acción (D8). Solo `alvaro` (ruta role:alvaro): elige a quién delega el PIN
 * de cada acción. Álvaro siempre autoriza todo y no se puede quitar. Cada cambio queda en la
 * bitácora con la lista antes y después.
 */
class AutorizacionController extends Controller
{
    public function index()
    {
        $acciones = collect(config('bitacora.pin'))->map(function ($politica, $clave) {
            return [
                'clave' => $clave,
                'etiqueta' => config('bitacora.acciones')[$clave]['etiqueta'] ?? $clave,
                'propio' => $politica['propio'],
                'exento_alvaro' => $politica['exento_alvaro'],
            ];
        })->values();

        $delegados = AccionAutorizador::all()->groupBy('accion')->map(fn ($f) => $f->pluck('user_id')->all());
        $candidatos = $this->candidatos()->get(['id', 'name', 'role']);

        return view('autorizaciones.index', compact('acciones', 'delegados', 'candidatos'));
    }

    public function update(Request $request)
    {
        $datos = $request->validate([
            'accion' => ['required', 'string', Rule::in(array_keys(config('bitacora.pin')))],
            'usuarios' => 'nullable|array',
            'usuarios.*' => 'integer|distinct',
        ]);
        $accion = $datos['accion'];
        $pedidos = array_map('intval', $datos['usuarios'] ?? []);

        $validos = $this->candidatos()->whereIn('id', $pedidos)->pluck('id')->all();
        if (count($validos) !== count($pedidos)) {
            throw ValidationException::withMessages([
                'usuarios' => 'Solo pueden ser autorizadores usuarios activos, con PIN de seguridad y que no sean Álvaro (Álvaro siempre autoriza).',
            ]);
        }

        DB::transaction(function () use ($accion, $validos) {
            $antes = AccionAutorizador::where('accion', $accion)->lockForUpdate()->pluck('user_id')->map(fn ($i) => (int) $i)->sort()->values()->all();
            $despues = collect($validos)->sort()->values()->all();
            if ($antes === $despues) {
                return;
            }

            AccionAutorizador::where('accion', $accion)->whereNotIn('user_id', $despues)->delete();
            foreach (array_diff($despues, $antes) as $userId) {
                AccionAutorizador::create(['accion' => $accion, 'user_id' => $userId, 'creado_por' => auth()->id()]);
            }

            app(BitacoraService::class)->registrar('autorizadores.editar', [
                'modo' => 'sin_pin_propietario',
                'documento_tipo' => 'accion',
                'antes' => ['accion' => $accion, 'autorizadores' => $this->nombres($antes)],
                'despues' => ['accion' => $accion, 'autorizadores' => $this->nombres($despues)],
            ]);
        });

        return back()->with('success', 'Autorizadores de la acción actualizados.');
    }

    /** Usuarios que pueden recibir una delegación: activos, con PIN y que no sean supervisores por rol. */
    private function candidatos()
    {
        return Usuario::query()
            ->where('is_active', true)
            ->whereNotNull('pin_seguridad')
            ->whereNotIn('role', config('salon.seguridad.roles_supervisor', ['alvaro']))
            ->orderBy('name');
    }

    /** @param  list<int>  $ids */
    private function nombres(array $ids): array
    {
        return Usuario::whereIn('id', $ids)->orderBy('id')->get(['id', 'name'])
            ->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->all();
    }
}
