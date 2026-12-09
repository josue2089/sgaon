<?php

namespace Tests\Feature;

use App\Console\Commands\CheckQueueHealth;
use App\Mail\QueueHealthMail;
use App\Models\Campus;
use App\Models\SystemSetting;
use App\Models\User;
use App\Support\OutboundMail;
use App\Support\QueueHealth;
use App\Support\TodayInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #634: aviso al administrador principal cuando fallan correos o tareas de la cola. */
class QueueHealthAlertTest extends TestCase
{
    use RefreshDatabase;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $campus = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
        $this->master = User::factory()->create(['role' => 'admin', 'campus_id' => $campus->id, 'is_master' => true, 'email' => 'master@example.test']);
        User::factory()->create(['role' => 'admin', 'campus_id' => $campus->id, 'is_master' => false, 'email' => 'sede@example.test']);
    }

    private function failedJob(string $mailClass, string $error, string $when = 'now'): void
    {
        $command = 'O:34:"Illuminate\Mail\SendQueuedMailable":1:{s:8:"mailable";O:'.strlen($mailClass).':"'.$mailClass.'":0:{}}';
        DB::table('failed_jobs')->insert([
            'uuid' => (string) Str::uuid(),
            'connection' => 'database',
            'queue' => 'default',
            'payload' => json_encode(['displayName' => $mailClass, 'data' => ['command' => $command]]),
            'exception' => "Symfony\\Component\\Mailer\\Exception\\TransportException: {$error} in /var/www/vendor/x.php:10\nStack trace:\n#0 ...",
            'failed_at' => now()->modify($when),
        ]);
    }

    public function test_summary_groups_recent_failures_by_type_and_error(): void
    {
        $this->failedJob('App\Mail\PaymentReceiptMail', 'daily limit exceeded');
        $this->failedJob('App\Mail\PaymentReceiptMail', 'daily limit exceeded');
        $this->failedJob('App\Mail\ChargePendingMail', 'timeout');
        $this->failedJob('App\Mail\ChargePendingMail', 'viejo', '-3 days');

        $summary = QueueHealth::summary();

        $this->assertSame(3, $summary['failed']);
        $this->assertSame(['PaymentReceiptMail' => 2, 'ChargePendingMail' => 1], $summary['by_type']);
        $this->assertSame('daily limit exceeded', $summary['top_error']);
        $this->assertTrue($summary['has_problems']);
    }

    public function test_master_gets_one_mail_per_day_when_there_are_failures(): void
    {
        Mail::fake();
        $this->failedJob('App\Mail\PaymentReceiptMail', 'daily limit exceeded');

        $this->artisan('system:check-queue-health')->assertSuccessful();
        $this->artisan('system:check-queue-health')->assertSuccessful();

        Mail::assertSent(QueueHealthMail::class, 1);
        Mail::assertSent(QueueHealthMail::class, fn (QueueHealthMail $mail) => $mail->hasTo('master@example.test'));
        Mail::assertNotSent(QueueHealthMail::class, fn (QueueHealthMail $mail) => $mail->hasTo('sede@example.test'));
        $this->assertSame(now()->toDateString(), SystemSetting::getValue(CheckQueueHealth::LAST_SENT));
    }

    public function test_nothing_is_sent_without_problems(): void
    {
        Mail::fake();
        $this->failedJob('App\Mail\PaymentReceiptMail', 'viejo', '-2 days');

        $this->artisan('system:check-queue-health')->assertSuccessful();

        Mail::assertNothingSent();
        $this->assertNull(SystemSetting::getValue(CheckQueueHealth::LAST_SENT));
    }

    public function test_paused_mail_is_reported_and_the_alert_still_goes_out(): void
    {
        OutboundMail::pause();

        $this->artisan('system:check-queue-health')->assertSuccessful();

        // No pasa por la cola: sale aunque la cola esté en pausa.
        $messages = app('mailer')->getSymfonyTransport()->messages();
        $this->assertCount(1, $messages);
        $this->assertStringContainsString('en pausa', $messages->first()->getOriginalMessage()->getSubject());
    }

    public function test_master_sees_it_in_today_inbox_and_data_health(): void
    {
        $this->failedJob('App\Mail\PaymentReceiptMail', 'daily limit exceeded');

        $item = collect(TodayInbox::for($this->master))->firstWhere('key', 'queue_health');
        $this->assertSame(1, $item['count']);
        $this->assertSame('danger', $item['tone']);
        $this->assertStringContainsString('daily limit exceeded', $item['hint']);

        $campusAdmin = User::query()->where('email', 'sede@example.test')->first();
        $this->assertNull(collect(TodayInbox::for($campusAdmin))->firstWhere('key', 'queue_health'));

        $this->actingAs($this->master)->get(route('data-health.index'))
            ->assertOk()
            ->assertSee('Correo y cola')
            ->assertSee('PaymentReceiptMail: 1')
            ->assertSee('daily limit exceeded');
    }
}
