<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // De dónde vino el movimiento: una programación individual o una masiva (el detalle del grupo los distingue).
        Schema::table('programmingchanges', function (Blueprint $table) {
            $table->string('origin', 10)->default('individual')->after('action');
        });
    }

    public function down(): void
    {
        Schema::table('programmingchanges', function (Blueprint $table) {
            $table->dropColumn('origin');
        });
    }
};
