<?php

namespace Tests\Feature;

use App\Mail\PaymentReminderMail;
use App\Models\Campus;
use App\Models\Charge;
use App\Models\Payment;
use App\Models\Representative;
use App\Models\Student;
use App\Support\PaymentReminder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/** #543: un recordatorio de pago por destinatario, marcado como enviado solo si el correo salió. */
class PaymentReminderDigestTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-11-25 07:00:00');
        $this->campus = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function student(string $name, ?string $email = null): Student
    {
        return Student::create(['campus_id' => $this->campus->id, 'first_name' => $name, 'last_name' => 'Test', 'email' => $email, 'status' => 'active']);
    }

    private function rep(string $email, Student ...$students): Representative
    {
        $rep = Representative::create(['campus_id' => $this->campus->id, 'first_name' => 'Rep', 'last_name' => $email, 'email' => $email]);
        $rep->students()->attach(collect($students)->pluck('id')->all());

        return $rep;
    }

    private function charge(Student $student, string $due, ?string $lastReminder = null, string $currency = 'USD', ?string $concept = null): Charge
    {
        $charge = Charge::create(['campus_id' => $this->campus->id, 'student_id' => $student->id, 'concept' => $concept ?? "Cuota {$student->first_name} {$due}", 'amount' => 40, 'currency' => $currency, 'due_date' => $due, 'status' => Carbon::parse($due)->lt(today()) ? 'overdue' : 'pending']);
        $charge->forceFill(['last_reminder_sent_at' => $lastReminder, 'created_at' => '2026-10-01 10:00:00'])->saveQuietly();

        return $charge->fresh();
    }

    private function runReminders(): void
    {
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
    }

    /** El transporte del proveedor rechaza el envío, como Mailgun sin cupo. */
    private function breakMailer(): void
    {
        Mail::extend('broken', fn () => new class extends AbstractTransport
        {
            protected function doSend(SentMessage $message): void
            {
                throw new RuntimeException('message limit reached');
            }

            public function __toString(): string
            {
                return 'broken';
            }
        });
        config(['mail.mailers.broken' => ['transport' => 'broken'], 'mail.default' => 'broken']);
        Mail::purge();
    }

    public function test_family_gets_one_mail_with_all_charges_and_only_its_own(): void
    {
        [$ana, $luis, $nora] = [$this->student('Ana', 'ana@example.test'), $this->student('Luis'), $this->student('Nora')];
        $this->rep('familia@example.test', $ana, $luis);
        $this->rep('otra@example.test', $nora);
        $a1 = $this->charge($ana, '2026-11-18');
        $a2 = $this->charge($ana, '2026-11-28', null, 'EUR');
        $l1 = $this->charge($luis, '2026-11-11');
        $n1 = $this->charge($nora, '2026-11-18');
        $this->charge($ana, '2026-12-20'); // fuera de la ventana

        Mail::fake();
        $this->runReminders();

        Mail::assertQueued(PaymentReminderMail::class, 3);
        $of = fn (string $email) => collect(Mail::queued(PaymentReminderMail::class, fn ($mail) => $mail->hasTo($email) && count($mail->to) === 1))->sole();
        $this->assertEqualsCanonicalizing([$a1->id, $a2->id, $l1->id], $of('familia@example.test')->chargeIds);
        $this->assertEqualsCanonicalizing([$a1->id, $a2->id], $of('ana@example.test')->chargeIds);
        $this->assertSame([$n1->id], $of('otra@example.test')->chargeIds);

        $html = $of('familia@example.test')->render();
        foreach (['Ana Test', 'Luis Test', 'Cuota Luis 2026-11-11', 'Vencida', 'Por vencer', 'Saldo total'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringNotContainsString('Nora', $html);
        $this->assertStringNotContainsString('Luis', $of('ana@example.test')->render());
    }

    public function test_sent_date_is_saved_only_when_the_mail_goes_out(): void
    {
        $ana = $this->student('Ana', 'ana@example.test');
        $charge = $this->charge($ana, '2026-11-18');

        $this->breakMailer();
        try {
            $this->runReminders();
            $this->fail('El transporte debía fallar.');
        } catch (RuntimeException $exception) {
            $this->assertSame('message limit reached', $exception->getMessage());
        }
        $this->assertNull($charge->fresh()->last_reminder_sent_at, 'No salió: no queda como avisada.');

        // El fallo liberó la reserva: se puede volver a intentar el mismo día y, si no, al siguiente.
        $this->assertTrue(PaymentReminder::isDueToday($charge->fresh()));
        config(['mail.default' => 'array']);
        Mail::purge();
        $this->runReminders();
        $this->assertTrue($charge->fresh()->last_reminder_sent_at->isToday());
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages());

        $this->runReminders();
        $this->assertCount(1, app('mailer')->getSymfonyTransport()->messages(), 'El mismo día no se repite.');
    }

    public function test_failed_mail_is_retried_the_next_day_not_the_next_cycle(): void
    {
        $ana = $this->student('Ana', 'ana@example.test');
        // Último aviso que salió hace 8 días: el del día 7 falló.
        $late = $this->charge($ana, '2026-11-10', '2026-11-17 07:00:00');
        $recent = $this->charge($ana, '2026-11-11', '2026-11-20 07:00:00');

        $this->assertTrue(PaymentReminder::isDueToday($late));
        $this->assertFalse(PaymentReminder::isDueToday($recent), 'Avisada hace 5 días.');
    }

    public function test_due_today_reminder_is_sent(): void
    {
        $charge = $this->charge($this->student('Ana', 'ana@example.test'), '2026-11-25');

        $this->assertSame('due_today', PaymentReminder::typeFor($charge));
        Mail::fake();
        $this->runReminders();
        Mail::assertQueued(PaymentReminderMail::class, fn ($mail) => $mail->envelope()->subject === 'Recordatorio: pago vence hoy');
    }

    public function test_nothing_is_sent_when_no_charge_is_due_for_reminder(): void
    {
        $ana = $this->student('Ana', 'ana@example.test');
        $this->charge($ana, '2026-11-30');
        $this->charge($ana, '2026-11-11', '2026-11-22 07:00:00');

        Mail::fake();
        $this->runReminders();
        Mail::assertNothingQueued();
    }

    public function test_two_runs_before_the_queue_works_do_not_duplicate(): void
    {
        $ana = $this->student('Ana', 'ana@example.test');
        $this->charge($ana, '2026-11-18');
        $this->charge($ana, '2026-11-11', '2026-11-22 07:00:00');

        Mail::fake();
        $this->runReminders();
        $this->runReminders();
        Mail::assertQueued(PaymentReminderMail::class, 1);
        $this->assertSame(0, PaymentReminder::sendForStudents(collect([$ana]))['mails'], 'El envío manual tampoco lo repite.');
    }

    public function test_paid_charges_drop_out_of_the_mail_before_sending(): void
    {
        $ana = $this->student('Ana', 'ana@example.test');
        $paid = $this->charge($ana, '2026-11-18', null, 'USD', 'Cuota pagada');
        $open = $this->charge($ana, '2026-11-11', null, 'USD', 'Cuota abierta');
        $mail = new PaymentReminderMail('ana@example.test', [$paid->id, $open->id]);

        Payment::create(['campus_id' => $this->campus->id, 'student_id' => $ana->id, 'charge_id' => $paid->id, 'amount' => 40, 'currency' => 'USD', 'paid_at' => '2026-11-25', 'status' => 'completed']);
        $this->assertStringNotContainsString('Cuota pagada', $mail->render());
        $this->assertStringContainsString('Cuota abierta', $mail->render());

        Mail::to('ana@example.test')->send(new PaymentReminderMail('ana@example.test', [$paid->id]));
        $this->assertCount(0, app('mailer')->getSymfonyTransport()->messages(), 'Sin saldo no sale ningún correo.');
        $this->assertNull($paid->fresh()->last_reminder_sent_at);
    }

    public function test_recipient_no_longer_linked_sees_nothing(): void
    {
        $ana = $this->student('Ana');
        $rep = $this->rep('familia@example.test', $ana);
        $charge = $this->charge($ana, '2026-11-18');
        $mail = new PaymentReminderMail('familia@example.test', [$charge->id]);
        $this->assertStringContainsString('Ana Test', $mail->render());

        $rep->students()->detach($ana->id);
        $this->assertStringNotContainsString('Ana Test', $mail->render());
    }
}
