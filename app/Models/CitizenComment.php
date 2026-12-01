<?php

namespace App\Models;

use App\Http\Resources\Api\ApiParts;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Un comentario de un vecino desde la app: texto, hasta {@see self::MAX_IMAGES} fotos y, si el vecino lo decide, su ubicación al escribirlo
 * (latitud, longitud y precisión del GPS). Para evitar el spam cada vecino puede enviar a lo
 * más {@see self::HOURLY_LIMIT} en la última hora. La municipalidad les hace seguimiento (pendiente, en revisión, atendido) desde el panel.
 */
class CitizenComment extends Model
{
    public const PENDING = 'pending';
    public const REVIEWING = 'reviewing';
    public const ATTENDED = 'attended';

    public const STATUSES = [self::PENDING => 'Pendiente', self::REVIEWING => 'En revisión', self::ATTENDED => 'Atendido'];

    /** Comentarios que un vecino puede enviar en la última hora. */
    public const HOURLY_LIMIT = 5;

    public const MIN_BODY = 5;
    public const MAX_BODY = 1000;
    public const MAX_IMAGES = 3;
    public const MAX_IMAGE_KB = 4096;

    protected $fillable = [
        'citizen_id', 'zone_id', 'programming_id', 'tour_id', 'body', 'context', 'status', 'reviewed_by', 'reviewed_at', 'client_uuid',
        'latitude', 'longitude', 'location_accuracy',
    ];

    protected static function booted(): void
    {
        static::deleting(function (self $comment) {
            Storage::disk('local')->delete($comment->images->pluck('path')->all());
        });
    }

    protected function casts(): array
    {
        return ['context' => 'array', 'reviewed_at' => 'datetime'];
    }

    public function citizen(): BelongsTo
    {
        return $this->belongsTo(Citizen::class);
    }

    public function zone(): BelongsTo
    {
        return $this->belongsTo(Zone::class);
    }

    public function programming(): BelongsTo
    {
        return $this->belongsTo(Programming::class);
    }

    public function tour(): BelongsTo
    {
        return $this->belongsTo(Tour::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function images(): HasMany
    {
        return $this->hasMany(CitizenCommentImage::class);
    }

    public function getStatusLabelAttribute(): string
    {
        return self::STATUSES[$this->status] ?? $this->status;
    }

    /**
     * Cuántos comentarios lleva el vecino en la última hora y cuándo podrá enviar otro si ya llegó al límite (la hora en que el más
     * antiguo de esa ventana sale de ella).
     *
     * @return array{limit: int, used: int, remaining: int, resets_at: string|null, retry_after: int|null}
     */
    public static function quota(Citizen $citizen): array
    {
        $recent = static::query()->where('citizen_id', $citizen->id)->where('created_at', '>', now()->subHour())
            ->orderBy('created_at')->orderBy('id')->get(['id', 'created_at']);

        $used = $recent->count();
        $remaining = max(0, self::HOURLY_LIMIT - $used);
        $resetsAt = $remaining === 0 ? $recent->values()[$used - self::HOURLY_LIMIT]->created_at->copy()->addHour() : null;

        return [
            'limit' => self::HOURLY_LIMIT,
            'used' => $used,
            'remaining' => $remaining,
            'resets_at' => $resetsAt ? ApiParts::instant($resetsAt) : null,
            'retry_after' => $resetsAt ? max(1, (int) ceil(now()->diffInSeconds($resetsAt, false))) : null,
        ];
    }

    /** ¿El vecino adjuntó su ubicación a este comentario? */
    public function hasLocation(): bool
    {
        return $this->latitude !== null && $this->longitude !== null;
    }

    /**
     * Lo que ve el vecino de su comentario: sin los datos del personal ni de la programación. Las fotos van solo con su número: el
     * archivo se pide aparte (están en un disco privado y solo su dueño las abre).
     */
    public function toApi(): array
    {
        return [
            'id' => $this->id,
            'body' => $this->body,
            'status' => $this->status,
            'status_label' => $this->status_label,
            'created_at' => ApiParts::instant($this->created_at),
            'images_count' => $this->images_count ?? $this->images->count(),
            'images' => $this->images->map(fn (CitizenCommentImage $image) => ['id' => $image->id])->values()->all(),
            'location' => $this->hasLocation() ? [
                'latitude' => (float) $this->latitude,
                'longitude' => (float) $this->longitude,
                'accuracy' => $this->location_accuracy,
            ] : null,
        ];
    }
}
