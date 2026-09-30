<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Función del personal (conductor, ayudante, ...). */
class UserType extends Model
{
    public const DRIVER = 'Conductor';
    public const ASSISTANT = 'Ayudante';

    protected $table = 'usertypes';

    protected $fillable = ['name', 'description', 'protected'];

    protected $casts = ['protected' => 'boolean'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'usertype_id');
    }
}
