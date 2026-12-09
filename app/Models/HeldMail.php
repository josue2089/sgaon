<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/** #616: correo en cola que no salió porque el envío estaba en pausa. */
class HeldMail extends Model
{
    use MassPrunable;

    protected $fillable = ['mailable', 'recipients', 'payload', 'released_at'];

    /** #635: los ya enviados hace más de 30 días. Los pendientes no se borran nunca. */
    public function prunable(): Builder
    {
        return static::query()->whereNotNull('released_at')->where('released_at', '<', now()->subDays(30));
    }

    protected function casts(): array
    {
        return [
            'recipients' => 'array',
            'released_at' => 'datetime',
        ];
    }
}
