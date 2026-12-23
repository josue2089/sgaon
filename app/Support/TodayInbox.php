<?php

namespace App\Support;

use App\Models\Charge;
use App\Models\ChargePaymentRequest;
use App\Models\ClassSession;
use App\Models\Enrollment;
use App\Models\ExchangeRate;
use App\Models\MakeupBooking;
use App\Models\MakeupRequest;
use App\Models\Student;
use App\Models\Teacher;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;

/**
 * Bandeja "Hoy" del dashboard: pendientes con su cantidad y un enlace directo para resolverlos.
 * Todos los conteos respetan la sede del usuario; el profesor solo ve sus clases.
 */
class TodayInbox
{
    /**
     * @return array<int, array{key: string, label: string, hint: string, count: int, url: string, action: string, tone: string}>
     */
    /**
     * La bandeja del inicio, guardada 60 segundos por usuario (#454). Los correos diarios usan for() sin caché.
     *
     * @return list<array<string, mixed>>
     */
    public static function cachedFor(User $user, ?Teacher $teacher = null): array
    {
        return Cache::remember('today-inbox:'.$user->id, 60, fn () => self::for($user, $teacher));
    }

    public static function for(User $user, ?Teacher $teacher = null): array
    {
        $today = now()->toDateString();
        // Un usuario profesor siempre se limita a sus clases, aunque no tenga ficha (entonces no ve ninguna). #446
        $isTeacher = $user->role === User::ROLE_TEACHER;
        $teacher ??= $isTeacher ? Teacher::forUser($user) : null;
        $pendingAttendance = fn () => CampusScope::apply(
            ClassSession::query()
                ->whereDoesntHave('attendanceRecords')
                ->whereHas('group.enrollments', fn ($query) => $query->attended())
                ->when($teacher || $isTeacher, fn ($query) => Teacher::constrainSessions($query, $teacher)),
            $user
        );

        $sessionsWithoutAttendance = $pendingAttendance()->whereDate('session_date', $today)->count();
        $pastWithoutAttendance = $pendingAttendance()
            ->whereDate('session_date', '<', $today)
            ->whereDate('session_date', '>=', now()->subDays(14)->toDateString())
            ->count();

        $items = [
            self::item('attendance', 'Clases de hoy sin asistencia', 'Grupos con alumnos que todavía no tienen la asistencia tomada.', $sessionsWithoutAttendance, 'attendance.index', [], 'Tomar asistencia', 'warn'),
            self::item('attendance_past', 'Clases pasadas sin asistencia', 'De los últimos 14 días. Tómala para que cuenten las faltas y las recuperativas.', $pastWithoutAttendance, 'attendance.index', ['pending' => 1], 'Ver clases', 'danger'),
        ];

        if ($teacher || $isTeacher) {
            $items[] = self::item('teacher_makeups', 'Tus recuperativas próximas', 'Alumnos reservados en tus recuperativas de hoy a 7 días.', self::teacherMakeupBookings($teacher)->count(), 'teacher.makeups.index', [], 'Ver recuperativas', 'info');
        }

        if ($user->role !== User::ROLE_ADMIN) {
            return array_values(array_filter($items));
        }

        $canFinance = $user->hasPermission('finance.manage');

        if ($canFinance) {
            $proofs = CampusScope::apply(
                ChargePaymentRequest::query()->where('status', ChargePaymentRequest::STATUS_PENDING_VALIDATION),
                $user
            )->count();
            $items[] = self::item('proofs', 'Comprobantes del portal por validar', 'Pagos que enviaron alumnos o representantes desde el portal.', $proofs, 'finance.index', [], 'Validar', 'warn', '#comprobantes');
        }

        $makeupsToValidate = CampusScope::apply(MakeupRequest::query()->where('status', MakeupRequest::STATUS_PENDING_VALIDATION), $user)->count();
        $makeupsToBook = CampusScope::apply(MakeupRequest::query()->where('status', MakeupRequest::STATUS_APPROVED_FOR_BOOKING), $user)->count();
        $items[] = self::item('makeups_validate', 'Recuperativas por validar', 'Solicitudes con soporte o pago por revisar.', $makeupsToValidate, 'makeups.index', ['status' => MakeupRequest::STATUS_PENDING_VALIDATION], 'Revisar', 'warn');
        $items[] = self::item('makeups_book', 'Recuperativas por reservar', 'Aprobadas y pagadas, sin clase reservada todavía.', $makeupsToBook, 'makeups.index', ['status' => MakeupRequest::STATUS_APPROVED_FOR_BOOKING], 'Reservar', 'info');

        if ($canFinance) {
            $overdue = CampusScope::apply(
                Charge::query()
                    ->whereNull('voided_at')
                    ->whereIn('status', ['pending', 'partial', 'overdue'])
                    ->whereDate('due_date', '<', now()->subDays(30)->toDateString()),
                $user
            );
            $items[] = self::item('overdue_30', 'Cargos vencidos hace más de 30 días', (clone $overdue)->distinct('student_id')->count('student_id').' alumnos con mora crítica.', (clone $overdue)->count(), 'reports.payments', ['status' => 'overdue'], 'Ver mora', 'danger');

            $extracurricular = CampusScope::apply(
                Charge::query()
                    ->whereNull('voided_at')
                    ->whereIn('status', ['pending', 'partial', 'overdue'])
                    ->whereBetween('due_date', [now()->startOfMonth()->toDateString(), now()->endOfMonth()->toDateString()])
                    ->whereHas('course.program', fn ($query) => $query->where('is_extracurricular', true)),
                $user
            )->count();
            // Sin ninguna tasa guardada (instalación nueva) no hay nada que comparar; la página lo muestra.
            $latestRates = collect(['USD', 'EUR'])->map(fn ($code) => ExchangeRate::latestFor($code))->filter();
            $staleRates = $latestRates->filter(fn (ExchangeRate $rate) => $rate->isStale());
            $oldest = $staleRates->sortBy('effective_at')->first();
            $items[] = self::item('bcv_stale', 'Tasa BCV desactualizada', $oldest
                ? 'La última tasa guardada es del '.$oldest->effective_at->format('d/m/Y').'. Los pagos en Bs usan esa tasa.'
                : 'Las tasas USD y EUR están al día.', $staleRates->count(), 'settings.exchange-rates.index', [], 'Revisar tasas', 'danger');

            $items[] = self::item('extracurricular', 'Mensualidades extracurriculares del mes', 'Cuotas de este mes que siguen sin pagarse.', $extracurricular, 'finance.index', [], 'Ver cobros', 'info');
        }

        $portalRenewals = CampusScope::apply(
            Enrollment::query()->where('renewed_from_portal_at', '>=', now()->subDay()),
            $user
        )->count();
        $items[] = self::item('portal_renewals', 'Renovaciones desde el portal', 'Familias que inscribieron al siguiente nivel en las últimas 24 horas.', $portalRenewals, 'enrollments.index', ['source' => 'portal'], 'Ver inscripciones', 'info');

        $items[] = self::item('finished_courses', 'Cursos terminados por cerrar', 'Ya pasó su fecha de fin y todavía tienen alumnos activos.', FinishedCourses::query($user)->count(), 'courses.finished.index', [], 'Revisar cursos', 'warn');

        $withoutEnrollment = CampusScope::apply(
            Student::query()
                ->where('status', 'active')
                ->whereDoesntHave('enrollments', fn ($query) => $query->where('status', 'active')),
            $user
        )->count();
        $items[] = self::item('no_enrollment', 'Alumnos activos sin inscripción', 'Están activos pero no tienen curso: inscríbelos o pásalos a histórico.', $withoutEnrollment, 'students.index', ['enrollment' => 'none'], 'Ver alumnos', 'info');

        if ($user->isMasterAdmin()) {
            // #634: correos o tareas que fallaron, o el envío en pausa.
            $health = QueueHealth::summary();
            $items[] = self::item('queue_health', 'Correos o tareas que fallaron', match (true) {
                $health['paused'] => 'El envío de correos está en pausa.',
                $health['failed'] > 0 => 'En las últimas 24 horas. Error más frecuente: '.$health['top_error'],
                default => 'Los correos y tareas de las últimas 24 horas salieron bien.',
            }, $health['failed'] + ($health['paused'] ? 1 : 0), 'data-health.index', [], 'Revisar', 'danger', '#correo-cola');
        }

        return array_values(array_filter($items));
    }

    /** Reservas activas en las recuperativas del profesor entre hoy y 7 días. #446 */
    public static function teacherMakeupBookings(?Teacher $teacher): Builder
    {
        return MakeupBooking::query()
            ->where('status', 'reserved')
            ->whereHas('makeupSession', fn ($session) => $session
                ->where('teacher_id', $teacher?->id ?? -1)
                ->whereNotIn('status', ['cancelled'])
                ->whereDate('session_date', '>=', now()->toDateString())
                ->whereDate('session_date', '<=', now()->addDays(7)->toDateString()));
    }

    private static function item(string $key, string $label, string $hint, int $count, string $route, array $params, string $action, string $tone, string $anchor = ''): ?array
    {
        if (! Route::has($route)) {
            return null;
        }

        return [
            'key' => $key,
            'label' => $label,
            'hint' => $hint,
            'count' => $count,
            'url' => route($route, $params).$anchor,
            'action' => $action,
            'tone' => $count > 0 ? $tone : 'ok',
        ];
    }
}
