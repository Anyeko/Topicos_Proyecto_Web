<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Asistencia diaria del personal (una por persona y día). */
class Attendance extends Model
{
    public const SOURCE_WEB = 'web';
    public const SOURCE_MANUAL = 'manual';
    public const SOURCE_BIOMETRIC = 'biometric';

    public const SOURCES = [
        self::SOURCE_WEB => 'Marcación web',
        self::SOURCE_MANUAL => 'Registro manual',
        self::SOURCE_BIOMETRIC => 'Biométrico',
    ];

    protected $fillable = ['user_id', 'date', 'check_in', 'check_out', 'source', 'notes'];

    protected $casts = ['date' => 'date:Y-m-d'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function getCheckInShortAttribute(): string
    {
        return substr($this->check_in, 0, 5);
    }

    public function getCheckOutShortAttribute(): ?string
    {
        return $this->check_out ? substr($this->check_out, 0, 5) : null;
    }

    public function getSourceLabelAttribute(): string
    {
        return self::SOURCES[$this->source] ?? $this->source;
    }
}
