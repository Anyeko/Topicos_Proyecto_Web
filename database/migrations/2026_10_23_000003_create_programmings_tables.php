<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Una fila por día programado: zona, turno, vehículo y el personal que sale ese día.
        Schema::create('programmings', function (Blueprint $table) {
            $table->id();
            $table->date('date');
            // El grupo es solo la plantilla de origen: si se elimina, las programaciones ya creadas se conservan.
            $table->foreignId('staffgroup_id')->nullable()->constrained('staffgroups')->nullOnDelete();
            $table->foreignId('zone_id')->constrained('zones')->restrictOnDelete();
            $table->foreignId('schedule_id')->constrained('schedules')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->foreignId('driver_id')->constrained('users')->restrictOnDelete();
            $table->string('status', 12)->default('programado'); // programado | finalizado
            $table->text('notes')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();

            $table->index('date');
            $table->index(['date', 'schedule_id']);
        });

        Schema::create('programmingassistants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programming_id')->constrained('programmings')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('position');

            $table->unique(['programming_id', 'user_id']);
            $table->index('user_id');
        });

        // Historial de cambios de cada programación (quién, cuándo y qué cambió).
        Schema::create('programmingchanges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programming_id')->constrained('programmings')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('action', 12); // creada | modificada | finalizada
            $table->json('changes')->nullable(); // [{label, from, to}]
            $table->timestamps();

            $table->index('programming_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('programmingchanges');
        Schema::dropIfExists('programmingassistants');
        Schema::dropIfExists('programmings');
    }
};
