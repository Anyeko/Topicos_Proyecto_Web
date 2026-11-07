<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('route_sessions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('programming_id')->unique()->constrained('programmings')->restrictOnDelete();
            $table->string('status', 16)->default('en_curso');
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->decimal('start_latitude', 10, 7)->nullable();
            $table->decimal('start_longitude', 10, 7)->nullable();
            $table->decimal('end_latitude', 10, 7)->nullable();
            $table->decimal('end_longitude', 10, 7)->nullable();
            $table->string('observation', 500)->nullable();
            $table->timestamps();
            $table->index(['status', 'started_at']);
        });

        Schema::create('route_points', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_session_id')->constrained('route_sessions')->cascadeOnDelete();
            $table->dateTime('recorded_at');
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->decimal('accuracy', 8, 2)->nullable();
            $table->decimal('speed', 8, 2)->nullable();
            $table->decimal('heading', 8, 2)->nullable();
            $table->unsignedInteger('sequence');
            $table->index(['route_session_id', 'sequence']);
            $table->unique(['route_session_id', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_points');
        Schema::dropIfExists('route_sessions');
    }
};
