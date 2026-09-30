<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Turno de trabajo (mañana, tarde, noche). */
class Schedule extends Model
{
    protected $table = 'schedules';

    protected $fillable = ['name', 'time_start', 'time_end', 'description'];

    public function getTimeStartShortAttribute(): string
    {
        return substr($this->time_start, 0, 5);
    }

    public function getTimeEndShortAttribute(): string
    {
        return substr($this->time_end, 0, 5);
    }
}
