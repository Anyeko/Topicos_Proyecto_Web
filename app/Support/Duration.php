<?php

namespace App\Support;

/** Duraciones en palabras para el panel: «2 h 05 min», «45 min». */
final class Duration
{
    public static function human(int $seconds): string
    {
        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return 'menos de 1 min';
        }

        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);

        return $hours > 0 ? sprintf('%d h %02d min', $hours, $minutes) : sprintf('%d min', $minutes);
    }

    /** Metros como kilómetros con coma decimal: «12,3 km». */
    public static function km(int $meters): string
    {
        return number_format($meters / 1000, 1, ',', '') . ' km';
    }
}
