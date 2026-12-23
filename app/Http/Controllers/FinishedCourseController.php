<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ScopesCampusAccess;
use App\Models\Course;
use App\Models\Enrollment;
use App\Services\EnrollmentChangeService;
use App\Services\EnrollmentCompletionService;
use App\Support\FinishedCourses;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** "Cursos terminados por cerrar": completar o retirar a los alumnos que quedaron activos. #658 */
class FinishedCourseController extends Controller
{
    use ScopesCampusAccess;

    public function index(Request $request): View
    {
        $filters = $request->validate(['campus_id' => ['nullable', 'integer'], 'only' => ['nullable', 'in:without_course']]);
        $campusId = ! empty($filters['campus_id']) && $this->canAccessCampus((int) $filters['campus_id']) ? (int) $filters['campus_id'] : null;
        $items = FinishedCourses::list($request->user(), $campusId, ($filters['only'] ?? null) === 'without_course');

        return view('courses.finished', [
            'items' => $items,
            'campuses' => $this->allowedCampusesQuery()->orderBy('name')->get(['id', 'name']),
            'campusId' => $campusId,
            'only' => $filters['only'] ?? null,
            'studentsCount' => $items->flatMap(fn (array $item) => $item['rows']->map(fn (array $row) => $row['enrollment']->student_id))->unique()->count(),
            'withoutCourseCount' => $items->flatMap(fn (array $item) => $item['rows']->where('current', [])->map(fn (array $row) => $row['enrollment']->student_id))->unique()->count(),
        ]);
    }

    public function close(Request $request, Course $course, EnrollmentCompletionService $completions, EnrollmentChangeService $changes): RedirectResponse
    {
        $this->authorizeCampus($course->campus_id);
        $data = $request->validate([
            'result' => ['required', 'in:completed,withdrawn'],
            'reason' => ['nullable', 'required_if:result,withdrawn', 'string', 'max:255'],
            'enrollment_ids' => ['required', 'array'],
            'enrollment_ids.*' => ['integer'],
        ], [
            'enrollment_ids.required' => 'Marca al menos un alumno.',
            'result.required' => 'Elige qué hacer con los alumnos marcados.',
            'reason.required_if' => 'Indica el motivo del retiro.',
        ]);
        if (! $course->end_date?->lt(today())) {
            throw ValidationException::withMessages(['course' => 'Este curso todavía no termina.']);
        }

        $ids = collect($data['enrollment_ids'])->map(fn ($id) => (int) $id)->unique();
        $enrollments = Enrollment::query()
            ->whereKey($ids)
            ->where('status', 'active')
            ->whereHas('group', fn ($query) => $query->where('course_id', $course->id))
            ->get();
        if ($enrollments->count() !== $ids->count()) {
            throw ValidationException::withMessages(['enrollment_ids' => 'Algún alumno ya no está activo en este curso. Recarga la página.']);
        }

        DB::transaction(function () use ($enrollments, $data, $completions, $changes, $request): void {
            foreach ($enrollments as $enrollment) {
                if ($data['result'] === 'completed') {
                    $completions->complete($enrollment, null, 'courses.finished', $request->user()->id);
                } else {
                    // El curso ya terminó: lo que quedó sin pagar se sigue debiendo.
                    $changes->withdraw($enrollment, today(), trim($data['reason']), false, $request);
                }
            }
        });

        $count = $enrollments->count();
        $label = $data['result'] === 'completed' ? 'Marcados como completados' : 'Marcados como retirados';

        return back()->with('success', "{$course->name}. {$label}: {$count}.");
    }
}
