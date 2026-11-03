<?php

namespace Tests\Feature\Admin;

use App\Models\ProgrammingChange;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * La migración del Avance 06 separa los movimientos «modificada» que agrupaban varios cambios en un registro por cambio.
 * Quien viene del Avance 05 la ejecuta con `php artisan migrate`: no debe perder ni duplicar nada, ni siquiera si se corre otra vez.
 */
class ProgrammingChangesMigrationTest extends ProgrammingTestCase
{
    private const MIGRATION = '2026_10_31_000002_add_type_and_batch_to_programmingchanges_table';

    private function item(string $type, string $from, string $to): array
    {
        return ['type' => $type, 'label' => ProgrammingChange::TYPES[$type], 'from' => $from, 'to' => $to, 'reason_id' => null, 'reason' => 'Imprevistos', 'description' => null];
    }

    private function row(int $programmingId, string $action, ?array $changes, string $at): void
    {
        DB::table('programmingchanges')->insert([
            'programming_id' => $programmingId, 'user_id' => auth()->id(), 'action' => $action, 'origin' => 'individual',
            'changes' => $changes === null ? null : json_encode($changes), 'created_at' => $at, 'updated_at' => $at,
        ]);
    }

    /** Deja la base como la tenía el Avance 05: sin las columnas nuevas y con movimientos que agrupan varios cambios. */
    private function asAvance05(): array
    {
        $programming = $this->programming($this->group(), self::MONDAY);

        // «--path» limita lo que se revierte a esa migración; «--step» solo mira las últimas ejecutadas, así que es amplio
        // para que otras migraciones posteriores a ella no la dejen fuera.
        Artisan::call('migrate:rollback', ['--step' => 100, '--path' => 'database/migrations/' . self::MIGRATION . '.php']);
        $this->assertFalse(\Schema::hasColumn('programmingchanges', 'type'));

        $this->row($programming->id, 'creada', [['label' => 'Zona', 'from' => null, 'to' => 'Zona 1'], ['label' => 'Turno', 'from' => null, 'to' => 'Mañana']], '2027-01-01 08:00:00');
        $this->row($programming->id, 'modificada', [
            $this->item('schedule', 'Mañana', 'Noche'), $this->item('vehicle', 'Veh 1', 'Veh 2'), $this->item('driver', 'Ana', 'Luis'),
        ], '2027-01-02 09:30:00');
        $this->row($programming->id, 'modificada', [$this->item('assistant', 'Rosa', 'Eva')], '2027-01-03 10:00:00');
        $this->row($programming->id, 'modificada', null, '2027-01-04 11:00:00');
        $this->row($programming->id, 'finalizada', null, '2027-01-05 12:00:00');

        return [$programming];
    }

    private function migrate(): void
    {
        Artisan::call('migrate', ['--path' => 'database/migrations/' . self::MIGRATION . '.php']);
    }

    public function test_every_change_is_kept_once_in_its_own_record(): void
    {
        $this->asAvance05();
        $this->migrate();

        // En el orden en que ocurrieron (por fecha; los que salen del mismo movimiento, por número).
        $changes = DB::table('programmingchanges')->where('action', 'modificada')->whereNotNull('changes')->orderBy('created_at')->orderBy('id')->get();

        $this->assertCount(4, $changes, '3 + 1 cambios: uno por registro');
        $this->assertSame(['schedule', 'vehicle', 'driver', 'assistant'], $changes->pluck('type')->all());

        foreach ($changes as $change) {
            $this->assertCount(1, json_decode($change->changes, true), 'Cada registro trae un solo cambio');
        }

        // Ningún cambio se repite ni se pierde: salen exactamente los que había.
        $this->assertSame(
            ['Mañana>Noche', 'Veh 1>Veh 2', 'Ana>Luis', 'Rosa>Eva'],
            $changes->map(fn ($change) => json_decode($change->changes, true)[0])->map(fn (array $item) => "{$item['from']}>{$item['to']}")->all(),
        );
    }

    public function test_the_split_records_keep_the_date_and_author_of_the_original(): void
    {
        $this->asAvance05();
        $this->migrate();

        $split = DB::table('programmingchanges')->where('action', 'modificada')->whereIn('type', ['schedule', 'vehicle', 'driver'])->get();

        $this->assertCount(3, $split);
        $this->assertSame(['2027-01-02 09:30:00'], $split->pluck('created_at')->unique()->values()->all());
        $this->assertSame([auth()->id()], $split->pluck('user_id')->unique()->values()->all());
    }

    public function test_the_history_still_goes_from_the_newest_to_the_oldest_by_date(): void
    {
        [$programming] = $this->asAvance05();
        $this->migrate();

        // Los cambios que salieron de separar el movimiento del día 2 tienen números nuevos (más altos que el del día 3),
        // pero conservan su fecha: el historial se ordena por fecha, no por número.
        $this->assertSame(
            ['finalizada', 'modificada', 'modificada', 'modificada', 'modificada', 'modificada', 'creada'],
            $programming->changes()->pluck('action')->all(),
        );
        $this->assertSame(
            [null, null, 'assistant', 'driver', 'vehicle', 'schedule', null],
            $programming->changes()->pluck('type')->all(),
        );
    }

    public function test_creations_completions_and_empty_changes_are_not_touched(): void
    {
        $this->asAvance05();
        $this->migrate();

        $created = DB::table('programmingchanges')->where('action', 'creada')->get();

        $this->assertCount(1, $created);
        $this->assertCount(2, json_decode($created[0]->changes, true));
        $this->assertNull($created[0]->type);
        $this->assertSame(1, DB::table('programmingchanges')->where('action', 'finalizada')->count());
        $this->assertSame(1, DB::table('programmingchanges')->where('action', 'modificada')->whereNull('changes')->count());
        $this->assertSame(7, DB::table('programmingchanges')->count(), '5 registros de antes + 2 que salen de separar el de 3 cambios');
    }

    public function test_running_it_again_does_not_duplicate_anything(): void
    {
        $this->asAvance05();
        $this->migrate();
        $before = DB::table('programmingchanges')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $this->migrate();                                         // ya aplicada: no hace nada
        Artisan::call('migrate:rollback', ['--step' => 100, '--path' => 'database/migrations/' . self::MIGRATION . '.php']);
        $this->migrate();                                         // deshecha y vuelta a aplicar: los registros ya están separados

        $after = DB::table('programmingchanges')->orderBy('id')->get()->map(fn ($row) => (array) $row)->all();

        $this->assertSame(count($before), count($after));
        $this->assertSame(
            array_column($before, 'changes'),
            array_column($after, 'changes'),
        );
        $this->assertSame(array_column($before, 'type'), array_column($after, 'type'));
    }

    /** Lo que deja una ejecución interrumpida en MySQL (la estructura no se deshace): columnas creadas y la migración sin registrar. */
    public function test_a_half_applied_migration_is_finished_instead_of_failing(): void
    {
        $this->asAvance05();
        Schema::table('programmingchanges', fn (Blueprint $table) => $table->string('type', 12)->nullable()->after('origin'));

        $this->migrate();   // antes fallaba con «Duplicate column name 'type'»

        $this->assertTrue(Schema::hasColumn('programmingchanges', 'change_batch_id'));
        $this->assertTrue(DB::table('migrations')->where('migration', self::MIGRATION)->exists(), 'Queda registrada como aplicada');
        $this->assertSame(
            ['schedule', 'vehicle', 'driver', 'assistant'],
            DB::table('programmingchanges')->where('action', 'modificada')->whereNotNull('changes')->orderBy('created_at')->orderBy('id')->pluck('type')->all(),
        );
        $this->assertSame(7, DB::table('programmingchanges')->count());
    }

    public function test_it_also_finishes_when_both_columns_and_the_data_were_already_done(): void
    {
        $this->asAvance05();
        $this->migrate();
        // Se «olvida» que la migración se aplicó (como si el registro se hubiera perdido): al ejecutarla otra vez no debe fallar ni duplicar.
        DB::table('migrations')->where('migration', self::MIGRATION)->delete();
        $before = DB::table('programmingchanges')->count();

        $this->migrate();

        $this->assertSame($before, DB::table('programmingchanges')->count());
        $this->assertTrue(DB::table('migrations')->where('migration', self::MIGRATION)->exists());
    }

    public function test_it_can_be_rolled_back_even_if_a_column_is_missing(): void
    {
        $this->asAvance05();
        Schema::table('programmingchanges', fn (Blueprint $table) => $table->string('type', 12)->nullable());
        DB::table('migrations')->insert(['migration' => self::MIGRATION, 'batch' => 99]);

        Artisan::call('migrate:rollback', ['--step' => 100, '--path' => 'database/migrations/' . self::MIGRATION . '.php']);

        $this->assertFalse(Schema::hasColumn('programmingchanges', 'type'));
        $this->assertFalse(Schema::hasColumn('programmingchanges', 'change_batch_id'));
    }

    public function test_the_old_changes_cannot_be_reverted_but_new_ones_can(): void
    {
        [$programming] = $this->asAvance05();
        $this->migrate();

        $old = ProgrammingChange::where('action', 'modificada')->whereNotNull('changes')->first();

        $this->deleteJson("/admin/changes/{$old->id}")->assertStatus(409)->assertSee('antes de que se pudieran revertir');
        $this->assertNotNull($programming->fresh());
    }
}
