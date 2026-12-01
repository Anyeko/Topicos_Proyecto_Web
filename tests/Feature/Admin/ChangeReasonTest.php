<?php

namespace Tests\Feature\Admin;

use App\Models\ChangeReason;
use Database\Seeders\ChangeReasonSeeder;

/** Motivos de cambio: las razones predefinidas que se ofrecen al reprogramar un día. */
class ChangeReasonTest extends ProgrammingTestCase
{
    private function reason(string $name = 'Imprevistos', bool $status = true, ?string $description = null): ChangeReason
    {
        return ChangeReason::create(['name' => $name, 'description' => $description, 'status' => $status]);
    }

    public function test_the_list_page_has_its_columns_and_the_new_button(): void
    {
        $this->get('/admin/changereasons')
            ->assertOk()
            ->assertSee('Motivos de cambio')
            ->assertSee('Nuevo motivo')
            ->assertSeeInOrder(['Nombre', 'Descripción', 'Estado', 'Registro', 'Modificación']);
    }

    public function test_the_list_data_shows_name_description_and_state(): void
    {
        $this->reason('Imprevistos', true, 'Algo inesperado');
        $this->reason('Motivo viejo', false);

        $rows = collect($this->getJson('/admin/changereasons?draw=1&start=0&length=10', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data'))->keyBy('name');

        $this->assertSame('Algo inesperado', $rows['Imprevistos']['description']);
        $this->assertStringContainsString('status-on">Activo', $rows['Imprevistos']['status']);
        $this->assertSame('—', $rows['Motivo viejo']['description']);
        $this->assertStringContainsString('status-bad">Inactivo', $rows['Motivo viejo']['status']);
        $this->assertStringContainsString('btnEditar', $rows['Imprevistos']['actions']);
        $this->assertStringContainsString('frmEliminar', $rows['Imprevistos']['actions']);
    }

    public function test_a_reason_can_be_created(): void
    {
        $this->postJson('/admin/changereasons', ['name' => '  Obras o cierre de vías ', 'description' => 'Cierre de la avenida', 'status' => 1])
            ->assertOk()->assertJson(['message' => 'Motivo registrado']);

        $reason = ChangeReason::first();
        $this->assertSame('Obras o cierre de vías', $reason->name, 'El nombre se guarda sin espacios sobrantes');
        $this->assertSame('Cierre de la avenida', $reason->description);
        $this->assertTrue($reason->status);
    }

    public function test_the_description_is_optional_and_it_can_be_created_inactive(): void
    {
        $this->postJson('/admin/changereasons', ['name' => 'Otro', 'status' => 0])->assertOk();

        $this->assertNull(ChangeReason::first()->description);
        $this->assertFalse(ChangeReason::first()->status);
    }

    public function test_the_name_and_the_state_are_required(): void
    {
        $this->postJson('/admin/changereasons', [])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['name', 'status'])
            ->assertJsonPath('errors.name.0', 'Escriba el nombre del motivo.');
    }

    public function test_the_name_must_be_unique(): void
    {
        $this->reason('Imprevistos');

        $this->postJson('/admin/changereasons', ['name' => 'Imprevistos', 'status' => 1])
            ->assertStatus(422)->assertJsonPath('errors.name.0', 'Ya existe un motivo con ese nombre.');
    }

    public function test_the_live_check_reports_a_repeated_name_but_not_missing_fields(): void
    {
        $reason = $this->reason('Imprevistos');

        $this->postJson('/admin/changereasons/check', ['name' => 'Imprevistos'])->assertStatus(422)->assertJsonValidationErrors('name');
        $this->postJson('/admin/changereasons/check', ['name' => 'Otro'])->assertOk();
        $this->postJson('/admin/changereasons/check', [])->assertOk();
        $this->postJson("/admin/changereasons/check/{$reason->id}", ['name' => 'Imprevistos'])->assertOk();
    }

    public function test_a_reason_can_be_edited_keeping_its_own_name(): void
    {
        $reason = $this->reason('Imprevistos');

        $this->putJson("/admin/changereasons/{$reason->id}", ['name' => 'Imprevistos', 'description' => 'Nueva descripción', 'status' => 0])
            ->assertOk()->assertJson(['message' => 'Motivo actualizado']);

        $reason->refresh();
        $this->assertSame('Nueva descripción', $reason->description);
        $this->assertFalse($reason->status);
    }

    public function test_the_edit_form_loads_the_reason(): void
    {
        $reason = $this->reason('Imprevistos', true, 'Algo inesperado');

        $this->get("/admin/changereasons/{$reason->id}/edit")->assertOk()->assertSee('Imprevistos')->assertSee('Algo inesperado');
        $this->get('/admin/changereasons/create')->assertOk()->assertSee('Nombre del motivo');
    }

    public function test_a_reason_can_be_deleted_and_the_history_keeps_its_name(): void
    {
        $group = $this->group();
        $programming = $this->programming($group, '2027-03-03');
        $night = $this->schedule('Noche', '20:00', '04:00');
        $reason = $this->reason('Imprevistos');

        $this->putJson("/admin/programmings/{$programming->id}", ['changes' => [['type' => 'schedule', 'new_id' => $night->id, 'reason_id' => $reason->id, 'description' => '']]])->assertOk();
        $this->deleteJson("/admin/changereasons/{$reason->id}")->assertOk()->assertJson(['message' => 'Motivo eliminado']);

        $this->assertSame(0, ChangeReason::count());
        $this->get("/admin/programmings/{$programming->id}")->assertOk()->assertSee('Imprevistos');
    }

    public function test_the_seeder_creates_the_initial_reasons_once(): void
    {
        $this->seed(ChangeReasonSeeder::class);
        $total = ChangeReason::count();
        ChangeReason::where('name', 'Imprevistos')->update(['description' => 'Editado por el usuario']);

        $this->seed(ChangeReasonSeeder::class);

        $this->assertGreaterThanOrEqual(5, $total);
        $this->assertSame($total, ChangeReason::count(), 'Volver a cargar no duplica');
        $this->assertSame('Editado por el usuario', ChangeReason::where('name', 'Imprevistos')->value('description'), 'Y no pisa lo que el usuario editó');
        $this->assertSame($total, ChangeReason::active()->count());
    }

    public function test_the_side_menu_links_to_the_reasons(): void
    {
        // El inicio ya no lista módulos: «Motivos» está en el sector «Gestión de cambios» del menú lateral.
        $this->get('/admin')->assertOk()
            ->assertSee(route('admin.changereasons.index'), false)
            ->assertSee('Gestión de cambios')
            ->assertSee('Motivos');
    }
}
