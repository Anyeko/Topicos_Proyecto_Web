<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Ajustes según la guía del Avance 01:
 * - El código del modelo es obligatorio y único.
 * - Los vehículos registran capacidad de combustible (L) y de compactación (Tn).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Los modelos existentes sin código reciben uno (NOMBRE-Mar) antes de exigirlo.
        $taken = DB::table('brandmodels')->whereNotNull('code')->where('code', '!=', '')->pluck('code')->all();

        DB::table('brandmodels')
            ->join('brands', 'brands.id', '=', 'brandmodels.brand_id')
            ->where(fn ($query) => $query->whereNull('brandmodels.code')->orWhere('brandmodels.code', ''))
            ->select('brandmodels.id', 'brandmodels.name', 'brands.name as brand')
            ->orderBy('brandmodels.id')
            ->get()
            ->each(function ($model) use (&$taken) {
                $code = Str::upper(Str::slug($model->name)) . '-' . Str::substr(Str::slug($model->brand), 0, 3);

                if (in_array($code, $taken, true)) {
                    $code .= '-' . $model->id;
                }

                $taken[] = $code;
                DB::table('brandmodels')->where('id', $model->id)->update(['code' => $code]);
            });

        Schema::table('brandmodels', function (Blueprint $table) {
            $table->string('code', 30)->nullable(false)->change();
        });

        Schema::table('brandmodels', function (Blueprint $table) {
            $table->unique('code');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->decimal('fuel_capacity', 8, 2)->default(0)->after('load_capacity'); // litros
            $table->decimal('compaction_capacity', 8, 2)->default(0)->after('fuel_capacity'); // toneladas
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['fuel_capacity', 'compaction_capacity']);
        });

        Schema::table('brandmodels', function (Blueprint $table) {
            $table->dropUnique(['code']);
        });

        Schema::table('brandmodels', function (Blueprint $table) {
            $table->string('code', 30)->nullable()->change();
        });
    }
};
