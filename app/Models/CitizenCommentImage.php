<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Una foto de un comentario. Se guarda en un disco privado y solo el panel la entrega, a quien tiene permiso. */
class CitizenCommentImage extends Model
{
    protected $fillable = ['citizen_comment_id', 'path'];

    public function comment(): BelongsTo
    {
        return $this->belongsTo(CitizenComment::class, 'citizen_comment_id');
    }
}
