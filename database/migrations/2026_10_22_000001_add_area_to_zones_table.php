<?php

use App\Support\ZoneGeometry;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Área de la zona en km². El formulario la calcula al dibujar el perímetro, pero el usuario puede ajustarla sin
     * que cambie el dibujo, por eso se guarda como un dato propio y no se deduce siempre de las coordenadas.
     */
    public function up(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            $table->decimal('area_km2', 12, 4)->nullable()->after('avg_waste');
        });

        // Las zonas que ya existen reciben el área calculada de sus coordenadas.
        foreach (DB::table('zones')->pluck('id') as $id) {
            $points = DB::table('zonecoords')->where('zone_id', $id)->orderBy('position')->get(['latitude', 'longitude'])
                ->map(fn ($c) => [(float) $c->latitude, (float) $c->longitude])->all();

            if (count($points) >= 3) {
                DB::table('zones')->where('id', $id)->update(['area_km2' => round(ZoneGeometry::areaKm2($points), 4)]);
            }
        }
    }

    public function down(): void
    {
        Schema::table('zones', function (Blueprint $table) {
            $table->dropColumn('area_km2');
        });
    }
};
