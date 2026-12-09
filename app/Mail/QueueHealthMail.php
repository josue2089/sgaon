<?php

namespace App\Mail;

use App\Models\User;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * #634: aviso al administrador principal cuando fallan correos o trabajos de la cola.
 * No pasa por la cola: así sale aunque el envío de la cola esté en pausa o la cola esté detenida.
 */
class QueueHealthMail extends Mailable
{
    /** @param  array<string, mixed>  $summary */
    public function __construct(public User $user, public array $summary) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->summary['failed'] > 0
            ? 'Atención: '.$this->summary['failed'].' correos o tareas fallaron en las últimas '.$this->summary['hours'].' horas'
            : 'Atención: el envío de correos está en pausa');
    }

    public function content(): Content
    {
        return new Content(view: 'emails.queue-health', with: ['url' => route('data-health.index').'#correo-cola']);
    }
}
