<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\AttendanceRecord;
use App\Models\AuditLog;
use App\Models\Campus;
use App\Models\Charge;
use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\ProgramLevel;
use App\Models\Student;
use App\Models\User;
use App\Support\FinishedCourses;
use App\Support\TodayInbox;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** #658: cursos terminados que todavía tienen alumnos activos. */
class FinishedCoursesTest extends TestCase
{
    use RefreshDatabase;

    private Campus $picacho;

    private Campus $cascada;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow('2026-12-10 10:00:00');
        $this->picacho = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
        $this->cascada = Campus::create(['name' => 'La Cascada', 'code' => 'CAS', 'status' => 'active']);
        $this->master = User::factory()->create(['role' => 'admin', 'is_master' => true, 'campus_id' => $this->picacho->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function course(string $name, ?string $end, ?Campus $campus = null, string $level = 'HS3A'): Course
    {
        $campus ??= $this->picacho;
        $level = ProgramLevel::query()->where('code', $level)->firstOrFail();
        $course = Course::create([
            'campus_id' => $campus->id,
            'academic_level_id' => AcademicLevel::firstOrCreate(['campus_id' => $campus->id, 'name' => 'HS'])->id,
            'program_id' => $level->program_id, 'program_level_id' => $level->id,
            'name' => $name, 'start_date' => '2026-09-01', 'end_date' => $end, 'status' => 'active',
        ]);
        $group = Group::create(['campus_id' => $campus->id, 'course_id' => $course->id, 'name' => 'G '.$name, 'status' => 'active', 'capacity' => 20]);
        $course->forceFill(['name' => $name, 'managed_group_id' => $group->id, 'end_date' => $end])->saveQuietly();

        return $course->fresh();
    }

    private function enroll(Course $course, string $name, string $status = 'active'): Enrollment
    {
        $student = Student::firstOrCreate(['campus_id' => $course->campus_id, 'first_name' => $name, 'last_name' => 'Gil'], ['status' => 'active']);

        return Enrollment::create(['campus_id' => $course->campus_id, 'student_id' => $student->id, 'group_id' => $course->managed_group_id, 'enrolled_at' => '2026-09-01', 'status' => $status, 'progress' => 0]);
    }

    public function test_lists_only_finished_courses_with_active_students_and_flags_who_has_no_current_course(): void
    {
        $finished = $this->course('Terminado', '2026-12-09');
        $ana = $this->enroll($finished, 'Ana');
        $this->enroll($finished, 'Luis');
        $this->enroll($finished, 'Retirada', 'withdrawn');
        // Nivel anterior: no continúa al terminado, así que nadie lo cierra solo.
        $this->enroll($this->course('Vigente', '2026-12-10', null, 'HS2A'), 'Luis');
        $this->enroll($this->course('Ya cerrado', '2026-11-01'), 'Eva', 'completed');
        $session = ClassSession::create(['campus_id' => $this->picacho->id, 'group_id' => $finished->managed_group_id, 'session_date' => '2026-12-03', 'starts_at' => '16:00', 'ends_at' => '18:00', 'status' => 'scheduled']);
        AttendanceRecord::create(['campus_id' => $this->picacho->id, 'class_session_id' => $session->id, 'enrollment_id' => $ana->id, 'status' => 'present']);

        $items = FinishedCourses::list($this->master);

        $this->assertSame(['Terminado'], $items->map(fn ($item) => $item['course']->name)->all());
        $this->assertSame(['Ana', 'Luis'], $items[0]['rows']->map(fn ($row) => $row['enrollment']->student->first_name)->all());
        $this->assertSame([[], ['Vigente']], $items[0]['rows']->pluck('current')->all());
        $this->assertSame(1, $items[0]['without_course']);
        $this->assertCount(1, FinishedCourses::list($this->master, null, true)[0]['rows']);
        $this->assertSame(1, collect(TodayInbox::for($this->master))->firstWhere('key', 'finished_courses')['count']);

        $this->actingAs($this->master)->get(route('courses.finished.index'))->assertOk()
            ->assertSee('Terminó el 09/12/2026')->assertSee('03/12/2026')->assertSee('Abrir siguiente nivel')
            ->assertDontSee('Retirada Gil')->assertDontSee('Ya cerrado');
        $this->actingAs($this->master)->get(route('courses.index'))->assertSee(route('courses.finished.index'));
    }

    public function test_completes_only_the_marked_students_and_keeps_their_debt(): void
    {
        $course = $this->course('Terminado', '2026-12-01');
        $ana = $this->enroll($course, 'Ana');
        $luis = $this->enroll($course, 'Luis');
        $charge = Charge::create(['campus_id' => $this->picacho->id, 'student_id' => $ana->student_id, 'enrollment_id' => $ana->id, 'concept' => 'X', 'charge_type' => 'tuition', 'amount' => 240, 'currency' => 'EUR', 'due_date' => '2026-12-30', 'status' => 'pending']);

        $this->actingAs($this->master)->post(route('courses.finished.close', $course), ['result' => 'completed', 'enrollment_ids' => [$ana->id]])
            ->assertSessionHasNoErrors()->assertSessionHas('success', 'Terminado. Marcados como completados: 1.');

        $this->assertSame(['completed', 'active'], [$ana->fresh()->status, $luis->fresh()->status]);
        $this->assertNull($charge->fresh()->voided_at);
        $this->assertSame($this->master->id, AuditLog::query()->where('action', 'enrollment.completed')->sole()->user_id);
    }

    public function test_withdraw_needs_a_reason_and_keeps_charges(): void
    {
        $course = $this->course('Terminado', '2026-12-01');
        $ana = $this->enroll($course, 'Ana');
        $charge = Charge::create(['campus_id' => $this->picacho->id, 'student_id' => $ana->student_id, 'enrollment_id' => $ana->id, 'concept' => 'X', 'charge_type' => 'tuition', 'amount' => 240, 'currency' => 'EUR', 'due_date' => '2026-12-30', 'status' => 'pending']);
        $url = route('courses.finished.close', $course);

        $this->actingAs($this->master)->post($url, ['result' => 'withdrawn', 'enrollment_ids' => [$ana->id]])->assertSessionHasErrors('reason');
        $this->assertSame('active', $ana->fresh()->status);

        $this->actingAs($this->master)->post($url, ['result' => 'withdrawn', 'reason' => 'Se mudó', 'enrollment_ids' => [$ana->id]])->assertSessionHasNoErrors();
        $this->assertSame('withdrawn', $ana->fresh()->status);
        $this->assertStringContainsString('Se mudó', $ana->fresh()->notes);
        $this->assertNull($charge->fresh()->voided_at);
    }

    public function test_rejects_running_courses_other_students_and_other_campuses(): void
    {
        $finished = $this->course('Terminado', '2026-12-01');
        $running = $this->course('Vigente', '2026-12-10');
        $foreign = $this->course('Ajeno', '2026-12-01', $this->cascada);
        $ana = $this->enroll($finished, 'Ana');
        $leo = $this->enroll($running, 'Leo');
        $eva = $this->enroll($foreign, 'Eva');
        $post = fn (User $user, Course $course, array $ids) => $this->actingAs($user)->post(route('courses.finished.close', $course), ['result' => 'completed', 'enrollment_ids' => $ids]);

        $post($this->master, $running, [$leo->id])->assertSessionHasErrors('course');
        $post($this->master, $finished, [$ana->id, $leo->id])->assertSessionHasErrors('enrollment_ids');
        $post($this->master, $finished, [])->assertSessionHasErrors('enrollment_ids');

        $admin = User::factory()->create(['role' => 'admin', 'is_master' => false, 'campus_id' => $this->picacho->id]);
        $post($admin, $foreign, [$eva->id])->assertForbidden();
        $this->actingAs($admin)->get(route('courses.finished.index'))->assertOk()->assertSee('Ana Gil')->assertDontSee('Eva Gil');
        $this->actingAs(User::factory()->create(['role' => 'teacher', 'campus_id' => $this->picacho->id]))->get(route('courses.finished.index'))->assertForbidden();

        $this->assertSame(3, Enrollment::query()->where('status', 'active')->count());
    }
}
