<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Api\V1\Concerns\RefusesRequests;
use App\Http\Controllers\Controller;
use App\Http\Middleware\EnsureUserIsStaff;
use App\Http\Resources\Api\ProgrammingResource;
use App\Http\Resources\Api\TourResource;
use App\Models\Programming;
use App\Models\Tour;
use App\Models\User;
use App\Support\Push\PushNotifier;
use App\Support\TourRules;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Programaciones del conductor y el inicio del recorrido (solo el conductor lo inicia). El ayudante consulta las suyas (en las que va
 * en la cuadrilla) con los mismos servicios, sin poder iniciarlas.
 */
class ProgrammingController extends Controller
{
    use RefusesRequests;

    /** Todo lo que necesita ProgrammingResource. */
    private const WITH = ['zone.district', 'zone.province', 'schedule', 'vehicle', 'driver', 'assistants', 'tour.pauses'];

    /** Lo mismo más el perímetro de la zona: solo la programación de hoy lo entrega (la app lo dibuja en el mapa del recorrido). */
    private const WITH_POLYGON = [...self::WITH, 'zone.coords'];

    /**
     * Las programaciones pendientes de la persona desde hoy en adelante (la de hoy incluida), de la más próxima a la más lejana: las
     * que maneja el conductor o en las que va de ayudante.
     */
    public function index(Request $request): JsonResponse
    {
        $today = now()->toDateString();

        $programmings = $this->ofStaff(Programming::query(), $request->user())
            ->scheduled()
            ->whereDate('date', '>=', $today)
            ->with(self::WITH)
            ->orderBy('date')->orderBy('schedule_id')->orderBy('id')
            ->get();

        return response()->json(['data' => $programmings->map(
            fn (Programming $programming) => $this->resource($programming, $today)->resolve($request),
        )->values()]);
    }

    /**
     * La programación con la que trabaja hoy: la del recorrido que sigue en curso (un turno de noche sigue después de la
     * medianoche) o, si no hay, la de la fecha de hoy. Sin ninguna, «data» es null.
     */
    public function today(Request $request): JsonResponse
    {
        $user = $request->user();

        $programming = $this->ofStaff(Tour::inProgress(), $user, 'programming')->latest('started_at')->first()?->programming()->with(self::WITH_POLYGON)->first()
            ?? $this->ofStaff(Programming::query(), $user)
                ->whereDate('date', now()->toDateString())
                ->with(self::WITH_POLYGON)
                // Si hubiera más de una, primero la que todavía no se finalizó.
                ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [Programming::FINISHED])
                ->orderBy('schedule_id')->orderBy('id')
                ->first();

        return response()->json([
            'data' => $programming ? $this->resource($programming, now()->toDateString(), polygon: true)->resolve($request) : null,
        ]);
    }

    /**
     * Inicia el recorrido. Solo el día programado y con todo el personal presente. Si ya estaba iniciado devuelve el mismo
     * (la app puede reintentar sin duplicarlo).
     */
    public function startTour(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $programming = Programming::query()->where('driver_id', $user->id)->with(self::WITH)->findOrFail($id);

        [$tour, $created] = DB::transaction(function () use ($user, $programming) {
            // Bloquea la fila para que dos solicitudes a la vez no creen dos recorridos.
            Programming::whereKey($programming->id)->lockForUpdate()->first();

            $existing = $programming->tour()->first();

            if ($existing && ! $existing->isFinished()) {
                return [$existing, false];
            }

            $state = TourRules::startState($programming, TourRules::presence($programming), $existing);
            $this->refuseIf(! $state['can_start'], (string) $state['blocked_reason']);

            $this->refuseIf(
                Tour::inProgress()->where('driver_id', $user->id)->exists(),
                'Ya tiene otro recorrido en curso. Finalícelo antes de iniciar uno nuevo.',
            );

            return [
                Tour::create(['programming_id' => $programming->id, 'driver_id' => $user->id, 'started_at' => now(), 'distance_m' => 0]),
                true,
            ];
        });

        // Los vecinos de la zona reciben «el camión salió» (después de responder y solo si Firebase está configurado).
        if ($created) {
            PushNotifier::tourStarted($tour);
        }

        return response()->json(['data' => (new TourResource($tour))->resolve($request)], $created ? 201 : 200);
    }

    /**
     * Limita a lo de la persona: lo que maneja el conductor o aquello en lo que va de ayudante. Sirve para las programaciones y, con
     * $through = «programming», para los recorridos (que cuelgan de la programación).
     */
    private function ofStaff(Builder $query, User $user, ?string $through = null): Builder
    {
        if (EnsureUserIsStaff::roleOf($user) === EnsureUserIsStaff::ASSISTANT) {
            return $query->whereHas(
                $through ? $through . '.assistants' : 'assistants',
                fn (Builder $assistants) => $assistants->where('users.id', $user->id),
            );
        }

        return $through
            ? $query->whereHas($through, fn (Builder $programming) => $programming->where('driver_id', $user->id))
            : $query->where('driver_id', $user->id);
    }

    /** La asistencia solo se consulta para la programación de hoy; en las demás todos figuran sin asistencia. */
    private function resource(Programming $programming, string $today, bool $polygon = false): ProgrammingResource
    {
        return new ProgrammingResource(
            $programming,
            $programming->date->toDateString() <= $today ? TourRules::presence($programming) : null,
            $polygon,
        );
    }
}
