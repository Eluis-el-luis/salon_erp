<?php

namespace App\Services;

use App\Exceptions\ContabilidadException;
use App\Models\{Cita, Servicio, Usuario, Venta};
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Mutex por estilista, compartido por agenda y transiciones de ventas. */
class AgendaService
{
    private const OCUPAN = ['pendiente', 'completada'];

    public function reservar(array $data): Cita
    {
        // Solo escrituras locales: es seguro reintentar un deadlock, sin efectos externos.
        return DB::transaction(function () use ($data) {
            $ids = $this->ids($data['stylists']);
            $this->bloquearEstilistas($ids);
            $servicio = Servicio::findOrFail($data['service_id']);
            $duracion = $this->duracion($servicio->getRawOriginal('duration'));
            $inicio = $this->inicio($data['appointment_date']);
            $this->sinConflictos($ids, $inicio, $duracion);
            $cita = Cita::create([
                'client_id' => $data['client_id'], 'service_id' => $servicio->id,
                'appointment_date' => $inicio->format('Y-m-d H:i:s'),
                'duration_minutes' => $duracion, 'notes' => $data['notes'] ?? null,
                'status' => 'pendiente',
            ]);
            $cita->estilistas()->sync($ids);
            return $cita->refresh();
        }, 3);
    }

    public function paraEditar(int $id): array
    {
        return DB::transaction(function () use ($id) {
            $cita = $this->bloquearCitas([$id])->get($id);
            $comercial = $cita->status === 'pendiente' && !$this->ejecucionBloqueada($id) && !$this->ventaVigente($id);
            return [
                'appointment' => [
                    'id' => $cita->id, 'client_id' => $cita->client_id, 'service_id' => $cita->service_id,
                    'appointment_date' => $cita->appointment_date, 'duration_minutes' => $cita->duration_minutes,
                    'stylists' => $cita->estilistas->modelKeys(), 'notes' => $cita->notes, 'status' => $cita->status,
                ],
                'edit_token' => $this->versionEdicion($cita), 'can_edit_commercial' => $comercial,
                // Solo etiquetas del catálogo ya visible en agenda, sin datos de venta o RRHH.
                'choices' => [
                    'clients' => [['id' => $cita->client_id, 'label' => $cita->cliente?->name ?? 'Cliente #'.$cita->client_id]],
                    'services' => [['id' => $cita->service_id, 'label' => $cita->servicio?->name ?? 'Servicio #'.$cita->service_id]],
                    'stylists' => $cita->estilistas->map(fn($u) => ['id' => $u->id, 'label' => $u->name])->all(),
                ],
            ];
        }, 3);
    }

    public function editar(int $id, array $data): Cita
    {
        return DB::transaction(function () use ($id, $data) {
            $adicionales = array_key_exists('stylists', $data) ? $this->ids($data['stylists']) : [];
            $cita = $this->bloquearCitas([$id], $adicionales)->get($id);
            if (!hash_equals($this->versionEdicion($cita), $data['edit_token'])) {
                throw ValidationException::withMessages(['edit_conflict' => 'La cita cambió desde que abrió el formulario. Vuelva a abrir Editar.'])->status(409);
            }
            $anteriores = $this->ids($cita->estilistas->modelKeys(), false);
            $nuevos = array_key_exists('stylists', $data) ? $adicionales : $anteriores;
            $cliente = (int)($data['client_id'] ?? $cita->client_id);
            $servicio = (int)($data['service_id'] ?? $cita->service_id);
            $inicio = $this->inicio($data['appointment_date'] ?? $cita->appointment_date);
            $fecha = $inicio->format('Y-m-d H:i:s');
            $cambioServicio = $servicio !== (int)$cita->service_id;
            $comercial = $cliente !== (int)$cita->client_id || $cambioServicio
                || $fecha !== $cita->appointment_date || $nuevos !== $anteriores;
            if ($comercial && ($cita->status !== 'pendiente' || $this->ejecucionBloqueada($id) || $this->ventaVigente($id))) {
                throw ValidationException::withMessages(['editing' => 'Esta cita solo permite editar notas. No se modificaron sus datos comerciales.']);
            }
            $updates = [];
            if ($comercial) {
                $duracion = $cambioServicio
                    ? $this->duracion(Servicio::findOrFail($servicio)->getRawOriginal('duration'))
                    : $this->duracion($cita->getRawOriginal('duration_minutes'));
                $this->sinConflictos($this->ids($nuevos), $inicio, $duracion, $id);
                $updates = ['client_id' => $cliente, 'service_id' => $servicio,
                    'appointment_date' => $fecha, 'duration_minutes' => $duracion];
            }
            if (array_key_exists('notes', $data)) $updates['notes'] = $data['notes'];
            if ($updates) $cita->update($updates); // Nunca status ni duración enviada por cliente.
            if ($nuevos !== $anteriores) $cita->estilistas()->sync($nuevos);
            return $cita->refresh();
        }, 3);
    }

    public function cambiarEstado(int $id, string $estado): Cita
    {
        if (!in_array($estado, ['pendiente', 'completada', 'cancelada', 'no_asistio'], true)) {
            throw ValidationException::withMessages(['status' => 'Estado de cita no válido.']);
        }
        return DB::transaction(function () use ($id, $estado) {
            $cita = $this->bloquearCitas([$id])->get($id);
            if ($estado !== 'completada' && $this->ejecucionBloqueada($id)) throw ValidationException::withMessages([
                'execution' => 'La ejecución fue constatada y anulada sin restitución. Conserva su ocupación histórica; solo permite editar notas.',
            ]);
            if (in_array($estado, ['cancelada', 'no_asistio'], true)) {
                // Lectura actual. Ventas adquiere antes los mismos mutex y la cita.
                if ($this->ventaVigente($id)) throw ValidationException::withMessages([
                    'financial_link' => 'La cita tiene una venta vigente o pendiente; no puede liberar su horario desde agenda.',
                ]);
            }
            if (in_array($estado, self::OCUPAN, true) && !in_array($cita->status, self::OCUPAN, true)) {
                $ids = $this->ids($cita->estilistas->modelKeys());
                $this->sinConflictos($ids, CarbonImmutable::parse($cita->appointment_date, config('app.timezone')),
                    $this->duracion($cita->getRawOriginal('duration_minutes')), $cita->id);
            }
            $estadoAntes = $cita->status;
            $cita->update(['status' => $estado]);
            // D3: cada cambio de estado (cancelar, reactivar, completar) queda en la bitácora, dentro de la transacción.
            if ($estadoAntes !== $estado) {
                app(BitacoraService::class)->registrar('cita.estado', [
                    'documento_tipo' => 'cita',
                    'documento_id' => $cita->id,
                    'antes' => ['status' => $estadoAntes],
                    'despues' => ['status' => $estado],
                ]);
            }
            return $cita;
        }, 3);
    }

    /** Requiere una transacción exterior; orden: usuarios -> citas -> ventas. */
    public function bloquearCitas(array $ids, array $estilistasNuevos = []): Collection
    {
        if (DB::transactionLevel() === 0) throw new \LogicException('Agenda requiere una transacción activa.');
        $ids = $this->ids($ids, false);
        if (!$ids) return collect();
        // Esta lectura solo descubre mutex; NO decide estado, asignación o conflictos.
        $antes = $this->ids(DB::table('appointment_user')->whereIn('appointment_id', $ids)->pluck('user_id')->all(), false);
        $bloqueados = $this->ids(array_merge($antes, $estilistasNuevos), false);
        if ($bloqueados) $this->bloquearEstilistas($bloqueados);
        $citas = Cita::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
        if ($citas->count() !== count($ids)) throw ValidationException::withMessages(['appointment_id' => 'La cita ya no existe.']);
        $pivot = DB::table('appointment_user')->whereIn('appointment_id', $ids)->orderBy('id')->lockForUpdate()->get();
        $actuales = $this->ids($pivot->pluck('user_id')->all(), false);
        if (array_diff($actuales, $bloqueados)) throw ValidationException::withMessages([
            'edit_conflict' => 'La asignación cambió. Vuelva a consultar la agenda.'
        ])->status(409);
        foreach ($citas as $cita) {
            // Evitar una carga de relación por snapshot anterior de REPEATABLE READ.
            $asignados = $pivot->where('appointment_id', $cita->id)->pluck('user_id')->all();
            $cita->setRelation('estilistas', Usuario::whereIn('id', $asignados)->orderBy('id')->lockForUpdate()->get());
        }
        return $citas;
    }

    private function versionEdicion(Cita $cita): string
    {
        return hash('sha256', json_encode([
            (int)$cita->client_id, (int)$cita->service_id, $cita->appointment_date,
            (int)$cita->duration_minutes, $cita->status, $cita->notes,
            $this->ids($cita->estilistas->modelKeys(), false), $cita->getRawOriginal('updated_at'),
        ], JSON_THROW_ON_ERROR));
    }

    private function ventaVigente(int $id): bool
    {
        return Venta::where('appointment_id', $id)->where('status', '<>', Venta::ESTADO_ANULADA)
            ->orderBy('id')->lockForUpdate()->first(['id']) !== null;
    }

    private function inicio(string $value): CarbonImmutable
    {
        return CarbonImmutable::parse($value, config('app.timezone'))->setTimezone(config('app.timezone'));
    }

    public function validarParaFacturar(array $ids, ?int $ventaActual = null): Collection
    {
        try {
            $citas = $this->bloquearCitas($ids);
        } catch (ValidationException $error) {
            throw new ContabilidadException($error->validator->errors()->first());
        }
        foreach ($citas as $cita) {
            $this->exigirEjecucionFacturable((int)$cita->id, $ventaActual);
            if (!in_array($cita->status, self::OCUPAN, true)) throw new ContabilidadException(
                'La cita #'.$cita->id.' está cancelada o marcada no_asistio. Reactívela primero desde agenda validando disponibilidad.'
            );
        }
        return $citas;
    }

    public function completarDesdeVenta(array $ids, ?int $ventaActual = null): void
    {
        foreach ($this->validarParaFacturar($ids, $ventaActual) as $cita) {
            if ($cita->status !== 'completada') $cita->update(['status' => 'completada']);
        }
    }

    /** También protege nuevas cotizaciones sin imponerles estados de facturación. */
    public function validarVinculosDocumentales(array $ids): void
    {
        foreach ($this->bloquearCitas($ids) as $cita) $this->exigirEjecucionFacturable((int)$cita->id);
    }

    private function exigirEjecucionFacturable(int $id, ?int $ventaActual = null): void
    {
        if ($this->ejecucionBloqueada($id)) throw new ContabilidadException('Esta ejecución ya fue prestada y su venta anulada sin restitución. No admite otra facturación ordinaria ni un segundo consumo.');
        // El vínculo comercial existe también en legacy; no depende de activar inventario V2.
        if (Venta::where('appointment_id',$id)->whereIn('status',Venta::ESTADOS_DEVENGADOS)
            ->when($ventaActual !== null, fn ($q) => $q->where('id','<>',$ventaActual))->orderBy('id')->lockForUpdate()->first(['id'])) {
            throw new ContabilidadException('Esta ejecución ya tiene una venta aplicada. No admite otro documento ni un segundo consumo.');
        }
    }

    private function ejecucionBloqueada(int $id): bool
    {
        if (!CapturaConsumoService::activa()) return false; // Columna no desplegada en desarrollo.
        $sales = Venta::where('appointment_id',$id)->where('status',Venta::ESTADO_ANULADA)->orderBy('id')->lockForUpdate()->get();
        foreach ($sales as $sale) {
            $e = $sale->annulment_evidence;
            if ($e === null) continue; // No clasificar historia previa.
            if (($e['version']??null)===1 && ($e['effects_applied']??null)===false) continue;
            if (($e['version']??null)!==1 || !isset($e['appointment_execution'])) throw new ContabilidadException('Evidencia histórica de ejecución incompleta; requiere conciliación.');
            $x = $e['appointment_execution'];
            if (($x['version']??null)!==1 || (int)($x['appointment_id']??0)!==$id || empty($x['reference']) || empty($x['verifier_id']) || empty($x['recorded_at'])) throw new ContabilidadException('Constatación de ejecución incompatible.');
            if ($e['inventory_intent']==='sin_restitucion' && $x['declaration']==='prestada') return true;
        }
        return false;
    }

    /** Aprobación/anulación: descubrir vínculo, mutex, cita y finalmente venta actual. */
    public function bloquearVenta(int $id, bool $paraFacturar): Venta
    {
        $anterior = Venta::findOrFail($id);
        if (PrestacionCompartidaService::nueva($anterior)) {
            app(PrestacionCompartidaService::class)->exigirAplicacion();
            // También las ventas sin cita necesitan el mismo orden usuarios -> venta.
            // Evita invertirlo al aprobar/anular frente a un reenvío de creación.
            $participants = \App\Models\ServiceParticipation::where('sale_id', $id)->pluck('user_id')->all();
            app(PrestacionCompartidaService::class)->bloquearContexto(['cart' => $anterior->appointment_id ? [['appointment_id' => $anterior->appointment_id]] : [],
                'users' => array_merge($participants, [(int)$anterior->cashier_id]), 'draft_id' => null]);
        }
        $ids = $anterior->appointment_id ? [(int)$anterior->appointment_id] : [];
        if ($paraFacturar) $this->validarParaFacturar($ids, $id);
        else $this->bloquearCitas($ids);
        $venta = Venta::lockForUpdate()->findOrFail($id);
        if ($venta->appointment_id !== $anterior->appointment_id) throw new ContabilidadException('El vínculo de la cita cambió. Vuelva a consultar la venta.');
        return $venta;
    }

    public function restaurarTrasAnulacion(int $id, ?array $evidence = null): void
    {
        $cita = $this->bloquearCitas([$id])->get($id);
        if (($evidence['inventory_intent']??null)==='sin_restitucion' && ($evidence['appointment_execution']['declaration']??null)==='prestada') {
            $cita->update(['status'=>'completada']);
            return;
        }
        // Conserva la regla existente de refacturación: ambos estados ocupan igual.
        if ($cita->status === 'completada') $cita->update(['status' => 'pendiente']);
    }

    private function bloquearEstilistas(array $ids): void
    {
        $usuarios = Usuario::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
        if ($usuarios->count() !== count($ids)) throw ValidationException::withMessages(['stylists' => 'Uno de los estilistas ya no existe.']);
    }

    private function ids(array $ids, bool $required = true): array
    {
        foreach ($ids as $id) if (filter_var($id, FILTER_VALIDATE_INT) === false || (int)$id <= 0) throw ValidationException::withMessages(['stylists' => 'Identificador de cita o estilista no válido.']);
        $ids = array_values(array_unique(array_map('intval', $ids))); sort($ids, SORT_NUMERIC);
        if ($required && !$ids) throw ValidationException::withMessages(['stylists' => 'Seleccione al menos un estilista.']);
        return $ids;
    }

    private function duracion(mixed $value): int
    {
        if (filter_var($value, FILTER_VALIDATE_INT) === false || (int)$value <= 0) throw ValidationException::withMessages(['duration_minutes' => 'El servicio debe tener una duración positiva en minutos.']);
        return (int)$value;
    }

    private function sinConflictos(array $ids, CarbonImmutable $inicio, int $duracion, ?int $excluir = null): void
    {
        $fin = $inicio->addMinutes($duracion);
        if ($inicio->year < 1000 || $fin->year > 9999) throw ValidationException::withMessages(['appointment_date' => 'El intervalo está fuera del rango permitido.']);
        // JOIN + lectura bloqueante: datos actuales, incluso si ya existía un snapshot.
        $conflicto = DB::table('appointments as a')->join('appointment_user as p', 'p.appointment_id', '=', 'a.id')
            ->whereIn('p.user_id', $ids)->whereIn('a.status', self::OCUPAN)
            ->when($excluir, fn($q) => $q->where('a.id', '<>', $excluir))
            ->where('a.appointment_date', '<', $fin->format('Y-m-d H:i:s'))
            ->whereRaw('DATE_ADD(a.appointment_date, INTERVAL a.duration_minutes MINUTE) > ?', [$inicio->format('Y-m-d H:i:s')])
            ->orderBy('a.id')->lockForUpdate()->first(['a.id']);
        if ($conflicto) throw ValidationException::withMessages(['availability' => 'Uno de los estilistas ya tiene otra cita en ese horario. Seleccione otro horario o estilista.']);
    }
}
