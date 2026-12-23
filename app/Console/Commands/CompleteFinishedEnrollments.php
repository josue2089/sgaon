<?php

namespace App\Console\Commands;

use App\Models\Enrollment;
use App\Services\EnrollmentCompletionService;
use Illuminate\Console\Command;

/** Completa las inscripciones de cursos terminados cuyos alumnos ya están en el nivel que sigue. #657 */
class CompleteFinishedEnrollments extends Command
{
    protected $signature = 'enrollments:complete-finished
        {--dry-run : Muestra cuántas se completarían sin guardar}
        {--list : Muestra cada inscripción (solo identificadores)}';

    protected $description = 'Completa la inscripción anterior de los alumnos que ya pasaron de nivel';

    public function handle(EnrollmentCompletionService $service): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $rows = $service->pending();

        foreach ($rows as $row) {
            if ($this->option('list')) {
                $this->line("Inscripción #{$row['enrollment']->id} (alumno #{$row['enrollment']->student_id}): {$row['enrollment']->group->course->programLevel->code} → {$row['continued_by']->group->course->programLevel?->code}");
            }
            if (! $dryRun) {
                $service->complete($row['enrollment'], $row['continued_by'], 'enrollments:complete-finished');
            }
        }

        $students = $rows->map(fn (array $row) => $row['enrollment']->student_id)->unique()->count();
        $this->info(($dryRun ? '[dry-run] Se completarían ' : 'Se completaron ').$rows->count()." inscripciones de {$students} alumnos.");

        $left = Enrollment::query()
            ->where('status', 'active')
            ->whereHas('group.course', fn ($query) => $query->whereDate('end_date', '<', today()->toDateString()))
            ->when($dryRun, fn ($query) => $query->whereNotIn('id', $rows->map(fn (array $row) => $row['enrollment']->id)->all()))
            ->count();
        $this->line("Quedan {$left} inscripciones activas en cursos terminados para que las revise el colegio.");

        return self::SUCCESS;
    }
}
