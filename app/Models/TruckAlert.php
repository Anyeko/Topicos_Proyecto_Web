<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * «Avísame cuando el camión se acerque»: el vecino elige a cuántos metros de su casa quiere la notificación. La casa se guarda
 * redondeada ({@see self::HOME_DECIMALS}, unos 100 m): alcanza para saber si el camión está cerca y no revela dónde vive exactamente.
 * Vale solo el día ({@see self::$valid_on}) en que se activa, avisa una sola vez ({@see self::$notified_at}) y solo cuando el camión se
 * ACERCA (la última distancia medida permite saber si va hacia la casa o se aleja).
 *
 * @property int $citizen_id
 * @property int $zone_id
 * @property float $latitude
 * @property float $longitude
 * @property int $radius_m
 * @property \Illuminate\Support\Carbon $valid_on
 * @property int|null $last_distance_m
 * @property \Illuminate\Support\Carbon|null $notified_at
 */
class TruckAlert extends Model
{
    /** A cuántos metros se puede pedir el aviso. El mínimo es 200 porque la casa se guarda con un margen de unos 100 m. */
    public const RADIUS_OPTIONS = [200, 300, 500, 1000];

    /** Decimales con que se guarda la casa: 3 son unos 110 m de latitud. */
    public const HOME_DECIMALS = 3;

    protected $fillable = ['citizen_id', 'zone_id', 'latitude', 'longitude', 'radius_m', 'valid_on', 'last_distance_m', 'notified_at'];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'radius_m' => 'integer',
        'valid_on' => 'date',
        'last_distance_m' => 'integer',
        'notified_at' => 'datetime',
    ];

    public function citizen(): BelongsTo
    {
        return $this->belongsTo(Citizen::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    /** ¿Sigue vigente hoy? El aviso de un día anterior ya no vale. */
    public function isValidToday(): bool
    {
        return $this->valid_on->toDateString() === now()->toDateString();
    }
}
