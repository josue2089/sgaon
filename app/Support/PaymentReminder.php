<?php

namespace App\Support;

use App\Mail\PaymentReminderMail;
use App\Models\Charge;
use App\Models\Student;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Recordatorio de pago por correo al alumno y sus representantes: un solo correo por destinatario con todas
 * las cuotas de sus alumnos. Lo usan el envío automático (finance:send-payment-reminders) y el envío manual
 * en lote desde Alumnos (#450, #543).
 *
 * last_reminder_sent_at lo guarda PaymentReminderMail cuando el correo sale. Mientras está en cola, una reserva
 * en caché por destinatario y cuota evita enviarla dos veces el mismo día; si el envío falla, se libera.
 */
final class PaymentReminder
{
    /** Días hacia adelante que cubre el recordatorio. */
    public const WINDOW_DAYS = 7;

    /** La ventana nunca es menor que el aviso más temprano configurado. */
    private static function windowDays(): int
    {
        return max([self::WINDOW_DAYS, ...array_map('intval', (array) config('finance.payment_reminder_days_before', []))]);
    }

    /** @return Collection<int, string> */
    public static function recipients(Charge $charge): Collection
    {
        return collect([
            $charge->student?->email,
            ...($charge->student?->representatives?->pluck('email')->all() ?? []),
        ])->filter(fn ($email) => filled($email))
            ->map(fn ($email) => mb_strtolower(trim((string) $email)))
            ->filter(fn (string $email) => $email !== '')
            ->unique()
            ->values();
    }

    /** Días que faltan para el vencimiento; negativo si ya venció. diffInDays devuelve decimales. */
    public static function daysUntilDue(Charge $charge): int
    {
        return (int) now()->startOfDay()->diffInDays($charge->due_date->copy()->startOfDay(), false);
    }

    public static function typeFor(Charge $charge): string
    {
        $days = self::daysUntilDue($charge);

        return $days < 0 ? 'overdue' : ($days === 0 ? 'due_today' : 'upcoming');
    }

    /**
     * ¿La cuota provoca un recordatorio hoy en el envío automático?
     * - Por vencer: los días configurados antes y el día del vencimiento.
     * - Vencida: cuando pasó el intervalo desde el último aviso que salió. Si el envío falló, la fecha no cambió
     *   y se intenta de nuevo al día siguiente.
     */
    public static function isDueToday(Charge $charge): bool
    {
        $days = self::daysUntilDue($charge);
        if ($days >= 0) {
            return $days === 0 || in_array($days, array_map('intval', (array) config('finance.payment_reminder_days_before', [7, 3, 1])), true);
        }

        $interval = max(1, (int) config('finance.overdue_reminder_interval_days', 7));
        $last = $charge->last_reminder_sent_at;
        if ($last) {
            return (int) $last->copy()->startOfDay()->diffInDays(now()->startOfDay()) >= $interval;
        }

        // Nunca avisada: en su ciclo, o desde el día siguiente a crearse.
        return -$days % $interval === 0 || $charge->created_at?->lt(now()->startOfDay());
    }

    /**
     * Cuotas con saldo vencidas o que vencen dentro de la ventana, sin recordatorio hoy.
     *
     * @param  list<int>|null  $studentIds
     * @return Collection<int, Charge>
     */
    public static function pendingCharges(?array $studentIds = null): Collection
    {
        return self::outstanding()
            ->when($studentIds !== null, fn (Builder $query) => $query->whereIn('student_id', $studentIds))
            ->whereDate('due_date', '<=', now()->addDays(self::windowDays())->toDateString())
            ->with('student.representatives')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Charge $charge) => ! $charge->last_reminder_sent_at?->isToday() && FinanceReconcile::outstandingForCharge($charge) > 0)
            ->values();
    }

    /** Cargos no anulados, con fecha y en un estado que admite saldo. */
    public static function outstanding(): Builder
    {
        return Charge::query()
            ->whereNull('voided_at')
            ->whereIn('status', ['pending', 'partial', 'overdue'])
            ->whereNotNull('due_date');
    }

    /**
     * Pone en cola un correo por destinatario con todas sus cuotas. Con $triggers, solo a quienes tengan
     * al menos una de esas cuotas.
     *
     * @param  Collection<int, Charge>  $charges
     * @param  list<int>|null  $triggers
     * @return array{mails: int, charge_ids: list<int>}
     */
    public static function dispatch(Collection $charges, ?array $triggers = null): array
    {
        /** @var array<string, list<int>> $byRecipient */
        $byRecipient = [];
        foreach ($charges as $charge) {
            foreach (self::recipients($charge) as $email) {
                $byRecipient[$email][] = (int) $charge->id;
            }
        }

        $mails = 0;
        $queued = [];
        foreach ($byRecipient as $email => $ids) {
            if ($triggers !== null && array_intersect($ids, $triggers) === []) {
                continue;
            }

            $ids = array_values(array_filter($ids, fn (int $id) => Cache::add(self::reservationKey((string) $email, $id), 1, now()->endOfDay())));
            if ($ids === []) {
                continue;
            }
            if ($triggers !== null && array_intersect($ids, $triggers) === []) {
                // Lo que tocaba hoy ya está en cola: no se manda otro correo solo con el resto.
                self::release((string) $email, $ids);

                continue;
            }

            Mail::to($email)->send(new PaymentReminderMail((string) $email, $ids));
            $mails++;
            array_push($queued, ...$ids);
        }

        return ['mails' => $mails, 'charge_ids' => array_values(array_unique($queued))];
    }

    /**
     * Recordatorio manual de los alumnos elegidos, sin esperar al ciclo automático.
     *
     * @param  Collection<int, Student>  $students
     * @return array{mails: int, no_email: int, without_charges: int}
     */
    public static function sendForStudents(Collection $students): array
    {
        $charges = self::pendingCharges($students->pluck('id')->map(fn ($id) => (int) $id)->all());

        return [
            'mails' => self::dispatch($charges)['mails'],
            'no_email' => $charges->filter(fn (Charge $charge) => self::recipients($charge)->isEmpty())->count(),
            'without_charges' => $students->whereNotIn('id', $charges->pluck('student_id')->unique()->all())->count(),
        ];
    }

    /** @param  list<int>  $chargeIds */
    public static function release(string $email, array $chargeIds): void
    {
        foreach ($chargeIds as $id) {
            Cache::forget(self::reservationKey($email, $id));
        }
    }

    private static function reservationKey(string $email, int $chargeId): string
    {
        return 'payment-reminder:'.now()->toDateString().':'.sha1($email).':'.$chargeId;
    }
}
