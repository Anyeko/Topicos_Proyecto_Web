<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // En MySQL los cambios de estructura no se deshacen si algo falla a mitad de camino: una ejecución interrumpida deja
        // columnas ya creadas sin que la migración quede registrada. Por eso cada paso comprueba antes si ya está hecho, y
        // volver a ejecutar la migración la termina en lugar de fallar con «Duplicate column name».
        $hasForeignKey = collect(Schema::getForeignKeys('programmingchanges'))->contains(fn (array $key) => $key['columns'] === ['change_batch_id']);

        Schema::table('programmingchanges', function (Blueprint $table) use ($hasForeignKey) {
            // El tipo del cambio (turno, vehículo, conductor o ayudante), para poder filtrar la lista de cambios.
            if (! Schema::hasColumn('programmingchanges', 'type')) {
                $table->string('type', 12)->nullable()->after('origin');
            }

            // Si el cambio vino de un cambio masivo, a cuál.
            if (! Schema::hasColumn('programmingchanges', 'change_batch_id')) {
                $table->foreignId('change_batch_id')->nullable()->after('type')->constrained('changebatches')->nullOnDelete();
            } elseif (! $hasForeignKey) {
                $table->foreign('change_batch_id')->references('id')->on('changebatches')->nullOnDelete();
            }

            if (! Schema::hasIndex('programmingchanges', ['action', 'created_at'])) {
                $table->index(['action', 'created_at']);
            }
        });

        // Desde ahora cada cambio es un registro propio (se lista, se ve en detalle y se revierte por separado). Los movimientos
        // anteriores que agrupaban varios cambios se separan en un registro por cambio, con la misma fecha y autor. Todo junto en
        // una transacción: si algo falla, ningún movimiento queda a medias. Se puede repetir sin duplicar nada (los que ya traen
        // un solo cambio solo se actualizan).
        DB::transaction(function () {
            DB::table('programmingchanges')->where('action', 'modificada')->orderBy('id')->each(function ($row) {
                $items = json_decode($row->changes ?? '[]', true) ?: [];

                if ($items === []) {
                    return;
                }

                DB::table('programmingchanges')->where('id', $row->id)->update([
                    'type' => $items[0]['type'] ?? null,
                    'changes' => json_encode([$items[0]]),
                ]);

                foreach (array_slice($items, 1) as $item) {
                    DB::table('programmingchanges')->insert([
                        'programming_id' => $row->programming_id,
                        'user_id' => $row->user_id,
                        'action' => $row->action,
                        'origin' => $row->origin,
                        'type' => $item['type'] ?? null,
                        'changes' => json_encode([$item]),
                        'created_at' => $row->created_at,
                        'updated_at' => $row->updated_at,
                    ]);
                }
            });
        });
    }

    public function down(): void
    {
        $hasForeignKey = collect(Schema::getForeignKeys('programmingchanges'))->contains(fn (array $key) => $key['columns'] === ['change_batch_id']);

        Schema::table('programmingchanges', function (Blueprint $table) use ($hasForeignKey) {
            if (Schema::hasIndex('programmingchanges', ['action', 'created_at'])) {
                $table->dropIndex(['action', 'created_at']);
            }

            if (Schema::hasColumn('programmingchanges', 'change_batch_id')) {
                $hasForeignKey ? $table->dropConstrainedForeignId('change_batch_id') : $table->dropColumn('change_batch_id');
            }

            if (Schema::hasColumn('programmingchanges', 'type')) {
                $table->dropColumn('type');
            }
        });
    }
};
