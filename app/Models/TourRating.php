<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** La calificación (de 1 a 5 estrellas, con un comentario opcional) que un ciudadano le pone a un recorrido finalizado de su zona. */
class TourRating extends Model
{
    public const MIN_STARS = 1;

    public const MAX_STARS = 5;

    protected $fillable = ['tour_id', 'citizen_id', 'stars', 'comment'];

    protected $casts = ['stars' => 'integer'];

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function citizen(): BelongsTo
    {
        return $this->belongsTo(Citizen::class);
    }
}
