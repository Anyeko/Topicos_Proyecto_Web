<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('dni', 8)->nullable()->unique()->after('name');
            $table->date('birthdate')->nullable()->after('dni');
            $table->string('license', 20)->nullable()->unique()->after('birthdate');
            $table->string('address')->nullable()->after('license');
            // Nulo = cuenta de sistema (administrador); con valor = personal operativo.
            $table->foreignId('usertype_id')->nullable()->after('address')
                ->constrained('usertypes')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('usertype_id');
            $table->dropUnique(['dni']);
            $table->dropUnique(['license']);
            $table->dropColumn(['dni', 'birthdate', 'license', 'address']);
        });
    }
};
