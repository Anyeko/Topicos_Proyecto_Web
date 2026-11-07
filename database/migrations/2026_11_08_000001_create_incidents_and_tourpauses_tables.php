<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Incidencias que el conductor reporta durante el recorrido (vía bloqueada, falla del vehículo...), con su ubicación y,
        // si la tomó, una foto. Cada paso es idempotente (en MySQL/MariaDB un cambio de estructura no se deshace si algo falla).
        if (! Schema::hasTable('incidents')) {
            Schema::create('incidents', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();
                $table->string('type', 30);
                $table->string('note', 300)->nullable();
                $table->decimal('latitude', 10, 7)->nullable();
                $table->decimal('longitude', 10, 7)->nullable();
                // Ruta de la foto dentro del disco privado; no es pública: el panel la entrega a quien tiene permiso.
                $table->string('photo_path')->nullable();
                // Lo genera la app al crear el reporte: si reintenta el envío (se cortó la conexión a medias), no se duplica.
                $table->uuid('client_uuid')->nullable();
                $table->dateTime('reported_at');
                $table->timestamps();

                $table->unique(['tour_id', 'client_uuid']);
                $table->index(['tour_id', 'reported_at']);
            });
        }

        // Pausas del recorrido (almuerzo, avería...). Una pausa abierta (sin «ended_at») es la que está en curso.
        if (! Schema::hasTable('tourpauses')) {
            Schema::create('tourpauses', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();
                $table->string('reason', 30);
                $table->dateTime('started_at');
                $table->dateTime('ended_at')->nullable();
                $table->timestamps();

                $table->index(['tour_id', 'ended_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tourpauses');
        Schema::dropIfExists('incidents');
    }
};
