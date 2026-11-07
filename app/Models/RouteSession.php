<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class RouteSession extends Model
{
    public const IN_PROGRESS = 'en_curso';
    public const COMPLETED = 'completado';

    protected $fillable = [
        'programming_id', 'status', 'started_at', 'finished_at',
        'start_latitude', 'start_longitude', 'end_latitude', 'end_longitude', 'observation',
    ];

    protected $casts = [
        'started_at' => 'datetime', 'finished_at' => 'datetime',
        'start_latitude' => 'float', 'start_longitude' => 'float',
        'end_latitude' => 'float', 'end_longitude' => 'float',
    ];

    public function programming(): BelongsTo { return $this->belongsTo(Programming::class); }
    public function points(): HasMany { return $this->hasMany(RoutePoint::class)->orderBy('sequence'); }
}
