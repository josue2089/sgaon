<?php

namespace App\Support;

use App\Models\HeldMail;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * #634: estado del correo y de la cola en las últimas horas: trabajos fallidos por tipo, el error más
 * repetido, si el envío está en pausa (#616) y cuántos correos esperan. Lo usan el panel y el aviso diario.
 */
final class QueueHealth
{
    /**
     * @return array{hours: int, failed: int, by_type: array<string, int>, top_error: ?string, paused: bool, held: int, has_problems: bool}
     */
    public static function summary(int $hours = 24): array
    {
        $failed = DB::table(config('queue.failed.table', 'failed_jobs'))
            ->where('failed_at', '>=', now()->subHours($hours))
            ->get(['payload', 'exception']);

        $byType = $failed->countBy(fn ($job) => self::typeOf((string) $job->payload))->sortDesc()->all();
        $topError = $failed->countBy(fn ($job) => self::errorOf((string) $job->exception))->sortDesc()->keys()->first();
        $paused = OutboundMail::paused();

        return [
            'hours' => $hours,
            'failed' => $failed->count(),
            'by_type' => $byType,
            'top_error' => $topError,
            'paused' => $paused,
            'held' => HeldMail::query()->whereNull('released_at')->count(),
            'has_problems' => $failed->isNotEmpty() || $paused,
        ];
    }

    /** Nombre corto del correo o trabajo (PaymentReceiptMail, SendQueuedNotifications…). */
    public static function typeOf(string $payload): string
    {
        $data = json_decode($payload, true) ?: [];
        $command = (string) ($data['data']['command'] ?? '');
        if (preg_match('/App\\\\(?:Mail|Jobs|Notifications)\\\\([A-Za-z0-9_]+)/', $command, $match)) {
            return $match[1];
        }

        return class_basename((string) ($data['displayName'] ?? 'Desconocido'));
    }

    /** Primera línea del error, sin la traza ni datos largos. */
    public static function errorOf(string $exception): string
    {
        $line = trim(Str::before($exception, "\n"));
        $line = preg_replace('/^[A-Za-z0-9_\\\\]+:\s*/', '', $line) ?? $line;
        $line = Str::before($line, ' in /');

        return Str::limit($line, 160);
    }
}
