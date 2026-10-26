<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Motivos de cambio predefinidos: los define el usuario (no están en el código) y se eligen al modificar una programación.
        Schema::create('changereasons', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->string('description', 255)->nullable();
            $table->boolean('status')->default(true); // los inactivos ya no se ofrecen al modificar una programación
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changereasons');
    }
};
