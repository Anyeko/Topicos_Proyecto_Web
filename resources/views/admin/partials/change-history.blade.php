{{--
    Tabla del historial de cambios: tipo, valor anterior, valor nuevo y motivo de cada cambio.
    Variables: $rows (cada fila: at, user, item {type, label, from, to, reason, description}; en el detalle de un grupo
    también date y origin) y $withGroup (true agrega las columnas «Programación» y «Origen»).
--}}
@php($withGroup = $withGroup ?? false)
<div class="change-wrap">
    <table class="change-table">
        <thead>
            <tr>
                <th>Fecha</th>
                @if ($withGroup)
                    <th>Programación</th>
                @endif
                <th>Tipo</th>
                <th>Anterior</th>
                <th>Nuevo</th>
                <th>Motivo</th>
                @if ($withGroup)
                    <th>Origen</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                @php($item = $row['item'])
                <tr>
                    <td class="ct-when">
                        <b>{{ $row['at']->format('d/m/Y') }}</b>
                        <small>{{ $row['at']->format('H:i') }}</small>
                        @if ($row['user'])
                            <small>{{ $row['user'] }}</small>
                        @endif
                    </td>
                    @if ($withGroup)
                        <td class="ct-when"><b>{{ $row['date']->format('d/m/Y') }}</b><small>{{ mb_strtolower($row['date']->translatedFormat('l')) }}</small></td>
                    @endif
                    <td><span class="change-badge change-{{ $item['type'] ?? 'other' }}"><i class="bi bi-arrow-left-right"></i> {{ $item['label'] ?? 'Cambio' }}</span></td>
                    <td>{{ $item['from'] ?? '—' }}</td>
                    <td><b>{{ $item['to'] ?? '—' }}</b></td>
                    <td class="ct-reason">
                        @if (! empty($item['reason']))
                            <b>{{ $item['reason'] }}</b>
                        @endif
                        @if (! empty($item['description']))
                            <span>{{ $item['description'] }}</span>
                        @endif
                        @if (empty($item['reason']) && empty($item['description']))
                            —
                        @endif
                    </td>
                    @if ($withGroup)
                        <td><span class="origin-badge origin-{{ $row['origin'] === 'Masiva' ? 'mass' : 'single' }}">{{ $row['origin'] }}</span></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    </table>
</div>
