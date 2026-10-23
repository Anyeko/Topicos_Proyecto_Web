<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Grupo de personal: plantilla con turno, zona, vehículo, días de la semana y (opcional) conductor y ayudantes.
        Schema::create('staffgroups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('schedule_id')->constrained('schedules')->restrictOnDelete();
            $table->foreignId('zone_id')->constrained('zones')->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained('vehicles')->restrictOnDelete();
            $table->json('days'); // días de la semana en formato ISO: 1 = lunes ... 7 = domingo
            $table->foreignId('driver_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        Schema::create('staffgroupassistants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('staffgroup_id')->constrained('staffgroups')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->unsignedTinyInteger('position');

            $table->unique(['staffgroup_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staffgroupassistants');
        Schema::dropIfExists('staffgroups');
    }
};
