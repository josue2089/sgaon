<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Cursos cuya fecha de fin ya pasó y que todavía tienen alumnos inscritos como activos. #658 */
final class FinishedCourses
{
    /** @return Builder<Course> */
    public static function query(?User $user): Builder
    {
        return CampusScope::apply(Course::query(), $user)
            ->whereDate('end_date', '<', today()->toDateString())
            ->whereHas('groups.enrollments', fn ($query) => $query->where('status', 'active')->whereHas('student'));
    }

    /**
     * @return Collection<int, array{course: Course, rows: Collection<int, array{enrollment: Enrollment, current: list<string>, last_attended: ?string}>, without_course: int}>
     */
    public static function list(?User $user, ?int $campusId = null, bool $onlyWithoutCourse = false): Collection
    {
        $courses = self::query($user)
            ->when($campusId, fn ($query) => $query->where('campus_id', $campusId))
            ->with(['campus:id,name', 'teacher', 'program', 'programLevel.program'])
            ->orderByDesc('end_date')
            ->orderBy('name')
            ->get();

        $enrollments = Enrollment::query()
            ->with(['student', 'group:id,course_id'])
            ->where('status', 'active')
            ->whereHas('student')
            ->whereHas('group', fn ($query) => $query->whereIn('course_id', $courses->modelKeys()))
            ->get();

        // Otros cursos vigentes del alumno: ayudan a decidir si solo falta cerrar este.
        $current = Enrollment::query()
            ->with('group.course:id,name')
            ->where('status', 'active')
            ->whereIn('student_id', $enrollments->pluck('student_id')->unique())
            ->whereHas('group.course', fn ($query) => $query->where(fn ($date) => $date->whereNull('end_date')->orWhereDate('end_date', '>=', today()->toDateString())))
            ->get()
            ->groupBy('student_id');

        $lastAttended = DB::table('attendance_records')
            ->join('class_sessions', 'class_sessions.id', '=', 'attendance_records.class_session_id')
            ->whereIn('attendance_records.enrollment_id', $enrollments->modelKeys())
            ->whereIn('attendance_records.status', ['present', 'late'])
            ->groupBy('attendance_records.enrollment_id')
            ->selectRaw('attendance_records.enrollment_id, MAX(class_sessions.session_date) as last_date')
            ->pluck('last_date', 'enrollment_id');

        $byCourse = $enrollments->groupBy(fn (Enrollment $enrollment) => $enrollment->group->course_id);

        return $courses->map(function (Course $course) use ($byCourse, $current, $lastAttended, $onlyWithoutCourse) {
            $rows = $byCourse->get($course->id, collect())
                ->map(fn (Enrollment $enrollment) => [
                    'enrollment' => $enrollment,
                    'current' => $current->get($enrollment->student_id, collect())->map(fn (Enrollment $other) => $other->group->course->name)->unique()->values()->all(),
                    'last_attended' => $lastAttended->get($enrollment->id),
                ])
                ->when($onlyWithoutCourse, fn ($rows) => $rows->filter(fn (array $row) => $row['current'] === []))
                ->sortBy(fn (array $row) => mb_strtolower($row['enrollment']->student->full_name))
                ->values()
                ->toBase();

            return ['course' => $course, 'rows' => $rows, 'without_course' => $rows->where('current', [])->count()];
        })->filter(fn (array $item) => $item['rows']->isNotEmpty())->values()->toBase();
    }
}
