<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un permiso concedido a un perfil (la clave es la del catálogo: «colors.view»). */
class ProfilePermission extends Model
{
    protected $table = 'profile_permissions';

    public $timestamps = false;

    protected $fillable = ['profile_id', 'permission'];

    public function profile(): BelongsTo
    {
        return $this->belongsTo(Profile::class);
    }
}
