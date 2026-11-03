<?php

use App\Models\Profile;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Avance 07: perfiles de acceso y permisos por módulo. Se puede repetir sin riesgo (MySQL no deshace los cambios de
 * estructura si algo falla a mitad): cada paso comprueba antes si ya se hizo.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('profiles')) {
            Schema::create('profiles', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100)->unique();
                $table->text('description')->nullable();
                // El perfil de administrador lo puede todo: sus permisos no se guardan ni se restringen.
                $table->boolean('is_admin')->default(false);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('profile_permissions')) {
            Schema::create('profile_permissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('profile_id')->constrained('profiles')->cascadeOnDelete();
                $table->string('permission', 80); // clave del catálogo (App\Support\Permissions): «colors.view»
                $table->unique(['profile_id', 'permission']);
            });
        }

        if (! Schema::hasTable('user_permissions')) {
            Schema::create('user_permissions', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('permission', 80);
                // Ajuste sobre el perfil del usuario: true = permiso añadido, false = permiso quitado.
                $table->boolean('granted')->default(true);
                $table->unique(['user_id', 'permission']);
            });
        }

        if (! Schema::hasColumn('users', 'profile_id')) {
            Schema::table('users', function (Blueprint $table) {
                // Perfil de las cuentas de sistema; el personal operativo no lo tiene.
                $table->foreignId('profile_id')->nullable()->after('usertype_id')
                    ->constrained('profiles')->restrictOnDelete();
            });
        }

        DB::transaction(function () {
            Profile::ensureDefaults();

            // Hasta ahora toda cuenta de sistema (sin tipo de personal) era administradora: lo sigue siendo.
            User::query()->whereNull('usertype_id')->whereNull('profile_id')
                ->update(['profile_id' => Profile::administrator()->id]);
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'profile_id')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropConstrainedForeignId('profile_id');
            });
        }

        Schema::dropIfExists('user_permissions');
        Schema::dropIfExists('profile_permissions');
        Schema::dropIfExists('profiles');
    }
};
