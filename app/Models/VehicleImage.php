<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VehicleImage extends Model
{
    protected $table = 'vehicleimages';

    protected $fillable = ['image', 'profile', 'vehicle_id'];

    protected $casts = ['profile' => 'boolean'];

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    public function getUrlAttribute(): string
    {
        return asset('storage/' . $this->image);
    }
}
