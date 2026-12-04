<?php

namespace App\Console\Commands;

use App\Support\OutboundMail;
use Illuminate\Console\Command;

/** #616: quita la pausa y vuelve a poner en cola, una sola vez, los correos guardados. */
class ResumeOutboundMail extends Command
{
    protected $signature = 'mail:resume
        {--dry-run : Muestra los pendientes por tipo sin quitar la pausa ni enviar}
        {--only=* : Solo estos tipos (p. ej. PaymentReceiptMail); se puede repetir}
        {--discard : Borra los pendientes de los tipos elegidos en vez de enviarlos}';

    protected $description = 'Quita la pausa de correos y envía los que quedaron guardados.';

    public function handle(): int
    {
        $only = array_values(array_filter((array) $this->option('only'))) ?: null;
        $pending = OutboundMail::pendingByType($only);

        $this->line('Estado: '.(OutboundMail::paused() ? 'en pausa' : 'enviando').(OutboundMail::pausedByEnv() ? ' (MAIL_OUTBOUND_PAUSED=true en el .env)' : ''));
        $this->table(['Tipo', 'Pendientes'], $pending->map(fn (int $total, string $class) => [class_basename($class), $total])->values()->all());

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        if ($this->option('discard')) {
            if (! $only) {
                $this->error('Para descartar, indica los tipos con --only.');

                return self::FAILURE;
            }
            $deleted = \App\Models\HeldMail::query()->whereNull('released_at')
                ->whereIn('mailable', $pending->keys()->all())->delete();
            $this->info("Descartados: {$deleted}");

            return self::SUCCESS;
        }

        if (OutboundMail::pausedByEnv()) {
            $this->error('La pausa viene del .env (MAIL_OUTBOUND_PAUSED=true). Quítala allí y limpia la caché de config antes de reanudar.');

            return self::FAILURE;
        }

        OutboundMail::unpause();
        $result = OutboundMail::release($only);
        $this->info("Envío reanudado. En cola: {$result['queued']}".($result['failed'] ? ", no se pudieron leer: {$result['failed']}" : ''));

        return $result['failed'] ? self::FAILURE : self::SUCCESS;
    }
}
