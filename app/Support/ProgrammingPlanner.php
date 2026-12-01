<?php

namespace App\Support;

use App\Models\Contract;
use App\Models\Holiday;
use App\Models\Programming;
use App\Models\Schedule;
use App\Models\StaffGroup;
use App\Models\User;
use App\Models\UserType;
use App\Models\Vacation;
use App\Models\Vehicle;
use App\Models\Zone;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Arma y valida una programación («Validar disponibilidad»): saca los días que corresponden (según los días de la
 * semana, sin los feriados salvo que se pida lo contrario y sin los días en que la zona ya tiene programación en ese
 * turno) y revisa que cada persona y el vehículo estén libres esos días.
 *
 * Es el mismo cálculo para la programación individual, la masiva y la modificación de un día; guardar vuelve a
 * ejecutarlo, así que no depende de que el botón haya sido pulsado.
 *
 * Entrada de {@see self::evaluate()}: start_date, end_date (Y-m-d), days (ISO), zone_id, schedule_id, vehicle_id,
 * driver_id, assistants (ids) e include_holidays (qué feriados activos se programan: true = todos, una lista de fechas
 * Y-m-d = solo esos, y por defecto ninguno).
 */
class ProgrammingPlanner
{
    /** Máximo de días que puede abarcar un rango. */
    public const MAX_RANGE_DAYS = 366;

    /** Cuántas fechas se nombran en un aviso antes de decir «y N días más». */
    private const LISTED_DATES = 3;

    /**
     * Días ya planeados en esta misma operación (programación masiva) y que todavía no están guardados.
     *
     * @var array<int, array{date: string, zone_id: int, schedule_id: int, vehicle_id: int, people: array<int, int>}>
     */
    private array $pending = [];

    /** @var array<string, array<int, string>> */
    private array $names = [];

    /**
     * Revisa una programación. Cuando $skipTakenZoneDays es verdadero (alta individual y masiva), los días en que la zona ya
     * tiene programación en ese turno no son un error: se omiten con una advertencia, para no duplicarlos y poder completar
     * solo los días que faltan. En la modificación de un día sí es un error, porque ese día no se puede omitir.
     *
     * @param  array<string, mixed>  $input
     * @return array{dates: array<int, string>, skipped: array<string, string>, errors: array<int, string>, suggestions: array<int, string>, warnings: array<int, string>, duplicates: int, people: array<int, array<int, string>>}
     */
    public function evaluate(array $input, ?int $ignoreId = null, bool $skipTakenZoneDays = true): array
    {
        $days = array_map('intval', $input['days'] ?? []);
        $choice = $input['include_holidays'] ?? false;
        [$dates, $skipped, $included] = self::dates(
            $input['start_date'], $input['end_date'], $days,
            is_array($choice) ? array_map('strval', $choice) : (bool) $choice,
        );
        $warnings = [];

        // Los feriados que sí se programan (por la casilla o por haberlos elegido): solo se avisa de cuáles son.
        if ($included !== []) {
            $warnings[] = 'Se programan también ' . count($included) . (count($included) === 1 ? ' feriado: ' : ' feriados: ')
                . collect($included)->map(fn (string $name, string $date) => Carbon::parse($date)->format('d/m/Y') . " ({$name})")->implode(', ') . '.';
        }

        if ($dates === []) {
            return $this->result($dates, $skipped, [self::noDatesMessage($input['start_date'], $input['end_date'], $days, $skipped)], [], $warnings);
        }

        $zone = Zone::find($input['zone_id']);
        $duplicates = 0;

        if ($skipTakenZoneDays && ($taken = $this->zoneTakenDates($input, $dates, $ignoreId)) !== []) {
            $dates = array_values(array_diff($dates, $taken));
            $duplicates = count($taken);
            $where = "La zona «{$zone?->name}» ya tiene programación en el turno " . $this->name('schedule', (int) $input['schedule_id']);

            if ($dates === []) {
                return $this->result([], $skipped, ["No quedan días por programar: {$where} en todos los días elegidos (" . self::affects($taken) . ').'], [], $warnings, $duplicates);
            }

            $warnings[] = "{$where} (" . self::affects($taken) . '): esos días no se generan de nuevo.';
        }

        $errors = [];
        $vehicle = Vehicle::find($input['vehicle_id']);

        if (! $vehicle) {
            $errors[] = 'Indique el vehículo de la programación.';
        }

        if ($zone && ! $zone->status) {
            $errors[] = "La zona «{$zone->name}» está inactiva: no se puede programar.";
        }

        if ($vehicle && $vehicle->status !== Vehicle::STATUS_AVAILABLE) {
            $errors[] = "El vehículo {$vehicle->name} ({$vehicle->plate}) no está disponible: " . mb_strtolower($vehicle->status_label) . '.';
        }

        $driverId = (int) ($input['driver_id'] ?? 0) ?: null;
        $assistantIds = array_values(array_filter(array_map('intval', $input['assistants'] ?? [])));
        $ids = array_values(array_filter([$driverId, ...$assistantIds]));

        $errors = array_merge($errors, $this->crewErrors($driverId, $assistantIds, $ids, $vehicle));

        $people = User::with('usertype')->whereIn('id', $ids)->get()->keyBy('id');
        $peopleErrors = [];

        foreach ($this->roleErrors($driverId, $assistantIds, $people) as $problem) {
            if ($problem['id'] === null) {
                $errors[] = $problem['text'];
            } else {
                $peopleErrors[$problem['id']][] = $problem['text'];
                $errors[] = "{$people->get($problem['id'])->full_name}: {$problem['text']}";
            }
        }

        $availability = $this->availability($ids, $dates, $ignoreId);
        $affected = [];

        foreach ($ids as $id) {
            $messages = $this->availabilityErrors($people->get($id), $availability[$id] ?? []);

            if ($messages !== []) {
                $affected[] = $id;
                $peopleErrors[$id] = array_merge($peopleErrors[$id] ?? [], $messages);
                $errors = array_merge($errors, array_map(fn (string $message) => "{$people->get($id)->full_name}: {$message}", $messages));
            }
        }

        $errors = array_merge($errors, $this->resourceErrors($input, $dates, $zone, $vehicle, $ignoreId, checkZone: ! $skipTakenZoneDays));

        $suggestions = $affected === [] ? [] : $this->suggestions($affected, $driverId, $ids, $people, $dates, $ignoreId);

        $vehicleErrors = array_values(array_filter($errors, fn (string $error) => str_starts_with($error, 'El vehículo ') || str_starts_with($error, 'Indique el vehículo')));

        return $this->result($dates, $skipped, $errors, $suggestions, $warnings, $duplicates, $peopleErrors, $vehicleErrors);
    }

    /**
     * Días (de los indicados) en que la zona ya tiene programación en el mismo turno, guardada o reservada.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $dates
     * @return array<int, string>
     */
    private function zoneTakenDates(array $input, array $dates, ?int $ignoreId): array
    {
        $scheduleId = (int) $input['schedule_id'];

        $taken = Programming::query()
            ->whereDate('date', '>=', min($dates))->whereDate('date', '<=', max($dates))
            ->where('zone_id', $input['zone_id'])->where('schedule_id', $scheduleId)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get()->map(fn (Programming $row) => $row->date->toDateString())->all();

        foreach ($this->pending as $row) {
            if ($row['zone_id'] === (int) $input['zone_id'] && $row['schedule_id'] === $scheduleId) {
                $taken[] = $row['date'];
            }
        }

        $taken = array_values(array_intersect($dates, $taken));
        sort($taken);

        return $taken;
    }

    /**
     * Reserva en memoria los días de un plan sin errores, para que el siguiente grupo de una programación masiva
     * los vea como ocupados aunque todavía no se hayan guardado.
     *
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $dates
     */
    public function reserve(array $input, array $dates): void
    {
        $people = array_values(array_filter([(int) ($input['driver_id'] ?? 0), ...array_map('intval', $input['assistants'] ?? [])]));

        foreach ($dates as $date) {
            $this->pending[] = [
                'date' => $date, 'zone_id' => (int) $input['zone_id'], 'schedule_id' => (int) $input['schedule_id'],
                'vehicle_id' => (int) $input['vehicle_id'], 'people' => $people,
            ];
        }
    }

    /**
     * Los días del rango que corresponden a los días de la semana indicados. Los feriados activos que caen en esos días
     * no se programan, salvo los que se incluyan: $includeHolidays en verdadero los incluye todos y una lista de fechas
     * (Y-m-d) incluye solo esas.
     *
     * @param  array<int, int>  $days  días ISO (1 = lunes ... 7 = domingo)
     * @param  bool|array<int, string>  $includeHolidays
     * @return array{0: array<int, string>, 1: array<string, string>, 2: array<string, string>} fechas (Y-m-d), feriados omitidos
     *                                                                                          y feriados incluidos (fecha => descripción)
     */
    public static function dates(string $start, string $end, array $days, bool|array $includeHolidays = false): array
    {
        $from = Carbon::parse($start)->startOfDay();
        $to = Carbon::parse($end)->startOfDay();
        $holidays = Holiday::activeBetween($from, $to);

        $dates = [];
        $skipped = [];
        $included = [];

        for ($day = $from->copy(), $n = 0; $day->lte($to) && $n < self::MAX_RANGE_DAYS; $day->addDay(), $n++) {
            if (! in_array($day->dayOfWeekIso, $days, true)) {
                continue;
            }

            $key = $day->toDateString();

            if ($holidays->has($key)) {
                if (! (is_array($includeHolidays) ? in_array($key, $includeHolidays, true) : $includeHolidays)) {
                    $skipped[$key] = $holidays[$key]->description;

                    continue;
                }

                $included[$key] = $holidays[$key]->description;
            }

            $dates[] = $key;
        }

        return [$dates, $skipped, $included];
    }

    /** Cuántos días del rango no son de trabajo del grupo (su día de la semana no está entre los del grupo). */
    public static function uncoveredDays(string $start, string $end, array $days): int
    {
        $from = Carbon::parse($start)->startOfDay();
        $to = Carbon::parse($end)->startOfDay();
        $count = 0;

        for ($day = $from->copy(), $n = 0; $day->lte($to) && $n < self::MAX_RANGE_DAYS; $day->addDay(), $n++) {
            if (! in_array($day->dayOfWeekIso, $days, true)) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Un resultado con solo errores (no hay nada que programar o cambiar).
     *
     * @param  array<int, string>  $errors
     * @return array{dates: array<int, string>, skipped: array<string, string>, errors: array<int, string>, suggestions: array<int, string>, warnings: array<int, string>, duplicates: int, people: array<int, array<int, string>>}
     */
    public static function failure(array $errors): array
    {
        return ['dates' => [], 'skipped' => [], 'errors' => array_values($errors), 'suggestions' => [], 'warnings' => [], 'duplicates' => 0, 'people' => []];
    }

    /** @param  array<int, int>  $days */
    private static function noDatesMessage(string $start, string $end, array $days, array $skipped): string
    {
        $range = Carbon::parse($start)->format('d/m/Y') . ' y el ' . Carbon::parse($end)->format('d/m/Y');
        $weekdays = collect($days)->sort()->map(fn (int $day) => StaffGroup::DAYS[$day] ?? $day)->implode(', ');

        if ($skipped === []) {
            return "No hay ningún día de trabajo ({$weekdays}) entre el {$range}. Amplíe el rango o cambie los días.";
        }

        return "Todos los días de trabajo ({$weekdays}) entre el {$range} son feriados: "
            . collect($skipped)->map(fn (string $name, string $date) => Carbon::parse($date)->format('d/m/Y') . " {$name}")->implode(', ')
            . '. Los feriados activos no se programan.';
    }

    /** Puestos del vehículo: el conductor y los ayudantes que caben según su capacidad de ocupantes. */
    private function crewErrors(?int $driverId, array $assistantIds, array $ids, ?Vehicle $vehicle): array
    {
        $errors = [];

        if (! $driverId) {
            $errors[] = 'Indique el conductor de la programación.';
        }

        if (count($ids) !== count(array_unique($ids))) {
            $errors[] = 'Una misma persona no puede ocupar dos puestos de la programación.';
        }

        if ($vehicle) {
            $slots = max(0, $vehicle->occupant_capacity - 1);

            if (count($assistantIds) > $slots) {
                $errors[] = "El vehículo {$vehicle->name} admite {$vehicle->occupant_capacity} personas (1 conductor + {$slots} "
                    . ($slots === 1 ? 'ayudante' : 'ayudantes') . '): quite ayudantes o elija otro vehículo.';
            } elseif ($slots > 0 && $assistantIds === []) {
                $errors[] = 'Indique al menos un ayudante.';
            }
        }

        return $errors;
    }

    /**
     * Cada persona debe estar activa y ser del tipo que le toca (conductor o ayudante).
     *
     * @return array<int, array{id: int|null, text: string}> el problema y de quién es (null si no se sabe de quién)
     */
    private function roleErrors(?int $driverId, array $assistantIds, Collection $people): array
    {
        $errors = [];

        $roles = $driverId ? [$driverId => UserType::DRIVER] : [];

        foreach ($assistantIds as $id) {
            $roles[$id] ??= UserType::ASSISTANT;
        }

        foreach ($roles as $id => $role) {
            $person = $people->get($id);

            if (! $person || ! $person->isPersonnel()) {
                $errors[] = ['id' => null, 'text' => 'Una de las personas elegidas no existe en el personal.'];
            } elseif (! $person->status) {
                $errors[] = ['id' => $id, 'text' => 'Está inactivo en el personal y no se le puede asignar.'];
            } elseif ($person->usertype?->name !== $role) {
                $errors[] = ['id' => $id, 'text' => "Es {$person->usertype?->name} y aquí se necesita un {$role}."];
            }
        }

        return $errors;
    }

    /**
     * Qué pasa con cada persona en cada fecha: sin contrato vigente, de vacaciones aprobadas o ya programada.
     *
     * @param  array<int, int>  $ids
     * @param  array<int, string>  $dates
     * @return array<int, array{contract: array<int, string>, vacation: array<int, string>, busy: array<string, array<int, string>>}>
     */
    private function availability(array $ids, array $dates, ?int $ignoreId): array
    {
        if ($ids === [] || $dates === []) {
            return [];
        }

        $min = min($dates);
        $max = max($dates);

        $contracts = Contract::query()->where('is_active', true)->whereIn('user_id', $ids)
            ->whereDate('start_date', '<=', $max)
            ->where(fn ($q) => $q->whereNull('end_date')->orWhereDate('end_date', '>=', $min))
            ->get()->groupBy('user_id');

        $vacations = Vacation::query()->approved()->whereIn('user_id', $ids)
            ->whereDate('start_date', '<=', $max)->whereDate('end_date', '>=', $min)
            ->get()->groupBy('user_id');

        $scheduled = Programming::query()->with(['zone', 'schedule', 'driver', 'assistants'])
            ->whereDate('date', '>=', $min)->whereDate('date', '<=', $max)
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->where(fn ($q) => $q->whereIn('driver_id', $ids)->orWhereHas('assistants', fn ($a) => $a->whereIn('users.id', $ids)))
            ->get();

        $busy = [];

        foreach ($scheduled as $row) {
            $date = $row->date->toDateString();

            foreach ($row->crew()->pluck('id')->intersect($ids) as $userId) {
                $busy[$userId][$date][] = "{$row->zone->name} (turno {$row->schedule->name})";
            }
        }

        foreach ($this->pending as $row) {
            foreach (array_intersect($row['people'], $ids) as $userId) {
                $busy[$userId][$row['date']][] = "{$this->name('zone', $row['zone_id'])} (turno {$this->name('schedule', $row['schedule_id'])})";
            }
        }

        $result = [];

        foreach ($ids as $id) {
            $noContract = [];
            $onVacation = [];

            foreach ($dates as $date) {
                if (! $contracts->get($id, collect())->contains(fn (Contract $c) => $c->start_date->toDateString() <= $date
                    && ($c->end_date === null || $c->end_date->toDateString() >= $date))) {
                    $noContract[] = $date;
                } elseif ($vacations->get($id, collect())->contains(fn (Vacation $v) => $v->start_date->toDateString() <= $date
                    && $v->end_date->toDateString() >= $date)) {
                    $onVacation[] = $date;
                }
            }

            $result[$id] = [
                'contract' => $noContract,
                'vacation' => $onVacation,
                'busy' => collect($busy[$id] ?? [])->only($dates)->all(),
            ];
        }

        return $result;
    }

    /**
     * De estas personas, las que pueden salir en todas esas fechas: con contrato vigente, sin vacaciones aprobadas y sin otra programación
     * (guardada o reservada en este planificador).
     *
     * @param  array<int, int>  $ids
     * @param  array<int, string>  $dates
     * @return array<int, int>
     */
    public function freeIds(array $ids, array $dates, ?int $ignoreId = null): array
    {
        $status = $this->availability($ids, $dates, $ignoreId);

        return array_values(array_filter($ids, fn (int $id) => ($status[$id] ?? null) !== null
            && $status[$id]['contract'] === [] && $status[$id]['vacation'] === [] && $status[$id]['busy'] === []));
    }

    /**
     * Los problemas de una persona, sin su nombre (quien llama lo antepone donde hace falta).
     *
     * @param  array{contract: array<int, string>, vacation: array<int, string>, busy: array<string, array<int, string>>}  $status
     * @return array<int, string>
     */
    private function availabilityErrors(?User $person, array $status): array
    {
        if (! $person || $status === []) {
            return [];
        }

        $errors = [];

        if ($status['contract']) {
            $errors[] = 'Empleado no disponible por razones de contrato: no tiene un contrato vigente (' . self::affects($status['contract']) . ').';
        }

        if ($status['vacation']) {
            $errors[] = 'Tiene vacaciones aprobadas (' . self::affects($status['vacation']) . ').';
        }

        // Ya está en otra programación esos días (el mismo día no puede salir en dos recorridos).
        $byPlace = [];

        foreach ($status['busy'] as $date => $places) {
            foreach ($places as $place) {
                $byPlace[$place][] = $date;
            }
        }

        foreach ($byPlace as $place => $dates) {
            $errors[] = "Ya está programado en {$place} (" . self::affects($dates) . ').';
        }

        return $errors;
    }

    /**
     * El vehículo no puede estar en dos recorridos del mismo turno. La zona tampoco puede tener dos programaciones por
     * turno, pero eso solo es un error al modificar un día ($checkZone); al programar un rango esos días se omiten.
     */
    private function resourceErrors(array $input, array $dates, ?Zone $zone, ?Vehicle $vehicle, ?int $ignoreId, bool $checkZone): array
    {
        $scheduleId = (int) $input['schedule_id'];
        $vehicleDates = [];
        $zoneDates = [];

        $rows = Programming::query()->with('zone')
            ->whereDate('date', '>=', min($dates))->whereDate('date', '<=', max($dates))
            ->where('schedule_id', $scheduleId)
            ->where(fn ($q) => $q->where('vehicle_id', $input['vehicle_id'])->orWhere('zone_id', $input['zone_id']))
            ->when($ignoreId, fn ($q) => $q->whereKeyNot($ignoreId))
            ->get();

        foreach ($rows as $row) {
            $date = $row->date->toDateString();

            if (! in_array($date, $dates, true)) {
                continue;
            }

            if ((int) $row->vehicle_id === (int) $input['vehicle_id']) {
                $vehicleDates[$row->zone->name][] = $date;
            }

            if ((int) $row->zone_id === (int) $input['zone_id']) {
                $zoneDates[] = $date;
            }
        }

        foreach ($this->pending as $row) {
            if (! in_array($row['date'], $dates, true) || $row['schedule_id'] !== $scheduleId) {
                continue;
            }

            if ($row['vehicle_id'] === (int) $input['vehicle_id']) {
                $vehicleDates[$this->name('zone', $row['zone_id'])][] = $row['date'];
            }

            if ($row['zone_id'] === (int) $input['zone_id']) {
                $zoneDates[] = $row['date'];
            }
        }

        $errors = [];

        foreach ($vehicleDates as $zoneName => $affected) {
            $errors[] = "El vehículo {$vehicle?->name} ({$vehicle?->plate}) ya está asignado a la zona «{$zoneName}» en ese turno (" . self::affects($affected) . ').';
        }

        if ($checkZone && $zoneDates !== []) {
            $errors[] = "La zona «{$zone?->name}» ya tiene una programación en ese turno (" . self::affects($zoneDates) . ').';
        }

        return $errors;
    }

    /**
     * Para cada persona con problemas, otra persona del mismo tipo que esté libre en todas las fechas.
     *
     * @param  array<int, int>  $affected
     * @param  array<int, int>  $ids
     * @param  array<int, string>  $dates
     * @return array<int, string>
     */
    private function suggestions(array $affected, ?int $driverId, array $ids, Collection $people, array $dates, ?int $ignoreId): array
    {
        $suggestions = [];
        $taken = $ids;

        foreach ([UserType::DRIVER, UserType::ASSISTANT] as $role) {
            $needing = array_filter($affected, fn (int $id) => ($id === $driverId ? UserType::DRIVER : UserType::ASSISTANT) === $role);

            if ($needing === []) {
                continue;
            }

            $candidates = User::query()->personnel()->active()
                ->whereHas('usertype', fn ($q) => $q->where('name', $role))
                ->whereNotIn('id', $ids)
                ->orderBy('lastname')->orderBy('name')->limit(200)->get();

            $status = $this->availability($candidates->pluck('id')->all(), $dates, $ignoreId);

            foreach ($needing as $id) {
                $name = $people->get($id)?->full_name ?? 'la persona';

                $replacement = $candidates->first(fn (User $candidate) => ! in_array($candidate->id, $taken, true)
                    && ($status[$candidate->id] ?? null) !== null
                    && $status[$candidate->id]['contract'] === [] && $status[$candidate->id]['vacation'] === [] && $status[$candidate->id]['busy'] === []);

                if ($replacement) {
                    $taken[] = $replacement->id;
                    $suggestions[] = "Reemplazar a {$name} con {$replacement->full_name}";
                } else {
                    $suggestions[] = "No hay otro " . mb_strtolower($role) . " disponible en esas fechas para reemplazar a {$name}";
                }
            }
        }

        return $suggestions;
    }

    /** «afecta 01/04/2026, 03/04/2026, 05/04/2026 y 4 días más» */
    public static function affects(array $dates): string
    {
        $dates = array_values(array_unique($dates));
        sort($dates);

        $shown = array_map(fn (string $date) => Carbon::parse($date)->format('d/m/Y'), array_slice($dates, 0, self::LISTED_DATES));
        $rest = count($dates) - self::LISTED_DATES;

        return 'afecta ' . implode(', ', $shown) . ($rest > 0 ? " y {$rest} " . ($rest === 1 ? 'día' : 'días') . ' más' : '');
    }

    /**
     * «people» dice, por persona (id), qué problemas tiene ella en particular: la pantalla los muestra bajo cada selector.
     *
     * @param  array<int, array<int, string>>  $people
     * @return array{dates: array<int, string>, skipped: array<string, string>, errors: array<int, string>, suggestions: array<int, string>, warnings: array<int, string>, duplicates: int, people: array<int, array<int, string>>}
     */
    private function result(array $dates, array $skipped, array $errors, array $suggestions = [], array $warnings = [], int $duplicates = 0, array $people = [], array $vehicle = []): array
    {
        return [
            'dates' => $dates, 'skipped' => $skipped, 'errors' => array_values(array_unique($errors)),
            'suggestions' => $suggestions, 'warnings' => $warnings, 'duplicates' => $duplicates, 'people' => $people,
            'vehicle' => array_values(array_unique($vehicle)),
        ];
    }

    /** Nombre de una zona o de un turno (se consulta una sola vez). */
    private function name(string $kind, int $id): string
    {
        $this->names[$kind] ??= match ($kind) {
            'zone' => Zone::pluck('name', 'id')->all(),
            default => Schedule::pluck('name', 'id')->all(),
        };

        return $this->names[$kind][$id] ?? '—';
    }
}
