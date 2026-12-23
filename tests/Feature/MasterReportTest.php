<?php

namespace Tests\Feature;

use App\Models\AcademicLevel;
use App\Models\Campus;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\ProgramLevel;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use App\Support\MasterReport;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** #655: "Master", alumnos activos por profesor, nivel y grupo. */
class MasterReportTest extends TestCase
{
    use RefreshDatabase;

    private Campus $picacho;

    private Campus $cascada;

    private User $master;

    protected function setUp(): void
    {
        parent::setUp();
        $this->picacho = Campus::create(['name' => 'Picacho', 'code' => 'PIC', 'status' => 'active']);
        $this->cascada = Campus::create(['name' => 'La Cascada', 'code' => 'CAS', 'status' => 'active']);
        $this->master = User::factory()->create(['role' => 'admin', 'is_master' => true, 'campus_id' => $this->picacho->id]);
    }

    private function teacher(string $first, ?Campus $campus = null): Teacher
    {
        return Teacher::create(['campus_id' => ($campus ?? $this->picacho)->id, 'first_name' => $first, 'last_name' => 'Profe', 'status' => 'active']);
    }

    private function group(string $name, array $group = [], array $course = [], ?Campus $campus = null, int $levelIndex = 0): Group
    {
        $campus ??= $this->picacho;
        $level = ProgramLevel::query()->orderBy('program_id')->orderBy('sort_order')->skip($levelIndex)->firstOrFail();
        $course = Course::create($course + [
            'campus_id' => $campus->id,
            'academic_level_id' => AcademicLevel::firstOrCreate(['campus_id' => $campus->id, 'name' => 'HS'])->id,
            'program_id' => $level->program_id, 'program_level_id' => $level->id,
            'name' => 'Curso '.$name, 'start_date' => today()->subMonth(), 'status' => 'active',
        ]);

        return Group::create($group + ['campus_id' => $campus->id, 'course_id' => $course->id, 'name' => $name, 'status' => 'active', 'capacity' => 12, 'schedule' => 'SAB 09:00-12:00']);
    }

    private function student(string $first, ?Group $group = null, string $status = 'active', array $attributes = []): Student
    {
        $student = Student::firstOrCreate(['first_name' => $first, 'last_name' => 'Gil', 'campus_id' => $group?->campus_id ?? $this->picacho->id], $attributes + ['status' => 'active']);
        if ($group) {
            Enrollment::create(['campus_id' => $group->campus_id, 'student_id' => $student->id, 'group_id' => $group->id, 'enrolled_at' => today(), 'status' => $status, 'progress' => 0]);
        }

        return $student;
    }

    public function test_map_groups_by_teacher_and_counts_each_student_once(): void
    {
        $zoe = $this->teacher('Zoe');
        $ana = $this->teacher('Ana');
        $late = $this->group('G-B', ['teacher_id' => $zoe->id], [], null, 1);
        $early = $this->group('G-A', ['teacher_id' => $zoe->id]);
        // Sin profesor en el grupo: vale el titular del curso.
        $byCourse = $this->group('G-C', [], ['teacher_id' => $ana->id]);
        $orphan = $this->group('G-D');
        $this->student('Luis', $early);
        $this->student('Luis', $late);
        $this->student('Eva', $early);
        $this->student('Retirado', $early, 'withdrawn');
        $this->student('Nora', $byCourse);
        $this->student('Leo', $orphan);
        $this->student('Suelta');
        $this->student('Exalumno', null, 'active', ['status' => 'inactive']);

        $report = MasterReport::build($this->master);

        $this->assertSame(['Ana Profe', 'Zoe Profe', null], $report['teachers']->map(fn ($section) => $section['teacher']?->full_name)->all());
        $zoeSection = $report['teachers'][1];
        $this->assertSame(['G-A', 'G-B'], $zoeSection['groups']->pluck('name')->all());
        $this->assertSame(['Eva Gil', 'Luis Gil'], $zoeSection['groups'][0]['students']->map(fn ($item) => $item['student']->full_name)->all());
        $this->assertSame(2, $zoeSection['students_count']);
        $this->assertSame(['students' => 4, 'groups' => 4, 'teachers' => 2, 'ungrouped' => 2], $report['totals']);
        // Retirado del grupo pero con la ficha activa: está activo sin grupo.
        $this->assertSame(['Retirado Gil', 'Suelta Gil'], $report['ungrouped']->map->full_name->all());
        $this->assertNotContains('Retirado Gil', $zoeSection['groups'][0]['students']->map(fn ($item) => $item['student']->full_name)->all());

        $this->actingAs($this->master)->get(route('reports.master'))->assertOk()
            ->assertSee('Zoe Profe')->assertSee('Grupos sin profesor')->assertSee('Alumnos activos sin grupo')
            ->assertSee('Suelta Gil')->assertDontSee('Exalumno Gil');
    }

    public function test_inactive_groups_show_only_with_active_students_and_ended_empty_ones_are_hidden(): void
    {
        $this->student('Ana', $this->group('Con alumnos', ['status' => 'inactive']));
        $this->group('Vacio inactivo', ['status' => 'inactive']);
        $this->group('Vacio terminado', [], ['end_date' => today()->subDay()]);
        $this->group('Vacio vigente');

        $names = MasterReport::build($this->master)['teachers']->flatMap(fn ($section) => $section['groups']->pluck('name'))->sort()->values()->all();

        $this->assertSame(['Con alumnos', 'Vacio vigente'], $names);
        $this->actingAs($this->master)->get(route('reports.master'))->assertSee('Grupo inactivo');
    }

    public function test_filters_by_campus_teacher_level_and_student(): void
    {
        $ana = $this->teacher('Ana');
        $first = $this->group('G-A', ['teacher_id' => $ana->id]);
        $second = $this->group('G-B', [], [], $this->cascada, 1);
        $this->student('José', $first, 'active', ['document_id' => 'V-123']);
        $this->student('Eva', $first);
        $this->student('Leo', $second);
        $names = fn (array $filters) => MasterReport::build($this->master, $filters)['teachers']
            ->flatMap(fn ($section) => $section['groups'])->flatMap(fn ($row) => $row['students']->map(fn ($item) => $item['student']->first_name))->all();

        $this->assertSame(['Leo'], $names(['campus_id' => $this->cascada->id]));
        $this->assertSame(['Eva', 'José'], $names(['teacher_id' => (string) $ana->id]));
        $this->assertSame(['Leo'], $names(['teacher_id' => 'none']));
        $this->assertSame(['Leo'], $names(['level' => 'p'.$second->course->program_level_id]));
        $this->assertSame(['José'], $names(['q' => 'gil jose']));
        $this->assertSame(['José'], $names(['q' => 'v-123']));
        // La búsqueda no altera la ocupación del grupo.
        $this->assertSame(2, MasterReport::build($this->master, ['q' => 'jose'])['teachers'][0]['groups'][0]['enrolled']);
        $this->actingAs($this->master)->get(route('reports.master', ['teacher_id' => 'x']))->assertSessionHasErrors('teacher_id');
    }

    public function test_campus_admin_sees_only_their_campus_and_teachers_have_no_access(): void
    {
        $this->student('Propio', $this->group('G-A'));
        $this->student('Ajeno', $this->group('G-B', [], [], $this->cascada));
        $admin = User::factory()->create(['role' => 'admin', 'is_master' => false, 'campus_id' => $this->picacho->id]);

        $this->actingAs($admin)->get(route('reports.master', ['campus_id' => $this->cascada->id]))->assertOk()
            ->assertSee('Propio Gil')->assertDontSee('Ajeno Gil');
        $csv = $this->actingAs($admin)->get(route('reports.master', ['export' => 'csv']))->streamedContent();
        $this->assertStringContainsString('Propio Gil', $csv);
        $this->assertStringNotContainsString('Ajeno Gil', $csv);

        $teacher = User::factory()->create(['role' => 'teacher', 'campus_id' => $this->picacho->id]);
        $this->assertNotSame(200, $this->actingAs($teacher)->get(route('reports.master'))->status());
    }

    public function test_csv_has_one_row_per_student_and_same_columns(): void
    {
        $group = $this->group('G-A', ['teacher_id' => $this->teacher('Ana')->id]);
        $this->student('Eva', $group);
        $this->student('Luis', $group);
        $this->group('G-Vacio');
        $this->student('Suelta');

        $csv = $this->actingAs($this->master)->get(route('reports.master', ['export' => 'csv']))->assertOk()->streamedContent();
        $rows = array_map(fn ($line) => str_getcsv($line, ';', '"', '\\'), explode("\n", trim($csv)));

        $this->assertCount(5, $rows);
        foreach ($rows as $row) {
            $this->assertCount(count(MasterReport::CSV_HEADERS), $row);
        }
        $this->assertSame('Eva Gil', $rows[1][8]);
        $this->assertSame('(sin alumnos)', $rows[3][8]);
        $this->assertSame('Sin grupo', $rows[4][2]);
    }

    public function test_queries_do_not_grow_with_groups(): void
    {
        $count = function (): int {
            DB::flushQueryLog();
            DB::enableQueryLog();
            MasterReport::build($this->master);

            return count(DB::getQueryLog());
        };
        $this->student('Uno', $this->group('G-1', ['teacher_id' => $this->teacher('T1')->id]));
        $before = $count();
        foreach (range(2, 6) as $n) {
            $this->student('Alumno'.$n, $this->group('G-'.$n, ['teacher_id' => $this->teacher('T'.$n)->id]));
        }

        $this->assertSame($before, $count());
    }
}
