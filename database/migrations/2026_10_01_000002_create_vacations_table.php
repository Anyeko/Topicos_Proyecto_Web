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
            $table->unsignedSmallInteger('year'); // año al que se imputan los días (año de inicio)
            $table->date('start_date');
            $table->date('end_date');
            $table->unsignedTinyInteger('days'); // días calendario del periodo
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'year']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vacations');
    }
};
