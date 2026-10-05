<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // "name" pasa a guardar solo los nombres; los apellidos van aparte.
            $table->string('lastname')->nullable()->after('name');
            $table->string('phone', 9)->nullable()->after('email');
            // Personal inactivo: no se le puede contratar ni puede marcar asistencia.
            $table->boolean('status')->default(true)->after('usertype_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['lastname', 'phone', 'status']);
        });
    }
};
