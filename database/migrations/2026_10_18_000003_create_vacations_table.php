<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vacations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->date('start_date');
            $table->date('end_date'); // se calcula: inicio + días solicitados - 1
            $table->unsignedSmallInteger('days');
            $table->string('status', 10)->default('pendiente'); // pendiente | aprobada | rechazada
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'start_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacations');
    }
};
