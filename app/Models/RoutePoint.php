<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RoutePoint extends Model
{
    public $timestamps = false;

    protected $fillable = ['route_session_id', 'recorded_at', 'latitude', 'longitude', 'accuracy', 'speed', 'heading', 'sequence'];
    protected $casts = ['recorded_at' => 'datetime', 'latitude' => 'float', 'longitude' => 'float', 'accuracy' => 'float', 'speed' => 'float', 'heading' => 'float'];
    public function routeSession(): BelongsTo { return $this->belongsTo(RouteSession::class); }
}
