<?php

namespace App\Support;

use App\Mail\QueuedMailable;
use App\Models\HeldMail;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;

/**
 * #616: pausa de los correos que salen por la cola, mientras el proveedor de correo no puede enviar.
 * Los avisos uno a uno se guardan en held_mails; los resúmenes y recordatorios diarios se descartan porque
 * se generan de nuevo. La pausa se activa con `mail:pause` o con MAIL_OUTBOUND_PAUSED=true en el .env.
 */
final class OutboundMail
{
    public const SETTING = 'mail_outbound_paused';

    public static function paused(): bool
    {
        return self::pausedByEnv() || SystemSetting::getValue(self::SETTING) === '1';
    }

    public static function pausedByEnv(): bool
    {
        return (bool) config('mail.outbound_paused', false);
    }

    public static function pause(): void
    {
        SystemSetting::putValue(self::SETTING, '1');
    }

    public static function unpause(): void
    {
        SystemSetting::putValue(self::SETTING, '0');
    }

    public static function hold(QueuedMailable $mailable): HeldMail
    {
        return HeldMail::query()->create([
            'mailable' => $mailable::class,
            'recipients' => collect($mailable->to)->pluck('address')->values()->all(),
            'payload' => serialize(clone $mailable),
        ]);
    }

    /** @return Collection<string, int> pendientes por clase */
    public static function pendingByType(?array $only = null): Collection
    {
        return self::pendingQuery($only)
            ->selectRaw('mailable, count(*) as total')
            ->groupBy('mailable')
            ->pluck('total', 'mailable')
            ->map(fn ($total) => (int) $total);
    }

    /**
     * Vuelve a poner en cola cada pendiente una sola vez: la fila se marca antes de encolar y solo
     * encola quien logró marcarla.
     *
     * @return array{queued: int, failed: int}
     */
    public static function release(?array $only = null): array
    {
        $queued = 0;
        $failed = 0;

        self::pendingQuery($only)->orderBy('id')->pluck('id')->each(function (int $id) use (&$queued, &$failed) {
            $claimed = HeldMail::query()->whereKey($id)->whereNull('released_at')->update(['released_at' => now()]);
            if ($claimed !== 1) {
                return;
            }

            try {
                $mailable = unserialize(HeldMail::query()->whereKey($id)->value('payload'));
                Mail::queue($mailable);
                $queued++;
            } catch (\Throwable $exception) {
                // No se pudo leer (por ejemplo, el registro ya no existe): se deja pendiente para revisarlo.
                HeldMail::query()->whereKey($id)->update(['released_at' => null]);
                report($exception);
                $failed++;
            }
        });

        return ['queued' => $queued, 'failed' => $failed];
    }

    private static function pendingQuery(?array $only)
    {
        return HeldMail::query()
            ->whereNull('released_at')
            ->when($only, fn ($query) => $query->whereIn('mailable', self::classNames($only)));
    }

    /** Acepta el nombre corto (PaymentReceiptMail) o el completo. */
    private static function classNames(array $names): array
    {
        return array_map(fn (string $name) => str_contains($name, '\\') ? ltrim($name, '\\') : 'App\\Mail\\'.$name, $names);
    }
}
