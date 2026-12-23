<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Charge;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Program;
use App\Models\ProgramLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\TodayInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** #657: la inscripción del nivel anterior se completa cuando el alumno ya pasó al siguiente. */
class CompletePreviousEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private Campus $campus;

    private User $master;

    private Student $student;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->campus = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
        $this->master = User::factory()->create(['role' => 'admin', 'is_master' => true, 'campus_id' => $this->campus->id]);
        $this->student = $this->newStudent('Ana');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function newStudent(string $name): Student
    {
        return Student::create(['campus_id' => $this->campus->id, 'first_name' => $name, 'last_name' => 'Gil', 'status' => 'active']);
    }

    private function course(?string $levelCode, string $start, ?string $end, array $attributes = []): Course
    {
        $level = $levelCode ? ProgramLevel::query()->where('code', $levelCode)->firstOrFail() : null;
        $course = Course::create($attributes + [
            'campus_id' => $this->campus->id,
            'academic_level_id' => AcademicLevel::firstOrCreate(['campus_id' => $this->campus->id, 'name' => 'HS'])->id,
            'program_id' => $level?->program_id, 'program_level_id' => $level?->id,
            'name' => ($levelCode ?? 'Extra').' '.uniqid(), 'start_date' => $start, 'end_date' => $end, 'status' => 'active',
        ]);
        $group = Group::create(['campus_id' => $this->campus->id, 'course_id' => $course->id, 'name' => 'G'.uniqid(), 'status' => 'active', 'capacity' => 20]);
        $course->forceFill(['managed_group_id' => $group->id, 'end_date' => $end])->saveQuietly();

        return $course->fresh();
    }

    private function enroll(Course $course, ?Student $student = null, bool $quietly = false): Enrollment
    {
        $data = ['campus_id' => $this->campus->id, 'student_id' => ($student ?? $this->student)->id, 'group_id' => $course->managed_group_id, 'enrolled_at' => $course->start_date, 'status' => 'active', 'progress' => 0];

        return $quietly ? Enrollment::withoutEvents(fn () => Enrollment::create($data)) : Enrollment::create($data);
    }

    public function test_enrolling_in_the_next_level_completes_the_finished_one_and_keeps_charges(): void
    {
        $old = $this->enroll($this->course('HS3A', '2026-09-01', '2026-12-01'));
        $charge = Charge::create(['campus_id' => $this->campus->id, 'student_id' => $this->student->id, 'enrollment_id' => $old->id, 'concept' => 'HS3A', 'charge_type' => 'tuition', 'amount' => 240, 'currency' => 'EUR', 'due_date' => '2026-12-20', 'status' => 'pending']);
        $this->actingAs($this->master);

        $new = $this->enroll($this->course('HS3B', '2026-12-02', '2027-02-20'));

        $this->assertSame('completed', $old->fresh()->status);
        $this->assertSame('active', $new->fresh()->status);
        $this->assertNull($charge->fresh()->voided_at);
        $this->assertSame('pending', $charge->fresh()->status);
        $audit = AuditLog::query()->where('action', 'enrollment.completed')->sole();
        $this->assertSame([$this->master->id, $old->id, $new->id], [$audit->user_id, $audit->auditable_id, $audit->payload['continued_by_enrollment_id']]);
    }

    public function test_early_renewal_waits_until_the_course_ends_and_the_daily_run_closes_it(): void
    {
        $old = $this->enroll($this->course('HS3A', '2026-09-01', '2026-12-12'));
        $this->enroll($this->course('HS3B', '2026-12-14', '2027-02-20'));
        $this->artisan('enrollments:complete-finished')->assertSuccessful();
        $this->assertSame('active', $old->fresh()->status);

        // El último día del curso sigue activo; al día siguiente se cierra.
        Carbon::setTestNow('2026-12-12 23:00:00');
        $this->artisan('enrollments:complete-finished')->assertSuccessful();
        $this->assertSame('active', $old->fresh()->status);
        Carbon::setTestNow('2026-12-13 04:30:00');
        $this->artisan('enrollments:complete-finished')->expectsOutputToContain('Se completaron 1 inscripciones de 1 alumnos')->assertSuccessful();
        $this->assertSame('completed', $old->fresh()->status);
    }

    public function test_doubtful_cases_are_not_touched(): void
    {
        $noNext = $this->enroll($this->course('HS3A', '2026-09-01', '2026-12-01'));

        // El curso que seguiría también terminó.
        $bothEnded = $this->newStudent('Leo');
        $first = $this->enroll($this->course('HS3A', '2026-06-01', '2026-08-20'), $bothEnded, true);
        $second = $this->enroll($this->course('HS3B', '2026-09-01', '2026-12-01'), $bothEnded, true);

        // El curso vigente es de un nivel anterior.
        $backwards = $this->newStudent('Eva');
        $higher = $this->enroll($this->course('HS3B', '2026-09-01', '2026-12-01'), $backwards, true);
        $this->enroll($this->course('HS3A', '2026-12-02', '2027-02-20'), $backwards, true);

        // Un extracurricular no continúa a un curso regular.
        $extra = Program::create(['name' => 'Ajedrez', 'code' => 'AJD', 'status' => 'active', 'is_extracurricular' => true]);
        $chess = $this->newStudent('Luis');
        $regular = $this->enroll($this->course('HS3A', '2026-09-01', '2026-12-01'), $chess, true);
        $this->enroll($this->course(null, '2026-12-02', '2027-06-30', ['program_id' => $extra->id]), $chess, true);

        $this->artisan('enrollments:complete-finished')->expectsOutputToContain('Se completaron 0 inscripciones')->assertSuccessful();

        foreach ([$noNext, $first, $second, $higher, $regular] as $enrollment) {
            $this->assertSame('active', $enrollment->fresh()->status);
        }
    }

    public function test_existing_cases_have_dry_run_and_skipping_a_level_or_repeating_counts(): void
    {
        $skipped = $this->enroll($this->course('HS2A', '2026-06-01', '2026-08-20'), null, true);
        $repeated = $this->enroll($this->course('HS3A', '2026-09-01', '2026-12-01'), null, true);
        $current = $this->enroll($this->course('HS3A', '2026-12-02', '2027-02-20'), null, true);
        $this->enroll($this->course('HS1A', '2026-09-01', '2026-12-01'), $this->newStudent('Solo'), true);

        $this->artisan('enrollments:complete-finished', ['--dry-run' => true])
            ->expectsOutputToContain('[dry-run] Se completarían 2 inscripciones de 1 alumnos')
            ->expectsOutputToContain('Quedan 1 inscripciones activas en cursos terminados')
            ->assertSuccessful();
        $this->assertSame(4, Enrollment::query()->where('status', 'active')->count());

        $this->artisan('enrollments:complete-finished')->expectsOutputToContain('Quedan 1 inscripciones')->assertSuccessful();
        $this->assertSame(['completed', 'completed', 'active'], [$skipped->fresh()->status, $repeated->fresh()->status, $current->fresh()->status]);
    }

    public function test_teacher_can_still_load_final_grades_and_late_attendance(): void
    {
        $user = User::factory()->create(['role' => 'teacher', 'campus_id' => $this->campus->id]);
        $teacher = Teacher::create(['campus_id' => $this->campus->id, 'user_id' => $user->id, 'first_name' => 'Filip', 'last_name' => 'R', 'status' => 'active']);
        $course = $this->course('HS3A', '2026-09-01', '2026-12-08', ['teacher_id' => $teacher->id]);
        $old = $this->enroll($course);
        $session = ClassSession::create(['campus_id' => $this->campus->id, 'group_id' => $course->managed_group_id, 'session_date' => '2026-12-08', 'starts_at' => '16:00', 'ends_at' => '18:00', 'status' => 'scheduled']);
        $this->enroll($this->course('HS3B', '2026-12-09', '2027-02-20'));
        $this->assertSame('completed', $old->fresh()->status);

        $this->assertSame(1, collect(TodayInbox::for($user))->firstWhere('key', 'attendance_past')['count'] ?? null);
        $this->actingAs($user)->get(route('attendance.index', ['class_session_id' => $session->id]))->assertOk()->assertSee('Ana Gil');
        $this->actingAs($this->master)->get(route('courses.grades.create', $course))->assertOk()->assertSee('Ana Gil');
    }
}
