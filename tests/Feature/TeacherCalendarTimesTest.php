<?php

namespace Tests\Feature;

use App\Models\Campus;
use App\Models\ClassSession;
use App\Models\Group;
use App\Models\ScheduleTemplate;
use App\Models\User;
use Database\Seeders\UatFixtureSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** #570: el calendario de profesores acepta horas con y sin segundos ("14:20" y "14:20:00"). */
class TeacherCalendarTimesTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_handles_times_without_seconds_and_matches_sessions(): void
    {
        $this->seed(UatFixtureSeeder::class);
        $master = User::factory()->create(['role' => 'admin', 'campus_id' => Campus::query()->value('id'), 'is_master' => true]);

        $group = Group::query()->whereNotNull('teacher_id')->firstOrFail();
        $date = now()->next('Monday')->startOfDay();
        $session = ClassSession::query()->create([
            'campus_id' => $group->campus_id,
            'group_id' => $group->id,
            'sequence' => 1,
            'session_date' => $date->toDateString(),
            'starts_at' => '14:20:00',
            'ends_at' => '15:50:00',
        ])->load('group');

        ScheduleTemplate::query()->update(['status' => 'inactive']);
        ScheduleTemplate::query()->create([
            'campus_id' => $session->group->campus_id ?? Campus::query()->value('id'),
            'days' => [strtolower($date->format('D'))],
            'starts_at' => '14:20',
            'ends_at' => '15:50',
            'status' => 'active',
        ]);

        $response = $this->actingAs($master)
            ->get(route('teachers.calendar', ['date' => $date->toDateString()]))
            ->assertOk()
            ->assertSee('2:20 - 3:50 PM');

        $row = $response->viewData('dayRows')->firstOrFail();
        $cell = $row['cells']->firstWhere('teacher.id', $session->group->teacher_id);
        $this->assertTrue($cell['occupied'], 'La clase de las 14:20:00 debe ocupar el horario de las 14:20.');

        $this->actingAs($master)->get(route('teachers.calendar', ['date' => $date->toDateString(), 'mode' => 'week']))->assertOk();
    }
}
