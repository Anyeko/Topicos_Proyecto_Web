<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un vértice del perímetro de una zona. */
class ZoneCoord extends Model
{
    protected $table = 'zonecoords';

    protected $fillable = ['zone_id', 'latitude', 'longitude', 'position'];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }
}
