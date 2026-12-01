<?php

namespace App\Support;

use App\Models\CitizenComment;
use App\Models\Contract;
use App\Models\Incident;
use App\Models\Programming;
use App\Models\Tour;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Lo que muestra la pantalla de inicio del panel: cómo va el día de un vistazo. Cada cuenta ve solo lo que puede abrir (los mismos permisos
 * que el menú): los indicadores del día, qué hace cada zona hoy, lo que necesita atención y unos pocos accesos rápidos. Todo sale de
 * unas pocas consultas, sin tocar la ruta de los recorridos.
 *
 * Estados de una programación de hoy: «finished» (finalizada), «paused» (recorrido en pausa), «running» (en ruta), «late» (su turno ya
 * empezó y el recorrido no inicia) y «pending» (todavía no es su hora).
 */
final class HomeSummary
{
    /** Minutos en pausa a partir de los cuales un recorrido merece atención. */
    public const LONG_PAUSE_MINUTES = 30;

    /** Días de anticipación para avisar que un contrato está por vencer. */
    public const CONTRACT_DAYS = 15;

    /** Zonas que se muestran en «Hoy en las zonas» (el resto está en el dashboard). */
    public const TODAY_LIMIT = 10;

    public function __construct(private readonly User $user, private readonly Carbon $now)
    {
    }

    public static function for(User $user, ?Carbon $now = null): self
    {
        return new self($user, $now ?? now());
    }

    /** @return array{kpis: array, today: array, attention: array, actions: array, counts: array, has_access: bool} */
    public function toArray(): array
    {
        $rows = $this->canSeeToday() ? $this->todayRows() : collect();
        $counts = [
            'programmings' => $rows->count(),
            'finished' => $rows->where('state', 'finished')->count(),
            'running' => $rows->whereIn('state', ['running', 'paused'])->count(),
            'paused' => $rows->where('state', 'paused')->count(),
            'late' => $rows->where('state', 'late')->count(),
        ];

        return [
            'kpis' => $this->kpis($counts),
            'today' => $rows->take(self::TODAY_LIMIT)->values()->all(),
            'today_total' => $rows->count(),
            'attention' => $this->attention($rows),
            'actions' => $this->actions(),
            'counts' => $counts,
            // Una cuenta sin ningún permiso (todavía sin perfil) solo ve el aviso de que pida uno.
            'has_access' => $this->user->permissionKeys() !== [],
        ];
    }

    private function canSeeToday(): bool
    {
        return $this->user->can('dashboard.view') || $this->user->can('scheduling.view');
    }

    /** Dónde se abre el detalle del día según lo que la cuenta puede ver. */
    private function todayRoute(): ?string
    {
        return match (true) {
            $this->user->can('dashboard.view') => 'admin.dashboard',
            $this->user->can('scheduling.view') => 'admin.programmings.index',
            default => null,
        };
    }

    /** @return Collection<int, array<string, mixed>> */
    private function todayRows(): Collection
    {
        $nowTime = $this->now->format('H:i:s');

        return Programming::query()
            ->with(['zone', 'schedule', 'vehicle', 'driver', 'tour.pauses'])
            ->whereDate('date', $this->now->toDateString())
            ->get()
            ->sortBy([
                fn (Programming $a, Programming $b) => strcmp($a->schedule->time_start, $b->schedule->time_start),
                fn (Programming $a, Programming $b) => strcmp($a->zone->name, $b->zone->name),
            ])
            ->map(function (Programming $programming) use ($nowTime) {
                $tour = $programming->tour;

                $state = match (true) {
                    $programming->isFinished() => 'finished',
                    $tour !== null && $tour->isFinished() => 'finished',
                    $tour !== null && $tour->isPaused() => 'paused',
                    $tour !== null => 'running',
                    $programming->schedule->time_start <= $nowTime => 'late',
                    default => 'pending',
                };

                return [
                    'id' => $programming->id,
                    'tour_id' => $tour?->id,
                    'zone' => $programming->zone->name,
                    'schedule' => $programming->schedule->name . ' · ' . $programming->schedule->time_start_short,
                    'vehicle' => $programming->vehicle->plate,
                    'driver' => $programming->driver?->full_name,
                    'state' => $state,
                    'state_label' => self::STATE_LABELS[$state],
                    'paused_minutes' => $state === 'paused' ? (int) $tour->openPause()->started_at->diffInMinutes($this->now) : null,
                ];
            })->values();
    }

    public const STATE_LABELS = [
        'finished' => 'Finalizado', 'paused' => 'En pausa', 'running' => 'En ruta', 'late' => 'Sin iniciar', 'pending' => 'Programado',
    ];

    /** @return array<int, array{key: string, label: string, value: int, sub: ?string, icon: string, tone: string, route: string}> */
    private function kpis(array $counts): array
    {
        $kpis = [];
        $todayRoute = $this->todayRoute();

        if ($todayRoute !== null) {
            $kpis[] = [
                'key' => 'today', 'label' => 'Programaciones de hoy', 'value' => $counts['programmings'],
                'sub' => $counts['finished'] . ' finalizada' . ($counts['finished'] === 1 ? '' : 's'),
                'icon' => 'bi-calendar-check', 'tone' => 'brand', 'route' => $todayRoute,
            ];
            $kpis[] = [
                'key' => 'late', 'label' => 'Sin iniciar', 'value' => $counts['late'],
                'sub' => $counts['late'] === 0 ? 'Todo en horario' : 'Su turno ya empezó',
                'icon' => 'bi-hourglass-split', 'tone' => $counts['late'] > 0 ? 'warn' : 'ok', 'route' => $todayRoute,
            ];
        }

        if ($this->user->can('tours.view')) {
            $kpis[] = [
                'key' => 'running', 'label' => 'En ruta ahora', 'value' => Tour::inProgress()->count(),
                'sub' => $counts['paused'] > 0 ? $counts['paused'] . ' en pausa' : 'Recorridos en curso',
                'icon' => 'bi-broadcast', 'tone' => 'ok', 'route' => 'admin.tours.live',
            ];
        }

        if ($this->user->can('comments.view')) {
            $pending = CitizenComment::where('status', CitizenComment::PENDING)->count();
            $kpis[] = [
                'key' => 'comments', 'label' => 'Comentarios pendientes', 'value' => $pending,
                'sub' => $pending === 0 ? 'Sin pendientes' : 'De los vecinos',
                'icon' => 'bi-chat-dots', 'tone' => $pending > 0 ? 'warn' : 'ok', 'route' => 'admin.comments.index',
            ];
        }

        if ($this->user->can('incidents.view')) {
            $today = Incident::whereDate('reported_at', $this->now->toDateString())->count();
            $kpis[] = [
                'key' => 'incidents', 'label' => 'Incidencias de hoy', 'value' => $today,
                'sub' => $today === 0 ? 'Ninguna reportada' : 'Reportadas por conductores',
                'icon' => 'bi-exclamation-triangle', 'tone' => $today > 0 ? 'warn' : 'ok', 'route' => 'admin.incidents.index',
            ];
        }

        return $kpis;
    }

    /**
     * Lo que requiere que alguien haga algo. Cada aviso: nivel («warn» o «info»), texto, detalle opcional y a dónde ir.
     *
     * @param  Collection<int, array<string, mixed>>  $rows
     * @return array<int, array{level: string, icon: string, title: string, detail: ?string, route: string}>
     */
    private function attention(Collection $rows): array
    {
        $items = [];

        $late = $rows->where('state', 'late');
        if ($late->isNotEmpty() && ($route = $this->todayRoute())) {
            $names = $late->pluck('zone')->unique()->values();
            $items[] = [
                'level' => 'warn', 'icon' => 'bi-hourglass-split',
                'title' => $late->count() === 1 ? 'Una zona no ha iniciado su recorrido' : $late->count() . ' zonas no han iniciado su recorrido',
                'detail' => $names->take(3)->implode(', ') . ($names->count() > 3 ? ' y ' . ($names->count() - 3) . ' más' : ''),
                'route' => $route,
            ];
        }

        $longPaused = $rows->where('state', 'paused')->filter(fn (array $row) => $row['paused_minutes'] >= self::LONG_PAUSE_MINUTES);
        if ($longPaused->isNotEmpty() && $this->user->can('tours.view')) {
            $worst = $longPaused->sortByDesc('paused_minutes')->first();
            $items[] = [
                'level' => 'warn', 'icon' => 'bi-pause-circle',
                'title' => $longPaused->count() === 1 ? 'Un recorrido lleva mucho en pausa' : $longPaused->count() . ' recorridos llevan mucho en pausa',
                'detail' => $worst['zone'] . ': ' . $worst['paused_minutes'] . ' min',
                'route' => 'admin.tours.live',
            ];
        }

        if ($this->user->can('comments.view')) {
            $pending = CitizenComment::where('status', CitizenComment::PENDING);
            $count = (clone $pending)->count();
            if ($count > 0) {
                $oldest = (clone $pending)->oldest()->first();
                $items[] = [
                    'level' => $oldest->created_at->lt($this->now->copy()->subDay()) ? 'warn' : 'info', 'icon' => 'bi-chat-dots',
                    'title' => $count === 1 ? 'Un comentario de un vecino espera respuesta' : $count . ' comentarios de vecinos esperan respuesta',
                    'detail' => 'El más antiguo, de hace ' . $oldest->created_at->diffForHumans($this->now, ['syntax' => Carbon::DIFF_ABSOLUTE]),
                    'route' => 'admin.comments.index',
                ];
            }
        }

        if ($this->user->can('contracts.view')) {
            $expiring = Contract::query()->where('is_active', true)
                ->whereNotNull('end_date')
                ->whereDate('end_date', '>=', $this->now->toDateString())
                ->whereDate('end_date', '<=', $this->now->copy()->addDays(self::CONTRACT_DAYS)->toDateString())
                ->count();
            if ($expiring > 0) {
                $items[] = [
                    'level' => 'info', 'icon' => 'bi-file-earmark-text',
                    'title' => $expiring === 1 ? 'Un contrato vence pronto' : $expiring . ' contratos vencen pronto',
                    'detail' => 'En los próximos ' . self::CONTRACT_DAYS . ' días',
                    'route' => 'admin.contracts.index',
                ];
            }
        }

        return $items;
    }

    /** Los accesos de uso diario a los que la cuenta puede entrar (hasta seis); los demás módulos están en el menú y en el buscador. */
    private function actions(): array
    {
        $all = [
            ['icon' => 'bi-broadcast', 'name' => 'Recorridos en vivo', 'route' => 'admin.tours.live', 'can' => 'tours.view'],
            ['icon' => 'bi-speedometer2', 'name' => 'Dashboard del día', 'route' => 'admin.dashboard', 'can' => 'dashboard.view'],
            ['icon' => 'bi-calendar-check', 'name' => 'Programar recorridos', 'route' => 'admin.programmings.index', 'can' => 'scheduling.view'],
            ['icon' => 'bi-person-check', 'name' => 'Asistencias de hoy', 'route' => 'admin.attendances.index', 'can' => 'attendances.view'],
            ['icon' => 'bi-chat-dots', 'name' => 'Comentarios', 'route' => 'admin.comments.index', 'can' => 'comments.view'],
            ['icon' => 'bi-exclamation-triangle', 'name' => 'Incidencias', 'route' => 'admin.incidents.index', 'can' => 'incidents.view'],
            ['icon' => 'bi-people', 'name' => 'Grupos de personal', 'route' => 'admin.staffgroups.index', 'can' => 'employeegroups.view'],
            ['icon' => 'bi-truck', 'name' => 'Vehículos', 'route' => 'admin.vehicles.index', 'can' => 'vehicles.view'],
        ];

        return collect($all)->filter(fn (array $action) => $this->user->can($action['can']))->take(6)->values()->all();
    }
}
