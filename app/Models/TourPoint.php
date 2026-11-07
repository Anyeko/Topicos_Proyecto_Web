<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una posición del vehículo registrada por la app durante un recorrido. */
class TourPoint extends Model
{
    public $timestamps = false;

    protected $table = 'tourpoints';

    /** La marca de tiempo de la captura lleva milisegundos (la columna es datetime(3)). */
    protected $dateFormat = 'Y-m-d H:i:s.v';

    protected $fillable = ['tour_id', 'latitude', 'longitude', 'accuracy', 'speed', 'recorded_at'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'accuracy' => 'float',
        'speed' => 'float',
        'recorded_at' => 'datetime',
    ];

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }
}
