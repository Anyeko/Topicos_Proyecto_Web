<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usertypes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100)->unique();
            $table->text('description')->nullable();
            $table->boolean('protected')->default(false); // funciones predefinidas: no se pueden eliminar
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('usertypes');
    }
};
