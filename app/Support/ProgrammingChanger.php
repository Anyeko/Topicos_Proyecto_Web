<?php

namespace App\Support;

use App\Models\ChangeBatch;
use App\Models\ChangeReason;
use App\Models\Programming;
use App\Models\ProgrammingChange;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Support\Push\PushNotifier;
use Illuminate\Support\Facades\DB;

/**
 * Cambia el turno, el vehículo o el personal de una programación, y deshace esos cambios. Lo usan la modificación de un día,
 * el reemplazo de personal del dashboard, el cambio masivo y la eliminación de un cambio.
 *
 * Siempre se arma cómo quedaría la programación y se valida con {@see ProgrammingPlanner} (el mismo cálculo que la
 * programación individual y la masiva: contrato, vacaciones, que la persona no salga en otro recorrido, vehículo libre y con
 * cabida, turno de la zona). Cada cambio se guarda como un registro propio del historial, con el valor anterior y el nuevo
 * (con sus ids, para poder revertirlo) y su motivo.
 */
class ProgrammingChanger
{
    /** Motivo por el que no se toca una programación cuyo recorrido ya inició el conductor desde la app. */
    public const TOUR_STARTED = 'El conductor ya inició el recorrido de esta programación: ya no se puede modificar.';

    private readonly ProgrammingPlanner $planner;

    /** @var array<int, ChangeReason|null> */
    private array $reasons = [];

    public function __construct(?ProgrammingPlanner $planner = null)
    {
        $this->planner = $planner ?? new ProgrammingPlanner;
    }

    /**
     * Arma cómo quedaría una programación con los cambios pedidos y la evalúa (ignorando la propia fila). Cada cambio es
     * {type: schedule|vehicle|staff, new_id, old_id (la persona que se reemplaza), reason_id, description}; al guardar
     * (requireReasons) cada uno debe traer su motivo, ya sea uno predefinido o un texto.
     *
     * @return array{input: array<string, mixed>, items: array<int, array<string, mixed>>, result: array<string, mixed>}
     */
    public function build(Programming $programming, mixed $changes, bool $requireReasons): array
    {
        $programming->loadMissing(['schedule', 'vehicle', 'driver', 'assistants']);

        // Con el recorrido iniciado desde la app, el conductor y su vehículo ya están en la calle: no se reprograma.
        if ($programming->tour()->exists()) {
            return ['input' => [], 'items' => [], 'result' => ProgrammingPlanner::failure([self::TOUR_STARTED])];
        }

        if (! is_array($changes) || $changes === []) {
            return ['input' => [], 'items' => [], 'result' => ProgrammingPlanner::failure(['Agregue al menos un cambio.'])];
        }

        $scheduleId = $programming->schedule_id;
        $vehicleId = $programming->vehicle_id;
        $driverId = (int) $programming->driver_id;
        $assistantIds = $programming->assistants->pluck('id')->map(fn ($id) => (int) $id)->all();

        $items = [];
        $errors = [];
        $seen = [];

        foreach (array_values($changes) as $position => $change) {
            $n = $position + 1;
            $change = is_array($change) ? $change : [];
            $type = $change['type'] ?? null;
            $newId = (int) ($change['new_id'] ?? 0);
            $reasonId = (int) ($change['reason_id'] ?? 0) ?: null;
            $description = trim((string) ($change['description'] ?? ''));
            $reason = $reasonId ? $this->reason($reasonId) : null;
            $key = $type === 'staff' ? 'staff:' . (int) ($change['old_id'] ?? 0) : $type;

            if (isset($seen[$key])) {
                $errors[] = "Cambio {$n}: ya hay otro cambio igual en la lista (quite uno).";

                continue;
            }
            $seen[$key] = true;

            if ($reasonId && ! $reason) {
                $errors[] = "Cambio {$n}: el motivo elegido no existe.";
            } elseif ($requireReasons && ! $reason && $description === '') {
                $errors[] = "Cambio {$n}: indique el motivo del cambio (elija uno predefinido o escríbalo).";
            }

            if (mb_strlen($description) > 500) {
                $errors[] = "Cambio {$n}: el motivo no puede pasar de 500 caracteres.";
            }

            $item = fn (string $kind, string $from, string $to, int $fromId, int $toId) => [
                'type' => $kind,
                'label' => ProgrammingChange::TYPES[$kind],
                'from' => $from,
                'to' => $to,
                'from_id' => $fromId,
                'to_id' => $toId,
                'reason_id' => $reason?->id,
                'reason' => $reason?->name,
                'description' => $description === '' ? null : $description,
            ];

            switch ($type) {
                case 'schedule':
                    $new = Schedule::find($newId);

                    if (! $new) {
                        $errors[] = "Cambio {$n}: elija el nuevo turno.";
                    } elseif ($new->id === $programming->schedule_id) {
                        $errors[] = "Cambio {$n}: el nuevo turno es el mismo que el actual.";
                    } else {
                        $items[] = $item(ProgrammingChange::TYPE_SCHEDULE, $programming->schedule->label, $new->label, $programming->schedule_id, $new->id);
                        $scheduleId = $new->id;
                    }
                    break;

                case 'vehicle':
                    $new = Vehicle::find($newId);

                    if (! $new) {
                        $errors[] = "Cambio {$n}: elija el nuevo vehículo.";
                    } elseif ($new->id === $programming->vehicle_id) {
                        $errors[] = "Cambio {$n}: el nuevo vehículo es el mismo que el actual.";
                    } else {
                        $items[] = $item(ProgrammingChange::TYPE_VEHICLE, self::vehicleLabel($programming->vehicle), self::vehicleLabel($new), $programming->vehicle_id, $new->id);
                        $vehicleId = $new->id;
                    }
                    break;

                case 'staff':
                    $oldId = (int) ($change['old_id'] ?? 0);
                    $old = $programming->crew()->firstWhere('id', $oldId);
                    $new = User::find($newId);

                    if (! $old) {
                        $errors[] = "Cambio {$n}: la persona que se reemplaza no está en esta programación.";
                    } elseif (! $new) {
                        $errors[] = "Cambio {$n}: elija a la persona nueva.";
                    } elseif ($new->id === $old->id) {
                        $errors[] = "Cambio {$n}: la persona nueva es la misma que la actual.";
                    } elseif ($oldId === (int) $programming->driver_id) {
                        $items[] = $item(ProgrammingChange::TYPE_DRIVER, $old->full_name, $new->full_name, $old->id, $new->id);
                        $driverId = $new->id;
                    } else {
                        $items[] = $item(ProgrammingChange::TYPE_ASSISTANT, $old->full_name, $new->full_name, $old->id, $new->id);
                        $assistantIds[array_search($oldId, $assistantIds, true)] = $new->id;
                    }
                    break;

                default:
                    $errors[] = "Cambio {$n}: tipo de cambio desconocido.";
            }
        }

        if ($errors !== []) {
            return ['input' => [], 'items' => [], 'result' => ProgrammingPlanner::failure($errors)];
        }

        $input = $this->input($programming, $scheduleId, $vehicleId, $driverId, $assistantIds);

        return [
            'input' => $input,
            'items' => $items,
            'result' => $this->planner->evaluate($input, $programming->id, skipTakenZoneDays: false),
        ];
    }

    /**
     * Un mismo cambio de un valor por otro (lo que hace el cambio masivo con cada programación): $type es schedule, vehicle,
     * driver o assistant; $oldId es lo que se reemplaza (el turno, el vehículo o la persona) y $newId por lo que se cambia.
     *
     * @return array{input: array<string, mixed>, items: array<int, array<string, mixed>>, result: array<string, mixed>}
     */
    public function swap(Programming $programming, string $type, int $oldId, int $newId, ?int $reasonId, ?string $description): array
    {
        $change = in_array($type, ['schedule', 'vehicle'], true)
            ? ['type' => $type, 'new_id' => $newId]
            : ['type' => 'staff', 'old_id' => $oldId, 'new_id' => $newId];

        return $this->build($programming, [$change + ['reason_id' => $reasonId, 'description' => $description]], requireReasons: false);
    }

    /**
     * Guarda lo armado por {@see self::build()}: actualiza la programación (queda «reprogramada») y anota cada cambio como un
     * registro del historial. Quien llama debe haber comprobado que no hay errores.
     *
     * @param  array{input: array<string, mixed>, items: array<int, array<string, mixed>>}  $built
     */
    public function apply(Programming $programming, array $built, string $origin = ProgrammingChange::INDIVIDUAL, ?ChangeBatch $batch = null): void
    {
        $input = $built['input'];

        $programming->update([
            'schedule_id' => $input['schedule_id'],
            'vehicle_id' => $input['vehicle_id'],
            'driver_id' => $input['driver_id'],
            'status' => Programming::RESCHEDULED,
        ]);
        $programming->syncAssistants($input['assistants']);

        foreach ($built['items'] as $item) {
            $programming->logChange(ProgrammingChange::UPDATED, [$item], $origin, $batch?->id);
        }

        // Si cambió el TURNO, los vecinos de la zona reciben un aviso (uno solo aunque el cambio masivo toque muchas programaciones).
        if (collect($built['items'])->contains(fn (array $item) => ($item['type'] ?? null) === ProgrammingChange::TYPE_SCHEDULE)) {
            PushNotifier::scheduleChanged($programming);
        }
    }

    /**
     * Elimina un cambio devolviendo la programación a su valor anterior. Solo se puede si la programación todavía tiene el valor
     * que ese cambio puso (si después se cambió otra vez, hay que revertir primero lo más reciente), no está finalizada y el
     * valor anterior sigue siendo válido (contrato, vacaciones, vehículo libre...). Si era el último cambio, la programación
     * vuelve a «programado». Deja un movimiento «cambio revertido» en su historial.
     *
     * @return array{ok: bool, errors: array<int, string>}
     */
    public function revert(ProgrammingChange $change): array
    {
        $item = $change->item;
        $fromId = (int) ($item['from_id'] ?? 0);
        $toId = (int) ($item['to_id'] ?? 0);
        $type = $item['type'] ?? null;

        if ($change->action !== ProgrammingChange::UPDATED || ! isset(ProgrammingChange::TYPES[$type])) {
            return $this->refused('Solo se pueden eliminar cambios de turno, vehículo o personal.');
        }

        if (! $fromId || ! $toId) {
            return $this->refused('Este cambio se registró antes de que se pudieran revertir y ya no se puede eliminar. Si hace falta, corríjalo con «Modificar» en Programación.');
        }

        $programming = $change->programming()->with(['schedule', 'vehicle', 'driver', 'assistants'])->first();

        if (! $programming) {
            return $this->refused('La programación de este cambio ya no existe.');
        }

        if ($programming->isFinished()) {
            return $this->refused('La programación ya está finalizada: sus cambios ya no se pueden revertir.');
        }

        if ($programming->tour()->exists()) {
            return $this->refused(self::TOUR_STARTED);
        }

        $scheduleId = $programming->schedule_id;
        $vehicleId = $programming->vehicle_id;
        $driverId = (int) $programming->driver_id;
        $assistantIds = $programming->assistants->pluck('id')->map(fn ($id) => (int) $id)->all();
        $later = 'Revierta primero los cambios más recientes de esa programación.';

        switch ($type) {
            case ProgrammingChange::TYPE_SCHEDULE:
                if ($programming->schedule_id !== $toId) {
                    return $this->refused("La programación ya no tiene el turno que puso este cambio (ahora es {$programming->schedule->label}). {$later}");
                }
                if (! Schedule::whereKey($fromId)->exists()) {
                    return $this->refused('El turno anterior ya no existe.');
                }
                $scheduleId = $fromId;
                break;

            case ProgrammingChange::TYPE_VEHICLE:
                if ($programming->vehicle_id !== $toId) {
                    return $this->refused('La programación ya no tiene el vehículo que puso este cambio (ahora es ' . self::vehicleLabel($programming->vehicle) . "). {$later}");
                }
                if (! Vehicle::whereKey($fromId)->exists()) {
                    return $this->refused('El vehículo anterior ya no existe.');
                }
                $vehicleId = $fromId;
                break;

            case ProgrammingChange::TYPE_DRIVER:
                if ($driverId !== $toId) {
                    return $this->refused("{$item['to']} ya no es el conductor de esta programación (ahora es {$programming->driver->full_name}). {$later}");
                }
                if (! User::whereKey($fromId)->exists()) {
                    return $this->refused('El conductor anterior ya no existe en el personal.');
                }
                $driverId = $fromId;
                break;

            default: // ayudante
                if (! in_array($toId, $assistantIds, true)) {
                    return $this->refused("{$item['to']} ya no es ayudante de esta programación. {$later}");
                }
                if (! User::whereKey($fromId)->exists()) {
                    return $this->refused('El ayudante anterior ya no existe en el personal.');
                }
                $assistantIds[array_search($toId, $assistantIds, true)] = $fromId;
        }

        $input = $this->input($programming, $scheduleId, $vehicleId, $driverId, $assistantIds);
        $result = $this->planner->evaluate($input, $programming->id, skipTakenZoneDays: false);

        if ($result['errors'] !== []) {
            return ['ok' => false, 'errors' => array_merge(['No se puede volver al valor anterior:'], $result['errors'])];
        }

        DB::transaction(function () use ($change, $programming, $input, $item) {
            $change->delete();

            $stillChanged = $programming->changes()->where('action', ProgrammingChange::UPDATED)->exists();

            $programming->update([
                'schedule_id' => $input['schedule_id'],
                'vehicle_id' => $input['vehicle_id'],
                'driver_id' => $input['driver_id'],
                'status' => $stillChanged ? Programming::RESCHEDULED : Programming::SCHEDULED,
            ]);
            $programming->syncAssistants($input['assistants']);

            // Queda constancia de que el cambio se deshizo: lo que era el valor nuevo vuelve a ser el anterior.
            $programming->logChange(ProgrammingChange::REVERTED, [[
                'type' => $item['type'],
                'label' => $item['label'] ?? ProgrammingChange::TYPES[$item['type']],
                'from' => $item['to'],
                'to' => $item['from'],
                'from_id' => $item['to_id'],
                'to_id' => $item['from_id'],
                'reason_id' => null,
                'reason' => null,
                'description' => 'Se eliminó el cambio #' . $change->id . ($item['reason'] ?? null ? ' (' . $item['reason'] . ')' : ''),
            ]], $change->origin);
        });

        return ['ok' => true, 'errors' => []];
    }

    /** «Compactadora 01 (ABC-123)». */
    public static function vehicleLabel(Vehicle $vehicle): string
    {
        return "{$vehicle->name} ({$vehicle->plate})";
    }

    /**
     * La entrada del planificador para un solo día: el día no cambia, solo el turno, el vehículo o el personal.
     *
     * @param  array<int, int>  $assistantIds
     * @return array<string, mixed>
     */
    private function input(Programming $programming, int $scheduleId, int $vehicleId, int $driverId, array $assistantIds): array
    {
        $date = $programming->date->toDateString();

        return [
            'start_date' => $date,
            'end_date' => $date,
            'days' => [$programming->date->dayOfWeekIso],
            'zone_id' => $programming->zone_id,
            'schedule_id' => $scheduleId,
            'vehicle_id' => $vehicleId,
            'driver_id' => $driverId,
            'assistants' => $assistantIds,
            'include_holidays' => true,
        ];
    }

    private function reason(int $id): ?ChangeReason
    {
        return array_key_exists($id, $this->reasons) ? $this->reasons[$id] : ($this->reasons[$id] = ChangeReason::find($id));
    }

    /** @return array{ok: bool, errors: array<int, string>} */
    private function refused(string $message): array
    {
        return ['ok' => false, 'errors' => [$message]];
    }
}
