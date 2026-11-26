<?php

namespace App\Console\Commands;

use App\Models\Charge;
use App\Support\PaymentReminder;
use Illuminate\Console\Command;

class SendPaymentRemindersCommand extends Command
{
    protected $signature = 'finance:send-payment-reminders';

    protected $description = 'Envía recordatorios de pago por correo según vencimiento y mora: uno por destinatario';

    public function handle(): int
    {
        $charges = PaymentReminder::pendingCharges();
        $triggers = $charges->filter(fn (Charge $charge) => PaymentReminder::isDueToday($charge))->pluck('id')->map(fn ($id) => (int) $id)->all();

        $result = PaymentReminder::dispatch($charges, $triggers);

        $this->info("Recordatorios en cola: {$result['mails']} correo(s) con ".count($result['charge_ids']).' cuota(s).');

        return self::SUCCESS;
    }
}
