<?php

namespace App\Http\Resources\Api;

use App\Models\Programming;
use App\Models\Schedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Zone;
use Carbon\CarbonInterface;

/** Piezas que se repiten en las respuestas de la API (zona, vehículo, turno, personal, fechas). */
final class ApiParts
{
    /** Instante en ISO 8601 con desfase de la zona horaria de la aplicación (America/Lima). */
    public static function instant(?CarbonInterface $at): ?string
    {
        return $at?->toIso8601String();
    }

    /** @return array{id: int, name: string, place: string|null} */
    public static function zone(Zone $zone): array
    {
        $place = collect([$zone->district?->name, $zone->province?->name])->filter()->implode(' · ');

        return ['id' => $zone->id, 'name' => $zone->name, 'place' => $place !== '' ? $place : null];
    }

    /** @return array{id: int, name: string, plate: string} */
    public static function vehicle(Vehicle $vehicle): array
    {
        return ['id' => $vehicle->id, 'name' => $vehicle->name, 'plate' => (string) $vehicle->plate];
    }

    /** @return array{id: int, name: string, start: string, end: string} */
    public static function schedule(Schedule $schedule): array
    {
        return [
            'id' => $schedule->id,
            'name' => $schedule->name,
            'start' => $schedule->time_start_short,
            'end' => $schedule->time_end_short,
        ];
    }

    /**
     * El personal de la programación (el conductor y luego los ayudantes). Con $presence cada uno trae su asistencia del día.
     *
     * @param  array<int, array{state: string, time: string|null}>|null  $presence
     * @return array<int, array<string, mixed>>
     */
    public static function crew(Programming $programming, ?int $viewerId, ?array $presence = null): array
    {
        return $programming->crew()->map(function (User $user) use ($programming, $viewerId, $presence) {
            $member = [
                'id' => $user->id,
                'name' => $user->full_name,
                'role' => $user->id === $programming->driver_id ? 'driver' : 'assistant',
                'you' => $user->id === $viewerId,
            ];

            if ($presence !== null) {
                $member['presence'] = [
                    'state' => $presence[$user->id]['state'] ?? 'none',
                    'time' => $presence[$user->id]['time'] ?? null,
                ];
            }

            return $member;
        })->all();
    }
}
