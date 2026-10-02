<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Vehicle extends Model
{
    public const STATUS_INACTIVE = 0;
    public const STATUS_AVAILABLE = 1;
    public const STATUS_MAINTENANCE = 2;

    public const STATUSES = [
        self::STATUS_AVAILABLE => 'Disponible',
        self::STATUS_MAINTENANCE => 'En mantenimiento',
        self::STATUS_INACTIVE => 'Inactivo',
    ];

    protected $fillable = [
        'name', 'code', 'plate', 'year', 'occupant_capacity', 'load_capacity', 'fuel_capacity',
        'compaction_capacity', 'description', 'status', 'brand_id', 'model_id', 'type_id', 'color_id',
    ];

    public function brand(): BelongsTo
    {
        return $this->belongsTo(Brand::class, 'brand_id');
    }

    public function model(): BelongsTo
    {
        return $this->belongsTo(BrandModel::class, 'model_id');
    }

    public function type(): BelongsTo
    {
        return $this->belongsTo(VehicleType::class, 'type_id');
    }

    public function color(): BelongsTo
    {
        return $this->belongsTo(VehicleColor::class, 'color_id');
    }

    public function images(): HasMany
    {
        return $this->hasMany(VehicleImage::class, 'vehicle_id');
    }

    public function profileImage(): HasOne
    {
        return $this->hasOne(VehicleImage::class, 'vehicle_id')->where('profile', true);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? 'Desconocido';
    }

    public function getProfileImageUrlAttribute(): string
    {
        $image = $this->profileImage ?? $this->images->first();

        return $image ? $image->url : asset('images/no_logo.svg');
    }
}
