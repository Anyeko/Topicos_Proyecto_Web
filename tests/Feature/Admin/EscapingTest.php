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
class EscapingTest extends ProgrammingTestCase
{
    private const TEXT = 'Ida & vuelta <b>hoy</b>';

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

    public function test_holiday_descriptions_are_escaped_once(): void
    {
        \App\Models\Holiday::create(['date' => '2027-05-01', 'description' => self::TEXT, 'status' => true]);

        $this->assertSame(e(self::TEXT), $this->rows('/admin/holidays')[0]['description']);
    }

    public function test_change_reasons_are_escaped_once(): void
    {
        \App\Models\ChangeReason::create(['name' => self::TEXT, 'description' => self::TEXT . ' detalle', 'status' => true]);

        $row = $this->rows('/admin/changereasons')[0];

        $this->assertSame(e(self::TEXT), $row['name']);
        $this->assertSame(e(self::TEXT . ' detalle'), $row['description']);
    }

    public function test_the_reason_written_for_a_change_is_escaped_in_the_detail(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $night = $this->schedule('Noche', '20:00', '04:00');

        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [['type' => 'schedule', 'new_id' => $night->id, 'description' => '<script>alert(1)</script> & más']]])->assertOk();

        $this->get("/admin/programmings/{$programming->id}")->assertOk()
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt; &amp; más', false)
            ->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_zone_and_person_names_are_escaped_once_in_groups_and_programmings(): void
    {
        $group = $this->group(['name' => self::TEXT]);
        $group->zone->update(['name' => self::TEXT . ' zona']);
        $group->driver->update(['name' => 'Ana & <i>Co</i>']);
        $this->programming($group);

        $groups = $this->rows('/admin/staffgroups')[0];
        $this->assertSame(e(self::TEXT), $groups['name']);
        $this->assertSame(e(self::TEXT . ' zona'), $groups['zone']);
        $this->assertStringContainsString(e('Ana & <i>Co</i>'), $groups['driver']);
        $this->assertStringNotContainsString('<i>Co</i>', $groups['driver']);

        $programming = $this->rows('/admin/programmings?from=2027-03-01&to=2027-03-31')[0];
        $this->assertSame(e(self::TEXT . ' zona'), $programming['zone']);
        $this->assertSame(e('Ana & <i>Co</i> ' . $group->driver->lastname), $programming['driver']);
    }
}
