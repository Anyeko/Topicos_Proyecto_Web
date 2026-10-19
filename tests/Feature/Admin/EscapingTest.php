<?php

namespace Tests\Feature\Admin;

use App\Models\Attendance;
use App\Models\Contract;
use App\Models\Vacation;
use App\Models\Zone;
use Database\Seeders\UbigeoSeeder;

/**
 * El texto que escribe el usuario (notas, descripciones) se muestra tal cual en las tablas: ni se ejecuta como HTML
 * ni se escapa dos veces (que se vería «&amp;lt;» en pantalla).
 */
class EscapingTest extends AdminTestCase
{
    private const TEXT = 'Ida & vuelta <b>hoy</b>';

    private function rows(string $url): array
    {
        return $this->getJson($url . (str_contains($url, '?') ? '&' : '?') . 'draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])
            ->assertOk()->json('data');
    }

    public function test_vacation_notes_are_escaped_once(): void
    {
        $person = $this->makePerson();
        Contract::create(['user_id' => $person->id, 'type' => Contract::PERMANENT, 'start_date' => '2025-01-01', 'salary' => 1500]);
        Vacation::create(['user_id' => $person->id, 'start_date' => '2026-04-13', 'end_date' => '2026-04-27', 'days' => 15, 'notes' => self::TEXT]);

        $this->assertSame(e(self::TEXT), $this->rows('/admin/vacations')[0]['notes']);
    }

    public function test_attendance_notes_are_escaped_once(): void
    {
        Attendance::create(['user_id' => $this->makePerson()->id, 'marked_at' => now()->subHour(), 'type' => 'entrada', 'status' => 'presente', 'notes' => self::TEXT]);

        $this->assertSame(e(self::TEXT), $this->rows('/admin/attendances')[0]['notes']);
    }

    public function test_zone_descriptions_are_escaped_once(): void
    {
        $this->seed(UbigeoSeeder::class);
        $district = \App\Models\District::with('province')->where('code', '140105')->firstOrFail();
        Zone::create([
            'name' => 'Centro', 'department_id' => $district->province->department_id, 'province_id' => $district->province_id,
            'district_id' => $district->id, 'description' => self::TEXT,
        ]);

        $this->assertSame(e(self::TEXT), $this->rows('/admin/zones')[0]['description']);
    }
}
