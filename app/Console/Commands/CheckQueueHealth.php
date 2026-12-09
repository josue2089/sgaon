<?php

namespace App\Console\Commands;

use App\Mail\QueueHealthMail;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\QueueHealth;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

/** #634: avisa por correo al administrador principal si fallaron correos o tareas, una vez al día. */
class CheckQueueHealth extends Command
{
    public const LAST_SENT = 'queue_health_alert_date';

    protected $signature = 'system:check-queue-health {--hours=24 : Horas hacia atrás que se revisan}';

    protected $description = 'Avisa al administrador principal si fallaron correos o tareas de la cola, o si el envío está en pausa.';

    public function handle(): int
    {
        $summary = QueueHealth::summary(max(1, (int) $this->option('hours')));
        if (! $summary['has_problems']) {
            $this->info('Sin fallos ni pausa.');

            return self::SUCCESS;
        }

        $today = now()->toDateString();
        if (SystemSetting::getValue(self::LAST_SENT) === $today) {
            $this->info('El aviso de hoy ya se envió.');

            return self::SUCCESS;
        }

        $masters = User::query()
            ->where('role', User::ROLE_ADMIN)
            ->where('is_master', true)
            ->where(fn ($query) => $query->whereNull('status')->orWhere('status', '!=', 'inactive'))
            ->whereNotNull('email')
            ->get();

        $sent = 0;
        foreach ($masters as $master) {
            try {
                Mail::to($master->email)->send(new QueueHealthMail($master, $summary));
                $sent++;
            } catch (Throwable $exception) {
                // Si el proveedor no envía, el aviso sigue visible en el panel.
                Log::error('No se pudo enviar el aviso de la cola', ['error' => $exception->getMessage()]);
            }
        }

        if ($sent > 0) {
            SystemSetting::putValue(self::LAST_SENT, $today);
        }
        $this->info("Fallidos: {$summary['failed']}".($summary['paused'] ? ' · envío en pausa' : '')." · avisos enviados: {$sent}");

        return self::SUCCESS;
    }
}
