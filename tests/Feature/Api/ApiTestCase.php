<?php

namespace Tests\Feature\Api;

use App\Models\Programming;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use Tests\Feature\Admin\ProgrammingTestCase;

/**
 * Base de las pruebas de la API de la app móvil. Reutiliza los datos de ejemplo de la programación (turno, zona, vehículo,
 * personal con contrato y grupo) pero NO usa la sesión del administrador: la API se llama con el token del conductor.
 *
 * El «hoy» de estas pruebas es el lunes 1 de marzo de 2027 a las 06:00 (hora de Lima).
 */
abstract class ApiTestCase extends ProgrammingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->signOut();
        $this->travelTo(Carbon::parse(self::MONDAY . ' 06:00', 'America/Lima'));
    }

    /** Las siguientes llamadas las hace este conductor (sin pasar por el ingreso). */
    protected function asDriver(User $driver): static
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($driver, ['driver']);

        return $this;
    }

    /**
     * Una programación con su personal (el conductor y un ayudante) para la fecha indicada (hoy por defecto).
     *
     * @return array{0: Programming, 1: User}  la programación y su conductor
     */
    protected function scheduledFor(string $date = self::MONDAY, array $groupOverrides = []): array
    {
        $group = $this->group($groupOverrides);

        return [$this->programming($group, $date), $group->driver];
    }

    /** Un recorrido ya guardado de la programación (en curso si no se indica «finished_at»). */
    protected function tourOf(Programming $programming, array $overrides = []): Tour
    {
        return Tour::create(array_merge([
            'programming_id' => $programming->id,
            'driver_id' => $programming->driver_id,
            'started_at' => $programming->date->copy()->setTimeFromTimeString('06:10'),
        ], $overrides));
    }

    /** Lo mismo, pero finalizado (y la programación también). */
    protected function finishedTourOf(Programming $programming, array $overrides = []): Tour
    {
        $programming->update(['status' => Programming::FINISHED, 'finished_at' => $programming->date->copy()->setTimeFromTimeString('14:00')]);

        return $this->tourOf($programming, array_merge([
            'finished_at' => $programming->date->copy()->setTimeFromTimeString('14:00'),
            'observation' => 'Sin incidencias.',
            'distance_m' => 1200,
        ], $overrides));
    }

    protected function startUrl(Programming $programming): string
    {
        return "/api/v1/programmings/{$programming->id}/tour/start";
    }
}
