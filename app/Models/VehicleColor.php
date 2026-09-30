<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class VehicleColor extends Model
{
    protected $table = 'vehiclecolors';

    protected $fillable = ['name', 'code', 'description'];

    public function vehicles(): HasMany
    {
        return $this->hasMany(Vehicle::class, 'color_id');
    }

    /** Código RGB decimal, por ejemplo "rgb(255, 0, 0)". */
    public function getRgbAttribute(): string
    {
        [$r, $g, $b] = sscanf($this->code, '#%02x%02x%02x');

        return "rgb($r, $g, $b)";
    }
}
