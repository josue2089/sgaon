<?php

namespace App\Mail\Middleware;

use App\Mail\QueuedMailable;
use App\Support\OutboundMail;
use Illuminate\Mail\SendQueuedMailable;
use Illuminate\Support\Facades\Log;

/** #616: con el envío en pausa, el correo no llega al proveedor. Se guarda o se descarta según su tipo. */
class HoldWhenOutboundPaused
{
    public function handle(SendQueuedMailable $job, callable $next): mixed
    {
        $mailable = $job->mailable;
        if (! $mailable instanceof QueuedMailable || ! OutboundMail::paused()) {
            return $next($job);
        }

        if ($mailable->holdWhilePaused()) {
            OutboundMail::hold($mailable);
            Log::info('Correo en pausa: guardado para enviarlo después', ['mailable' => $mailable::class]);
        } else {
            $mailable->discardedWhilePaused();
            Log::info('Correo en pausa: descartado (se genera de nuevo)', ['mailable' => $mailable::class]);
        }

        return null;
    }
}
