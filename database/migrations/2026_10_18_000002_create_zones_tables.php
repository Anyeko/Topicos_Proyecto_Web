<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->foreignId('department_id')->constrained('departments')->restrictOnDelete();
            $table->foreignId('province_id')->constrained('provinces')->restrictOnDelete();
            $table->foreignId('district_id')->constrained('districts')->restrictOnDelete();
            $table->text('description')->nullable();
            $table->decimal('avg_waste', 10, 2)->nullable(); // residuos promedio generados (kg por día)
            $table->boolean('status')->default(true);
            $table->timestamps();
        });

        // Vértices del perímetro, en el orden en que se dibujaron.
        Schema::create('zonecoords', function (Blueprint $table) {
            $table->id();
            $table->foreignId('zone_id')->constrained('zones')->cascadeOnDelete();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->index(['zone_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('zonecoords');
        Schema::dropIfExists('zones');
    }
};
