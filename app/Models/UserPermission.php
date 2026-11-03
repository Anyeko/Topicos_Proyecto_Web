<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Ajuste individual de un usuario sobre los permisos de su perfil: «granted» = true añade un permiso que el perfil
 * no da; false se lo quita. Lo demás lo hereda del perfil.
 */
class UserPermission extends Model
{
    protected $table = 'user_permissions';

    public $timestamps = false;

    protected $fillable = ['user_id', 'permission', 'granted'];

    protected function casts(): array
    {
        return ['granted' => 'boolean'];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
