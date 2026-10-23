<?php

namespace Tests\Unit;

use App\Support\PeruHolidays;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PeruHolidaysTest extends TestCase
{
    public static function easters(): array
    {
        return [
            '2024' => [2024, '2024-03-31'],
            '2025' => [2025, '2025-04-20'],
            '2026' => [2026, '2026-04-05'],
            '2027' => [2027, '2027-03-28'],
        ];
    }

    #[DataProvider('easters')]
    public function test_it_computes_easter_sunday(int $year, string $expected): void
    {
        $this->assertSame($expected, PeruHolidays::easter($year)->toDateString());
    }

    public function test_it_lists_the_16_official_holidays_of_2026(): void
    {
        $holidays = PeruHolidays::forYear(2026);

        $this->assertSame([
            '2026-01-01' => 'Año Nuevo',
            '2026-04-02' => 'Jueves Santo',
            '2026-04-03' => 'Viernes Santo',
            '2026-05-01' => 'Día del Trabajo',
            '2026-06-07' => 'Batalla de Arica y Día de la Bandera',
            '2026-06-29' => 'San Pedro y San Pablo',
            '2026-07-23' => 'Día de la Fuerza Aérea del Perú',
            '2026-07-28' => 'Fiestas Patrias',
            '2026-07-29' => 'Fiestas Patrias',
            '2026-08-06' => 'Batalla de Junín',
            '2026-08-30' => 'Santa Rosa de Lima',
            '2026-10-08' => 'Combate de Angamos',
            '2026-11-01' => 'Día de Todos los Santos',
            '2026-12-08' => 'Inmaculada Concepción',
            '2026-12-09' => 'Batalla de Ayacucho',
            '2026-12-25' => 'Navidad',
        ], $holidays);
    }

    public function test_holy_week_moves_with_easter(): void
    {
        $holidays = PeruHolidays::forYear(2027);

        $this->assertSame('Jueves Santo', $holidays['2027-03-25']);
        $this->assertSame('Viernes Santo', $holidays['2027-03-26']);
        $this->assertCount(16, $holidays);
        $this->assertSame(array_keys($holidays), collect(array_keys($holidays))->sort()->values()->all(), 'Ordenados por fecha');
    }
}
