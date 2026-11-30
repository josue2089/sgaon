{{-- Agenda del profesor. #559 --}}
<div class="card table-card" id="agenda">
    <div class="section-head">
        <h2 class="section-title">Agenda próxima</h2>
        <div class="entity-sub">{{ $upcomingSessions->count() }} sesiones próximas</div>
    </div>
    @if($upcomingSessions->count() > 0)
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Fecha</th>
                    <th scope="col">Hora</th>
                    <th scope="col">Curso</th>
                    <th scope="col">Nivel</th>
                    <th scope="col">Programa</th>
                    <th scope="col"><span class="sr-only">Acciones</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($upcomingSessions as $session)
                    <tr>
                        <td>{{ $session->session_date?->format('d/m/Y') ?? 'N/D' }}</td>
                        <td>{{ ($session->starts_at && $session->ends_at) ? substr($session->starts_at, 0, 5).' - '.substr($session->ends_at, 0, 5) : 'N/D' }}</td>
                        <td>{{ $session->group?->course?->name ?? 'N/D' }}</td>
                        <td>{{ $session->group?->course?->programLevel?->name ?? $session->group?->course?->courseLevel?->name ?? 'N/D' }}</td>
                        <td>{{ $session->topic ?: 'Pendiente' }}</td>
                        <td class="table-actions">
                            <a href="{{ route('attendance.index', ['class_session_id' => $session->id]) }}">{{ $session->canRecordAttendance() ? 'Asistencia' : 'Ver sesión' }}</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">No hay sesiones futuras programadas para este profesor.</div>
    @endif
</div>
