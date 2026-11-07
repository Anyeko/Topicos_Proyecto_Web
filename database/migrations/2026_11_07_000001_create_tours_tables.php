<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Recorrido que el conductor hace con la app móvil: nace al iniciarlo (con la programación del día) y se cierra al
        // finalizarlo. Hay uno por programación. Cada paso es idempotente (en MySQL/MariaDB un cambio de estructura no se deshace
        // si algo falla a mitad de camino).
        if (! Schema::hasTable('tours')) {
            Schema::create('tours', function (Blueprint $table) {
                $table->id();
                // Si se elimina la programación (solo es posible antes de iniciar el recorrido) se va con ella.
                $table->foreignId('programming_id')->unique()->constrained('programmings')->cascadeOnDelete();
                // Quien lo inició (el conductor de la programación en ese momento).
                $table->foreignId('driver_id')->constrained('users')->restrictOnDelete();
                $table->dateTime('started_at');
                $table->dateTime('finished_at')->nullable();
                $table->string('observation', 500)->nullable();
                $table->unsignedInteger('distance_m')->default(0);
                $table->timestamps();

                $table->index(['driver_id', 'finished_at']);
            });
        }

        // Coordenadas que envía la app cada pocos segundos. La marca de tiempo es la de la captura (con milisegundos): el par
        // (recorrido, instante) es único porque la app reintenta los lotes que no llegaron y no deben duplicarse.
        if (! Schema::hasTable('tourpoints')) {
            Schema::create('tourpoints', function (Blueprint $table) {
                $table->id();
                $table->foreignId('tour_id')->constrained('tours')->cascadeOnDelete();
                $table->decimal('latitude', 10, 7);
                $table->decimal('longitude', 10, 7);
                $table->float('accuracy')->nullable();
                $table->float('speed')->nullable();
                $table->dateTime('recorded_at', 3);

                $table->unique(['tour_id', 'recorded_at']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('tourpoints');
        Schema::dropIfExists('tours');
    }
};
