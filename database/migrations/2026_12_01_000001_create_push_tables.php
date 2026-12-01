<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Notificaciones push a la app del vecino (Firebase). Cada paso es idempotente (en MySQL/MariaDB un cambio de estructura no se
     * deshace si algo falla).
     *
     * - device_tokens: el identificador que Firebase le da a cada teléfono con la app instalada. Con él se le envía la notificación.
     * - truck_alerts: «avísame cuando el camión se acerque». Guarda la casa del vecino REDONDEADA a unos 100 m (nunca la exacta), a cuántos
     *   metros quiere el aviso y la última distancia medida (para saber si el camión se acerca o se aleja). Vale solo el día en que se
     *   activa y se borra al cerrar sesión.
     */
    public function up(): void
    {
        if (! Schema::hasTable('device_tokens')) {
            Schema::create('device_tokens', function (Blueprint $table) {
                $table->id();
                $table->foreignId('citizen_id')->constrained('citizens')->cascadeOnDelete();
                // Un mismo teléfono pertenece a una sola cuenta a la vez: si otra persona inicia sesión en él, el token pasa a ella.
                $table->string('token', 512)->unique();
                $table->string('platform', 20)->default('android');
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('truck_alerts')) {
            Schema::create('truck_alerts', function (Blueprint $table) {
                $table->id();
                // Un solo aviso por vecino: si lo activa otra vez, se reemplaza.
                $table->foreignId('citizen_id')->unique()->constrained('citizens')->cascadeOnDelete();
                $table->foreignId('zone_id')->constrained('zones')->cascadeOnDelete();
                $table->decimal('latitude', 9, 6);
                $table->decimal('longitude', 9, 6);
                $table->unsignedSmallInteger('radius_m');
                $table->date('valid_on');
                $table->unsignedInteger('last_distance_m')->nullable();
                $table->timestamp('notified_at')->nullable();
                $table->timestamps();

                // Lo que se consulta con cada lote de puntos del camión: los avisos de hoy de una zona que todavía no avisaron.
                $table->index(['zone_id', 'valid_on']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('truck_alerts');
        Schema::dropIfExists('device_tokens');
    }
};
