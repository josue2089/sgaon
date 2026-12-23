<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Group;
use App\Models\Student;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * "Master": el mapa completo de grupos y alumnos activos, por profesor y nivel. #655
 *
 * - Alumno activo en un grupo = inscripción activa (la misma regla que Solvencia).
 * - El profesor es el del grupo; si el grupo no tiene, el titular del curso.
 * - Un grupo inactivo con inscripciones activas también sale, marcado: si no, esos alumnos no se verían.
 * - Un alumno en dos grupos sale en los dos, pero cuenta una sola vez en los totales.
 */
final class MasterReport
{
    /**
     * @param  array{campus_id?: ?int, teacher_id?: int|string|null, level?: ?string, q?: ?string}  $filters
     * @return array{teachers: Collection<int, array<string, mixed>>, ungrouped: Collection<int, Student>, totals: array<string, int>, teacherOptions: Collection<int, string>, levelOptions: Collection<string, string>}
     */
    public static function build(?User $user, array $filters = []): array
    {
        $campusId = $filters['campus_id'] ?? null;
        $teacherId = (string) ($filters['teacher_id'] ?? '');
        $level = (string) ($filters['level'] ?? '');
        $search = self::fold((string) ($filters['q'] ?? ''));

        $groups = CampusScope::apply(Group::query(), $user)
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where(fn ($query) => $query->where('status', 'active')
                ->orWhereHas('enrollments', fn ($enrollments) => $enrollments->where('status', 'active')))
            ->with([
                'campus:id,name', 'teacher', 'course.teacher', 'course.scheduleTemplate', 'course.program', 'course.level',
                'course.programLevel.program', 'course.courseLevel',
                'enrollments' => fn ($query) => $query->where('status', 'active')->whereHas('student')->with('student.representatives'),
            ])
            ->get()
            ->map(fn (Group $group) => self::groupRow($group))
            ->reject(fn (array $row) => $row['ended'] && $row['students']->isEmpty());

        $teacherOptions = $groups->whereNotNull('teacher')->mapWithKeys(fn (array $row) => [$row['teacher']->id => $row['teacher']->full_name])
            ->sortBy(fn (string $name) => self::fold($name));
        $levelOptions = $groups->sortBy('level_sort')->mapWithKeys(fn (array $row) => [$row['level_key'] => $row['level_label']]);

        $rows = $groups
            ->when($teacherId === 'none', fn ($rows) => $rows->whereNull('teacher'))
            ->when($teacherId !== '' && $teacherId !== 'none', fn ($rows) => $rows->filter(fn (array $row) => (int) $row['teacher']?->id === (int) $teacherId))
            ->when($level !== '', fn ($rows) => $rows->where('level_key', $level))
            ->when($search !== '', fn ($rows) => $rows
                ->map(fn (array $row) => ['students' => $row['students']->filter(fn (array $item) => self::matches($item['student'], $search))->values()] + $row)
                ->filter(fn (array $row) => $row['students']->isNotEmpty()));

        $teachers = $rows->groupBy(fn (array $row) => $row['teacher']?->id ?? 0)
            ->map(fn (Collection $teacherRows) => [
                'teacher' => $teacherRows->first()['teacher'],
                'groups' => $teacherRows->sortBy([['level_sort', 'asc'], ['name', 'asc'], ['id', 'asc']])->values(),
                'students_count' => self::uniqueStudents($teacherRows),
            ])
            // Los grupos sin profesor van al final.
            ->sortBy(fn (array $section) => $section['teacher'] ? '0'.self::fold($section['teacher']->full_name) : '1')
            ->values();

        // Con filtro de profesor o nivel no aplica: estos alumnos no tienen ninguno.
        $ungrouped = $teacherId !== '' || $level !== '' ? collect() : self::ungrouped($user, $campusId, $search);

        return [
            'teachers' => $teachers,
            'ungrouped' => $ungrouped,
            'totals' => [
                'students' => self::uniqueStudents($rows),
                'groups' => $rows->count(),
                'teachers' => $teachers->whereNotNull('teacher')->count(),
                'ungrouped' => $ungrouped->count(),
            ],
            'teacherOptions' => $teacherOptions,
            'levelOptions' => $levelOptions,
        ];
    }

    /** @return array<string, mixed> */
    private static function groupRow(Group $group): array
    {
        $course = $group->course;
        [$levelKey, $levelLabel, $levelSort] = self::levelOf($course);

        return [
            'id' => $group->id,
            'name' => $group->name,
            'course' => $course,
            'teacher' => $group->teacher ?? $course?->teacher,
            'level_key' => $levelKey,
            'level_label' => $levelLabel,
            'level_sort' => $levelSort,
            'schedule' => $course?->scheduleTemplate?->compact_label ?: $group->schedule,
            'campus_name' => $group->campus?->name ?? 'N/D',
            'capacity' => $group->capacity,
            'inactive' => $group->status !== 'active',
            'ended' => (bool) $course?->end_date?->lt(today()),
            'enrolled' => $group->enrollments->unique('student_id')->count(),
            'students' => $group->enrollments->unique('student_id')
                ->map(fn (Enrollment $enrollment) => ['student' => $enrollment->student, 'enrolled_at' => $enrollment->enrolled_at])
                ->sortBy(fn (array $item) => self::fold($item['student']->full_name))
                ->values(),
        ];
    }

    /** @return array{0: string, 1: string, 2: string} clave, etiqueta y orden */
    private static function levelOf(?Course $course): array
    {
        $program = $course?->programLevel?->program ?? $course?->program;
        $prefix = ($program?->is_extracurricular ? '1' : '0').sprintf('%06d', $program?->id ?? 999999);

        if ($level = $course?->programLevel) {
            return ['p'.$level->id, $level->name, $prefix.sprintf('%06d', $level->sort_order ?? 0)];
        }
        if ($course?->isExtracurricular()) {
            return ['x'.$program->id, $program->name, $prefix.'000000'];
        }
        if ($level = $course?->courseLevel) {
            return ['c'.$level->id, $level->name, $prefix.'900000'.self::fold($level->name)];
        }
        if ($level = $course?->level) {
            // Cada sede tiene su propio nivel académico: se agrupan por nombre.
            return ['a'.self::fold($level->name), $level->name, $prefix.'950000'.self::fold($level->name)];
        }

        return ['none', 'Sin nivel', '9'];
    }

    /** @return Collection<int, Student> */
    private static function ungrouped(?User $user, ?int $campusId, string $search): Collection
    {
        return CampusScope::apply(Student::query(), $user)
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->where('status', 'active')
            ->whereDoesntHave('enrollments', fn ($query) => $query->where('status', 'active')->whereHas('group'))
            ->with(['campus:id,name', 'representatives'])
            ->get()
            ->when($search !== '', fn ($students) => $students->filter(fn (Student $student) => self::matches($student, $search)))
            ->sortBy(fn (Student $student) => self::fold($student->full_name))
            ->values()
            ->toBase();
    }

    private static function uniqueStudents(Collection $rows): int
    {
        return $rows->flatMap(fn (array $row) => $row['students']->map(fn (array $item) => $item['student']->id))->unique()->count();
    }

    private static function matches(Student $student, string $search): bool
    {
        $haystack = self::fold($student->full_name.' '.$student->document_id);

        return collect(explode(' ', $search))->filter()->every(fn (string $word) => str_contains($haystack, $word));
    }

    private static function fold(string $value): string
    {
        return trim(mb_strtolower(\Illuminate\Support\Str::ascii($value)));
    }

    /** @return iterable<int, list<mixed>> una fila por alumno; los grupos vacíos llevan una fila sin alumno */
    public static function csvRows(array $report): iterable
    {
        foreach ($report['teachers'] as $section) {
            foreach ($section['groups'] as $row) {
                $base = [$section['teacher']?->full_name ?? 'Sin profesor', $row['level_label'], $row['name'], $row['schedule'], $row['campus_name'], $row['capacity'], $row['enrolled']];
                if ($row['students']->isEmpty()) {
                    yield [...$base, null, '(sin alumnos)', null, null, null, null];
                }
                foreach ($row['students'] as $index => $item) {
                    yield [...$base, $index + 1, ...self::studentCells($item['student']), $item['enrolled_at']?->format('d/m/Y')];
                }
            }
        }
        foreach ($report['ungrouped'] as $index => $student) {
            yield ['', '', 'Sin grupo', '', $student->campus?->name, null, null, $index + 1, ...self::studentCells($student), null];
        }
    }

    /** @return list<?string> */
    private static function studentCells(Student $student): array
    {
        $representative = $student->representatives->first();

        return [$student->full_name, $student->document_id, $representative?->full_name, $representative?->mobile_phone ?: $representative?->phone];
    }

    public const CSV_HEADERS = ['Profesor', 'Nivel', 'Grupo', 'Horario', 'Sede', 'Cupo', 'Alumnos en el grupo', 'N.º', 'Alumno', 'Cédula', 'Representante', 'Teléfono', 'Inscrito desde'];
}
