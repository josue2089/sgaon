<?php

namespace Tests\Feature;

use App\Mail\AdminCredentialsMail;
use App\Mail\QueuedMailable;
use App\Models\Campus;
use App\Models\Charge;
use App\Models\HeldMail;
use App\Models\Student;
use App\Models\User;
use App\Support\OutboundMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Tests\TestCase;

/** #616: con el envío en pausa ningún correo de la cola llega al proveedor; los avisos se guardan y salen al reanudar. */
class OutboundMailPauseTest extends TestCase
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

    /** Cualquier intento de envío falla, como Mailgun sin cupo. */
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

    private function fixMailer(): void
    {
        config(['mail.default' => 'array']);
        Mail::purge();
    }

    private function sentCount(): int
    {
        return count(app('mailer')->getSymfonyTransport()->messages());
    }

    public function test_paused_notices_are_held_and_sent_once_on_resume(): void
    {
        $user = User::factory()->create(['name' => 'Rosa Pérez']);
        $this->breakMailer();
        $this->artisan('mail:pause')->assertSuccessful();

        Mail::to('familia@example.test')->send(new PausedNoticeTestMail($user));

        $held = HeldMail::query()->sole();
        $this->assertSame(PausedNoticeTestMail::class, $held->mailable);
        $this->assertSame(['familia@example.test'], $held->recipients);

        $this->fixMailer();
        $this->artisan('mail:resume', ['--dry-run' => true])->assertSuccessful();
        $this->assertTrue(OutboundMail::paused(), 'El dry-run no quita la pausa.');
        $this->assertSame(0, $this->sentCount());

        $this->artisan('mail:resume')->assertSuccessful();
        $this->assertFalse(OutboundMail::paused());
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('Rosa Pérez', $messages->first()->getOriginalMessage()->getHtmlBody());
        $this->assertSame('familia@example.test', $messages->first()->getEnvelope()->getRecipients()[0]->getAddress());
        $this->assertNotNull($held->fresh()->released_at);

        $this->artisan('mail:resume')->assertSuccessful();
        $this->assertSame(1, $this->sentCount(), 'Reanudar otra vez no lo repite.');
    }

    public function test_payment_reminders_are_discarded_and_not_marked_while_paused(): void
    {
        $ana = Student::create(['campus_id' => $this->campus->id, 'first_name' => 'Ana', 'last_name' => 'Test', 'email' => 'ana@example.test', 'status' => 'active']);
        $charge = Charge::create(['campus_id' => $this->campus->id, 'student_id' => $ana->id, 'concept' => 'Cuota', 'amount' => 40, 'currency' => 'USD', 'due_date' => '2026-11-18', 'status' => 'overdue']);
        $charge->forceFill(['created_at' => '2026-10-01 10:00:00'])->saveQuietly();

        $this->breakMailer();
        OutboundMail::pause();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();

        $this->assertSame(0, HeldMail::query()->count(), 'Los recordatorios no se guardan: se generan de nuevo.');
        $this->assertNull($charge->fresh()->last_reminder_sent_at);

        // Al reanudar, el mismo día sale en el siguiente ciclo: la reserva se liberó.
        $this->fixMailer();
        $this->artisan('mail:resume')->assertSuccessful();
        $this->artisan('finance:send-payment-reminders')->assertSuccessful();
        $this->assertSame(1, $this->sentCount());
        $this->assertTrue($charge->fresh()->last_reminder_sent_at->isToday());
    }

    public function test_resume_can_release_only_some_types(): void
    {
        $user = User::factory()->create();
        OutboundMail::pause();
        Mail::to('a@example.test')->send(new PausedNoticeTestMail($user));
        Mail::to('b@example.test')->send(new OtherPausedTestMail);

        $this->artisan('mail:resume', ['--only' => ['Tests\\Feature\\OtherPausedTestMail']])->assertSuccessful();

        $this->assertSame(1, $this->sentCount());
        $this->assertSame(1, HeldMail::query()->whereNull('released_at')->count());
        $this->assertSame(PausedNoticeTestMail::class, HeldMail::query()->whereNull('released_at')->value('mailable'));

        $this->artisan('mail:resume', ['--only' => ['Tests\\Feature\\PausedNoticeTestMail'], '--discard' => true])->assertSuccessful();
        $this->assertSame(0, HeldMail::query()->whereNull('released_at')->count());
        $this->assertSame(1, $this->sentCount());
    }

    public function test_env_pause_cannot_be_lifted_from_the_command(): void
    {
        config(['mail.outbound_paused' => true]);
        Mail::to('a@example.test')->send(new OtherPausedTestMail);

        $this->artisan('mail:resume')->assertFailed();
        $this->assertSame(0, $this->sentCount());
        $this->assertSame(1, HeldMail::query()->whereNull('released_at')->count());
    }

    public function test_unqueued_admin_credentials_still_go_out_while_paused(): void
    {
        OutboundMail::pause();
        $user = User::factory()->create(['email' => 'admin@example.test']);

        Mail::to($user->email)->send(new AdminCredentialsMail($user, 'Temporal-123'));

        $this->assertSame(1, $this->sentCount());
        $this->assertSame(0, HeldMail::query()->count());
    }

    public function test_mail_goes_out_normally_when_not_paused(): void
    {
        Mail::to('a@example.test')->send(new OtherPausedTestMail);

        $this->assertSame(1, $this->sentCount());
        $this->assertSame(0, HeldMail::query()->count());
    }
}

class PausedNoticeTestMail extends QueuedMailable
{
    public function __construct(public User $user) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Aviso');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Hola '.e($this->user->name).'</p>');
    }
}

class OtherPausedTestMail extends QueuedMailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Otro aviso');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>Otro</p>');
    }
}
