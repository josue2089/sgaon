<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** #616: correo en cola que no salió porque el envío estaba en pausa. */
class HeldMail extends Model
{
    protected $fillable = ['mailable', 'recipients', 'payload', 'released_at'];

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'released_at' => 'datetime',
        ];
    }
}
