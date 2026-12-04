<?php

namespace App\Mail;

use App\Models\Charge;
use App\Services\Bcv\ExchangeRateService;
use App\Support\FinanceReconcile;
use App\Support\MoneyFormat;
use App\Support\PaymentReminder;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Collection;
use Throwable;

/**
 * Un recordatorio por destinatario con todas las cuotas de sus alumnos (#543). Los datos se leen al enviar:
 * lo que se pagó o anuló mientras el correo estaba en cola no aparece. La fecha del aviso se guarda solo si salió.
 */
class PaymentReminderMail extends QueuedMailable
{
    /** @param  list<int>  $chargeIds */
    public function __construct(public string $recipient, public array $chargeIds) {}

    /** #616: es diario; con el envío en pausa se descarta y se genera de nuevo. */
    public function holdWhilePaused(): bool
    {
        return false;
    }

    /** El recordatorio no queda marcado como enviado y la cuota vuelve a estar disponible para el próximo envío. */
    public function discardedWhilePaused(): void
    {
        PaymentReminder::release($this->recipient, $this->chargeIds);
    }

    public function envelope(): Envelope
    {
        $types = $this->charges()->map(fn (Charge $charge) => PaymentReminder::typeFor($charge));

        return new Envelope(subject: match (true) {
            $types->contains('overdue') => 'Recordatorio: pago vencido',
            $types->contains('due_today') => 'Recordatorio: pago vence hoy',
            default => 'Recordatorio: pago próximo a vencer',
        });
    }

    public function content(): Content
    {
        $charges = $this->charges();
        $eurRate = $charges->contains(fn (Charge $charge) => $charge->isEur())
            ? (float) (app(ExchangeRateService::class)->getLatestEurRate()['rate'] ?? 0)
            : 0.0;

        return new Content(view: 'emails.payment-reminder', with: [
            'groups' => $charges->groupBy('student_id')->map(fn (Collection $own) => [
                'student' => $own->first()->student?->full_name ?? 'Alumno',
                'lines' => $own->map(fn (Charge $charge) => [
                    'concept' => $charge->concept,
                    'amount' => MoneyFormat::chargeAmount($charge, $charge->isEur() && $eurRate > 0 ? $eurRate : null),
                    'outstanding' => self::money($charge->isEur(), FinanceReconcile::outstandingForCharge($charge)),
                    'due' => $charge->due_date->format('d/m/Y'),
                    'type' => PaymentReminder::typeFor($charge),
                ])->values(),
            ])->values(),
            'totals' => $charges->groupBy(fn (Charge $charge) => $charge->isEur() ? 'EUR' : 'USD')
                ->map(fn (Collection $own, string $currency) => self::money($currency === 'EUR', $own->sum(fn (Charge $charge) => FinanceReconcile::outstandingForCharge($charge))))
                ->values(),
        ]);
    }

    /** No envía nada si ya no queda saldo, y marca las cuotas solo después de que el correo salió. */
    public function send($mailer)
    {
        $ids = $this->charges()->modelKeys();
        if ($ids === []) {
            return null;
        }

        $sent = parent::send($mailer);

        try {
            Charge::query()->whereKey($ids)->update(['last_reminder_sent_at' => now()]);
        } catch (Throwable $exception) {
            // El correo ya salió: reintentar el trabajo lo enviaría dos veces.
            report($exception);
        }

        return $sent;
    }

    public function failed(Throwable $exception): void
    {
        PaymentReminder::release($this->recipient, $this->chargeIds);

        parent::failed($exception);
    }

    /** Cuotas que siguen con saldo y que todavía son de un alumno de este destinatario. */
    private function charges(): \Illuminate\Database\Eloquent\Collection
    {
        return PaymentReminder::outstanding()
            ->whereKey($this->chargeIds)
            ->with('student.representatives')
            ->orderBy('due_date')
            ->orderBy('id')
            ->get()
            ->filter(fn (Charge $charge) => FinanceReconcile::outstandingForCharge($charge) > 0
                && PaymentReminder::recipients($charge)->contains($this->recipient))
            ->values();
    }

    private static function money(bool $eur, float $amount): string
    {
        return $eur ? MoneyFormat::eur($amount) : MoneyFormat::usd($amount);
    }
}
