<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('code', 30)->unique();
            $table->string('plate', 10)->unique();
            $table->unsignedSmallInteger('year');
            $table->unsignedSmallInteger('occupant_capacity')->default(1);
            $table->decimal('load_capacity', 8, 2)->default(0); // toneladas
            $table->text('description')->nullable();
            $table->unsignedTinyInteger('status')->default(1); // 0 inactivo, 1 disponible, 2 en mantenimiento
            $table->foreignId('brand_id')->constrained('brands')->restrictOnDelete();
            $table->foreignId('model_id')->constrained('brandmodels')->restrictOnDelete();
            $table->foreignId('type_id')->constrained('vehicletypes')->restrictOnDelete();
            $table->foreignId('color_id')->constrained('vehiclecolors')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
