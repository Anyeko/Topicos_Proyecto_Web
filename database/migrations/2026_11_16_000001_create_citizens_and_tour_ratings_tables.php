<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Avance 09 (app del ciudadano): los vecinos se registran solos desde la app con su zona y pueden calificar el recorrido que pasó
     * por ella. Los ciudadanos NO son «usuarios» del sistema (esos son el personal y las cuentas del panel, con contratos, asistencia y
     * permisos): tienen su propia tabla. Cada paso es idempotente (en MySQL/MariaDB un cambio de estructura no se deshace si algo falla).
     */
    public function up(): void
    {
        if (! Schema::hasTable('citizens')) {
            Schema::create('citizens', function (Blueprint $table) {
                $table->id();
                $table->string('dni', 8)->unique();
                $table->string('name', 100);
                $table->string('lastname', 100);
                $table->string('email')->unique();
                $table->string('password');
                // La zona donde vive (la que sigue). Si la zona se elimina el ciudadano queda sin zona y la app le pide elegir otra.
                $table->foreignId('zone_id')->nullable()->constrained('zones')->nullOnDelete();
                $table->boolean('status')->default(true);
                $table->timestamps();
            });
        }

        // La calificación que un ciudadano le pone a un recorrido finalizado de su zona: de 1 a 5 estrellas y un comentario opcional.
        if (! Schema::hasTable('tour_ratings')) {
            Schema::create('tour_ratings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();
                $table->foreignId('citizen_id')->constrained('citizens')->cascadeOnDelete();
                $table->unsignedTinyInteger('stars');
                $table->string('comment', 300)->nullable();
                $table->timestamps();

                // Un ciudadano califica una sola vez cada recorrido (si vuelve a enviarla, se actualiza).
                $table->unique(['tour_id', 'citizen_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tour_ratings');
        Schema::dropIfExists('citizens');
    }
};
