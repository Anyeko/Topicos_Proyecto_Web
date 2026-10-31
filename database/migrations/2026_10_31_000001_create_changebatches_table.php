<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Un cambio masivo: lo que se pidió una sola vez (rango, zonas, qué se cambia, por qué) y cuántas programaciones tocó.
        // Cada programación afectada guarda su propio cambio en «programmingchanges» y apunta a este lote.
        Schema::create('changebatches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('type', 12); // schedule | vehicle | driver | assistant
            $table->date('date_from');
            $table->date('date_to');
            $table->json('zones')->nullable(); // nombres de las zonas elegidas; nulo = todas
            $table->string('old_label');
            $table->string('new_label');
            $table->string('reason', 100)->nullable(); // el nombre del motivo tal como era en ese momento
            $table->text('description')->nullable();
            $table->unsignedInteger('affected')->default(0);
            $table->unsignedInteger('skipped')->default(0);
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('changebatches');
    }
};
