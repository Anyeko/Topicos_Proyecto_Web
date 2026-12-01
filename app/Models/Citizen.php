<?php

namespace App\Models;

use Database\Factories\CitizenFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * Vecino que usa la app móvil como ciudadano: se registra solo, elige la zona donde vive y consulta los recorridos de esa zona (en
 * vivo y pasados) y los califica. No es un usuario del sistema (esos son el personal y las cuentas del panel): entra con un token de
 * Sanctum, igual que el conductor, pero a otra parte de la API.
 */
class Citizen extends Authenticatable
{
    use HasApiTokens;

    /** @use HasFactory<CitizenFactory> */
    use HasFactory;

    protected $fillable = ['dni', 'name', 'lastname', 'email', 'password', 'zone_id', 'status'];

    protected $hidden = ['password'];

    protected function casts(): array
    {
        return ['password' => 'hashed', 'status' => 'boolean'];
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function ratings(): HasMany
    {
        return $this->hasMany(TourRating::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(CitizenComment::class);
    }

    /** Los teléfonos donde el vecino tiene la sesión abierta (a donde llegan las notificaciones push). */
    public function deviceTokens(): HasMany
    {
        return $this->hasMany(DeviceToken::class);
    }

    /** Su aviso «avísame cuando el camión se acerque», si lo activó hoy. */
    public function truckAlert(): HasOne
    {
        return $this->hasOne(TruckAlert::class);
    }

    public function getFullNameAttribute(): string
    {
        return trim($this->name . ' ' . $this->lastname);
    }
}
