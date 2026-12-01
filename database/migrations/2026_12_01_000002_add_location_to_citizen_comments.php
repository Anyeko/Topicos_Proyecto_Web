<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * La ubicación que el vecino decide adjuntar a su comentario (opcional): dónde estaba al escribirlo y con qué precisión (metros) la
     * dio el GPS de su teléfono. Cada paso es idempotente (en MySQL/MariaDB un cambio de estructura no se deshace si algo falla).
     */
    public function up(): void
    {
        if (! Schema::hasColumn('citizen_comments', 'latitude')) {
            Schema::table('citizen_comments', function (Blueprint $table) {
                $table->decimal('latitude', 10, 7)->nullable()->after('context');
            });
        }

        if (! Schema::hasColumn('citizen_comments', 'longitude')) {
            Schema::table('citizen_comments', function (Blueprint $table) {
                $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
            });
        }

        if (! Schema::hasColumn('citizen_comments', 'location_accuracy')) {
            Schema::table('citizen_comments', function (Blueprint $table) {
                $table->unsignedSmallInteger('location_accuracy')->nullable()->after('longitude');
            });
        }
    }

    public function down(): void
    {
        foreach (['location_accuracy', 'longitude', 'latitude'] as $column) {
            if (Schema::hasColumn('citizen_comments', $column)) {
                Schema::table('citizen_comments', fn (Blueprint $table) => $table->dropColumn($column));
            }
        }
    }
};
