<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Resumen diario de pendientes para un admin (mismo cálculo que el panel "Pendientes de hoy"). */
class DailyPendingMail extends QueuedMailable
{
    /**
     * @param  array<int, array{key: string, label: string, hint: string, count: int, url: string, action: string, tone: string}>  $items
     */
    public function __construct(public User $user, public array $items, public string $scopeLabel)
    {
    }

    /** #616: es diario; con el envío en pausa se descarta y se genera de nuevo. */
    public function holdWhilePaused(): bool
    {
        return false;
    }

    public function envelope(): Envelope
    {
        $total = collect($this->items)->sum('count');

        return new Envelope(subject: "Pendientes de hoy en ON English ({$total})");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.daily-pending');
    }
}
