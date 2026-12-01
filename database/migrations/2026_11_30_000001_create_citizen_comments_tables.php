<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Comentarios de los vecinos desde la app (con fotos opcionales). Cada comentario guarda la zona del vecino, la programación y el
     * recorrido que había en ese momento y una copia de sus datos (conductor, vehículo, turno): si después se reprograma, el seguimiento
     * sigue mostrando lo que había cuando el vecino escribió. Cada paso es idempotente (en MySQL/MariaDB un cambio de estructura no se
     * deshace si algo falla).
     */
    public function up(): void
    {
        if (! Schema::hasTable('citizen_comments')) {
            Schema::create('citizen_comments', function (Blueprint $table) {
                $table->id();
                $table->foreignId('citizen_id')->constrained('citizens')->cascadeOnDelete();
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->foreignId('programming_id')->nullable()->constrained('programmings')->nullOnDelete();
                $table->foreignId('tour_id')->nullable()->constrained('tours')->nullOnDelete();
                $table->text('body');
                $table->json('context')->nullable();
                $table->string('status', 20)->default('pending');
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->uuid('client_uuid')->nullable();
                $table->timestamps();

                $table->index(['citizen_id', 'created_at']);
                $table->index(['zone_id', 'created_at']);
                $table->unique(['citizen_id', 'client_uuid']);
            });
        }

        if (! Schema::hasTable('citizen_comment_images')) {
            Schema::create('citizen_comment_images', function (Blueprint $table) {
                $table->id();
                $table->foreignId('citizen_comment_id')->constrained('citizen_comments')->cascadeOnDelete();
                $table->string('path');
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('citizen_comment_images');
        Schema::dropIfExists('citizen_comments');
    }
};
