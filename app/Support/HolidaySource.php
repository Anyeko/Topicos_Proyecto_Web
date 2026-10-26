<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * De dónde salen los feriados que carga «Cargar feriados Perú»: primero se consulta el servicio en línea Nager.Date
 * (ver config/services.php) y, si no responde o contesta algo inservible, se usa la lista incluida en el sistema
 * ({@see PeruHolidays}). Así la carga funciona también sin internet.
 */
class HolidaySource
{
    /** La lista salió del servicio en línea. */
    public const API = 'api';

    /** La lista salió del sistema (no hubo conexión con el servicio). */
    public const LOCAL = 'local';

    /** Descripción más larga que admite la tabla `holidays`. */
    private const MAX_DESCRIPTION = 150;

    /**
     * Los feriados nacionales del año, ordenados por fecha, y de dónde salieron.
     *
     * @return array{holidays: array<string, string>, source: string} feriados (Y-m-d => descripción) y API o LOCAL
     */
    public static function forYear(int $year): array
    {
        $holidays = self::fetch($year);

        return $holidays !== null
            ? ['holidays' => $holidays, 'source' => self::API]
            : ['holidays' => PeruHolidays::forYear($year), 'source' => self::LOCAL];
    }

    /**
     * Consulta el servicio. Devuelve null ante cualquier problema (sin conexión, error del servidor, respuesta que no
     * es una lista, o ningún feriado utilizable): el que llama usa entonces la lista del sistema.
     *
     * @return array<string, string>|null
     */
    private static function fetch(int $year): ?array
    {
        $url = str_replace('{year}', (string) $year, (string) config('services.holidays.url'));

        try {
            $response = Http::acceptJson()->timeout((int) config('services.holidays.timeout'))->get($url);
        } catch (Throwable $e) {
            Log::warning('No se pudo consultar el servicio de feriados.', ['year' => $year, 'error' => $e->getMessage()]);

            return null;
        }

        if ($response->failed() || ! is_array($items = $response->json())) {
            Log::warning('El servicio de feriados respondió algo inesperado.', ['year' => $year, 'status' => $response->status()]);

            return null;
        }

        $holidays = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $date = $item['date'] ?? null;
            $name = trim((string) ($item['localName'] ?? $item['name'] ?? ''));

            // Una fecha real del año pedido y con nombre.
            if (! is_string($date) || ! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $parts)
                || (int) $parts[1] !== $year || ! checkdate((int) $parts[2], (int) $parts[3], $year) || $name === '') {
                continue;
            }

            // Solo los feriados nacionales y oficiales: los regionales (`global` falso) y los de otro tipo no se cargan.
            if (($item['global'] ?? true) !== true || (is_array($item['types'] ?? null) && ! in_array('Public', $item['types'], true))) {
                continue;
            }

            $holidays[$date] ??= Str::limit($name, self::MAX_DESCRIPTION, '');
        }

        if ($holidays === []) {
            Log::warning('El servicio de feriados no devolvió ningún feriado utilizable.', ['year' => $year]);

            return null;
        }

        ksort($holidays);

        return $holidays;
    }
}
