<?php

namespace Tests\Feature;

use App\Models\HeldMail;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

/** #635: limpieza programada de trabajos fallidos y correos guardados ya enviados. */
class QueueCleanupTest extends TestCase
{
    use RefreshDatabase;

    public function test_cleanups_are_scheduled(): void
    {
        $commands = collect(app(Schedule::class)->events())->pluck('command')->implode("\n");

        $this->assertStringContainsString('queue:prune-failed', $commands);
        $this->assertStringContainsString('--hours=720', $commands);
        $this->assertStringContainsString('model:prune', $commands);
        $this->assertStringContainsString('HeldMail', $commands);
    }

    public function test_only_released_held_mails_older_than_30_days_are_pruned(): void
    {
        $make = fn (?string $released) => HeldMail::query()->create(['mailable' => 'X', 'recipients' => [], 'payload' => '', 'released_at' => $released]);
        $old = $make(now()->subDays(31)->toDateTimeString());
        $recent = $make(now()->subDays(5)->toDateTimeString());
        $pending = $make(null);
        $pending->forceFill(['created_at' => now()->subDays(90)])->save();

        $this->artisan('model:prune', ['--model' => [HeldMail::class]])->assertSuccessful();

        $this->assertModelMissing($old);
        $this->assertModelExists($recent);
        $this->assertModelExists($pending);
    }

    public function test_failed_jobs_older_than_30_days_are_pruned(): void
    {
        $insert = fn ($at) => DB::table('failed_jobs')->insert(['uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'payload' => '{}', 'exception' => 'x', 'failed_at' => $at]);
        $insert(now()->subDays(31));
        $insert(now()->subDays(2));

        $this->artisan('queue:prune-failed', ['--hours' => 720])->assertSuccessful();

        $this->assertSame(1, DB::table('failed_jobs')->count());
    }
}
