{{--
    Los comentarios agrupados por zona (y el resumen). Se vuelve a pedir solo cada pocos segundos (index con ?fragment=1).
    Variables: $groups (zone, total, pending, comments), $summary (estado => cantidad) y $total.
--}}
@php
    $tourStates = ['running' => 'En ruta', 'paused' => 'En pausa', 'finished' => 'Finalizado'];
    $canChange = \App\Support\Permissions::allows(auth()->user(), 'admin.comments.status');
    $canSeeTour = \App\Support\Permissions::allows(auth()->user(), 'admin.tours.show');
@endphp

<div class="cm-summary">
    <span class="cm-chip"><b>{{ $total }}</b> {{ $total === 1 ? 'comentario' : 'comentarios' }}</span>
    @foreach (\App\Models\CitizenComment::STATUSES as $key => $label)
        <span class="cm-chip is-{{ $key }}"><b>{{ $summary->get($key, 0) }}</b> {{ $label }}</span>
    @endforeach
</div>

@forelse ($groups as $group)
    @php
        // El perímetro de la zona: el mapa de «Ver en el mapa» lo dibuja y se compara con él la ubicación que compartió el vecino.
        $polygon = $group['comments']->contains(fn ($comment) => $comment->hasLocation()) ? ($group['zone']?->points() ?? []) : [];
    @endphp
    <details class="cm-zone" open data-zone="{{ $group['zone']?->id ?? 0 }}" data-zone-name="{{ $group['zone']?->name }}" data-polygon="{{ json_encode($polygon) }}">
        <summary>
            <span class="cm-zone-name"><i class="bi bi-geo-alt-fill"></i> {{ $group['zone']?->name ?? 'Sin zona' }}</span>
            <span class="cm-zone-badges">
                @if ($group['pending'] > 0)<span class="cm-badge is-pending">{{ $group['pending'] }} {{ $group['pending'] === 1 ? 'pendiente' : 'pendientes' }}</span>@endif
                <span class="cm-badge">{{ $group['total'] }} {{ $group['total'] === 1 ? 'comentario' : 'comentarios' }}</span>
            </span>
        </summary>

        <div class="cm-list">
            @foreach ($group['comments'] as $comment)
                @php
                    $context = $comment->context;
                    $initials = \Illuminate\Support\Str::of($comment->citizen->full_name)->explode(' ')->filter()->take(2)->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
                @endphp
                <article class="cm-card is-{{ $comment->status }}" id="comment-{{ $comment->id }}">
                    <header>
                        <div class="cm-who">
                            <span class="cm-avatar">{{ $initials }}</span>
                            <div>
                                <b>{{ $comment->citizen->full_name }}</b>
                                <small>DNI {{ $comment->citizen->dni }} · {{ $comment->citizen->email }}</small>
                            </div>
                        </div>
                        <div class="cm-when"><b>{{ $comment->created_at->format('d/m/Y') }}</b><small>{{ $comment->created_at->format('H:i') }}</small></div>
                    </header>

                    <p class="cm-body">{!! nl2br(e($comment->body)) !!}</p>

                    @if ($comment->images->isNotEmpty())
                        <div class="cm-images">
                            @foreach ($comment->images as $image)
                                <a href="{{ route('admin.comments.image', [$comment, $image]) }}" target="_blank" rel="noopener" title="Ver la foto">
                                    <img class="cm-thumb" loading="lazy" alt="Foto del comentario" src="{{ route('admin.comments.image', [$comment, $image]) }}">
                                </a>
                            @endforeach
                        </div>
                    @endif

                    @if ($comment->hasLocation())
                        @php
                            $lat = (float) $comment->latitude;
                            $lng = (float) $comment->longitude;
                            $hasZone = count($polygon) >= 3;
                            $inside = $hasZone && \App\Support\ZoneGeometry::contains($polygon, [$lat, $lng]);
                            $away = $hasZone && ! $inside ? (int) round(\App\Support\ZoneGeometry::distanceToEdgeMeters($polygon, [$lat, $lng])) : 0;
                        @endphp
                        <div class="cm-location">
                            <span class="cm-loc-icon"><i class="bi bi-geo-alt-fill"></i></span>
                            <div class="cm-loc-text">
                                <b>Ubicación que compartió el vecino</b>
                                <small>
                                    {{ number_format($lat, 6, '.', '') }}, {{ number_format($lng, 6, '.', '') }}
                                    @if ($comment->location_accuracy !== null)· precisión de ±{{ $comment->location_accuracy }} m @endif
                                </small>
                            </div>
                            @if ($hasZone)
                                <span class="cm-loc-zone {{ $inside ? 'is-inside' : 'is-outside' }}">
                                    {{ $inside ? 'Dentro de su zona' : 'A ' . number_format($away, 0, '.', '') . ' m de su zona' }}
                                </span>
                            @endif
                            <button type="button" class="btn btn-sm btn-primary cm-map-btn" data-lat="{{ $lat }}" data-lng="{{ $lng }}"
                                    data-accuracy="{{ $comment->location_accuracy }}" data-name="{{ $comment->citizen->full_name }}"
                                    data-when="{{ $comment->created_at->format('d/m/Y H:i') }}">
                                <i class="bi bi-map me-1"></i>Ver en el mapa
                            </button>
                        </div>
                    @endif

                    <div class="cm-context">
                        <div class="cm-ctx-title"><i class="bi bi-calendar-check"></i> Programación en ese momento</div>
                        @if ($context)
                            <dl>
                                <div><dt>Fecha</dt><dd>{{ \Illuminate\Support\Carbon::parse($context['date'])->format('d/m/Y') }}</dd></div>
                                <div><dt>Turno</dt><dd>{{ $context['schedule'] }}</dd></div>
                                <div><dt>Vehículo</dt><dd>{{ $context['vehicle']['name'] }} · {{ $context['vehicle']['plate'] }}</dd></div>
                                <div><dt>Conductor</dt><dd>{{ $context['driver'] ?? '—' }}</dd></div>
                                <div class="wide"><dt>Ayudantes</dt><dd>{{ $context['assistants'] ? implode(', ', $context['assistants']) : '—' }}</dd></div>
                                <div>
                                    <dt>Recorrido</dt>
                                    <dd>
                                        <span class="cm-tour is-{{ $context['tour_state'] ?? 'none' }}">{{ $tourStates[$context['tour_state'] ?? ''] ?? 'Aún no salía' }}</span>
                                        @if ($comment->tour_id && $canSeeTour)
                                            · <a href="{{ route('admin.tours.show', $comment->tour_id) }}">Ver recorrido</a>
                                        @endif
                                    </dd>
                                </div>
                            </dl>
                        @else
                            <p class="cm-none">No había una programación de esta zona a esa hora.</p>
                        @endif
                    </div>

                    <footer>
                        @if ($canChange)
                            <label class="cm-status-box">
                                <span>Seguimiento</span>
                                <select class="form-select form-select-sm cm-status" data-url="{{ route('admin.comments.status', $comment) }}">
                                    @foreach (\App\Models\CitizenComment::STATUSES as $key => $label)
                                        <option value="{{ $key }}" @selected($comment->status === $key)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </label>
                        @else
                            <span class="cm-badge is-{{ $comment->status }}">{{ $comment->status_label }}</span>
                        @endif
                        <small class="cm-reviewer">
                            @if ($comment->reviewed_at)
                                {{ $comment->reviewer?->full_name ?? 'Un usuario' }} · {{ $comment->reviewed_at->format('d/m/Y H:i') }}
                            @endif
                        </small>
                    </footer>
                </article>
            @endforeach

            @if ($group['total'] > $group['comments']->count())
                <p class="cm-more">Se muestran los {{ $group['comments']->count() }} más recientes de {{ $group['total'] }}: acote el rango de fechas para ver los demás.</p>
            @endif
        </div>
    </details>
@empty
    <div class="card"><div class="card-body cm-empty"><i class="bi bi-chat-dots"></i><p>No hay comentarios con esos filtros.</p></div></div>
@endforelse
