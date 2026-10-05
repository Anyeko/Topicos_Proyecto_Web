<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('schedule_id')->nullable()->constrained('schedules')->restrictOnDelete();
            $table->dateTime('marked_at');
            $table->string('type', 10)->nullable(); // entrada | salida; nulo si el estado es ausente
            $table->string('status', 10)->default('presente'); // presente | ausente
            $table->text('notes')->nullable();
            $table->string('source', 10)->default('admin'); // admin | marcacion
            $table->timestamps();

            $table->index(['user_id', 'marked_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendances');
    }
};
