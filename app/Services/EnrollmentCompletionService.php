<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ProgramLevel;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Cierra la inscripción del nivel anterior cuando el alumno ya pasó al siguiente. #657
 *
 * Se completa solo si el curso ya terminó y el alumno tiene otra inscripción activa en un curso regular
 * vigente que lo continúa: empieza después y es del mismo nivel o de uno posterior de la misma ruta.
 * La familia puede renovar antes de que termine el curso; en ese caso la cierra el repaso diario.
 * Lo que no cumple (sin curso vigente, extracurriculares, otra ruta) no se toca: lo decide el colegio.
 */
class EnrollmentCompletionService
{
    /** @var array<int, list<int>> niveles que siguen a cada nivel, incluido él mismo */
    private array $paths = [];

    /** @return Collection<int, array{enrollment: Enrollment, continued_by: Enrollment}> */
    public function pending(?int $studentId = null): Collection
    {
        return Enrollment::query()
            ->with(['group.course.program', 'group.course.programLevel.program', 'student'])
            ->where('status', 'active')
            ->when($studentId, fn ($query) => $query->where('student_id', $studentId))
            ->orderBy('id')
            ->get()
            ->groupBy('student_id')
            ->filter(fn (Collection $enrollments) => $enrollments->count() > 1)
            ->flatMap(fn (Collection $enrollments) => $enrollments
                ->map(fn (Enrollment $enrollment) => [
                    'enrollment' => $enrollment,
                    'continued_by' => $enrollments->first(fn (Enrollment $other) => $this->continues($enrollment->group?->course, $other->group?->course)),
                ])
                ->filter(fn (array $row) => $row['continued_by'] !== null))
            ->values();
    }

    public function completePreviousFor(int $studentId, string $via, ?int $byUserId = null): int
    {
        $rows = $this->pending($studentId);
        $rows->each(fn (array $row) => $this->complete($row['enrollment'], $row['continued_by'], $via, $byUserId));

        return $rows->count();
    }

    public function complete(Enrollment $enrollment, ?Enrollment $continuedBy, string $via, ?int $byUserId = null): void
    {
        DB::transaction(function () use ($enrollment, $continuedBy, $via, $byUserId): void {
            $enrollment->update(['status' => Enrollment::STATUS_COMPLETED]);
            AuditLog::create([
                'user_id' => $byUserId,
                'action' => 'enrollment.completed',
                'auditable_type' => Enrollment::class,
                'auditable_id' => $enrollment->id,
                'payload' => ['previous_status' => 'active', 'continued_by_enrollment_id' => $continuedBy?->id, 'via' => $via],
            ]);
        });
    }

    private function continues(?Course $previous, ?Course $next): bool
    {
        if (! $previous?->end_date || ! $next?->start_date || $previous->is($next)
            || ! $previous->end_date->lt(today())
            || $next->end_date?->lt(today())
            || ! $next->start_date->gt($previous->start_date ?? $previous->end_date)
            || $previous->isExtracurricular() || $next->isExtracurricular()
            || ! $previous->programLevel || ! $next->program_level_id) {
            return false;
        }

        return in_array((int) $next->program_level_id, $this->pathFrom($previous->programLevel), true);
    }

    /** @return list<int> */
    private function pathFrom(ProgramLevel $level): array
    {
        if (isset($this->paths[$level->id])) {
            return $this->paths[$level->id];
        }

        $path = [];
        for ($current = $level; $current && ! in_array((int) $current->id, $path, true); $current = $current->nextLevel()) {
            $path[] = (int) $current->id;
        }

        return $this->paths[$level->id] = $path;
    }
}
