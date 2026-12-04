{{-- Sesiones y programa del curso. #559 --}}
<div class="card table-card">
    <div class="section-head">
        <h2 class="section-title">Sesiones y programa</h2>
        <div class="entity-sub">
            Cada fila permite ir rápido a asistencia.
            @if($course->isExtracurricular())
                Curso extracurricular: {{ $sessions->count() }} clase(s) hasta el {{ $course->end_date?->format('d/m/Y') ?? 'N/D' }}.
            @endif
        </div>
    </div>
    @if($course->isExtracurricular() && $course->managedGroup)
        <form method="POST" action="{{ route('courses.extra-sessions.store', $course) }}" class="fi-filter-bar">
            @csrf
            <label for="extra-session-date">Agregar clase extra</label>
            <input id="extra-session-date" type="date" name="session_date" value="{{ old('session_date') }}" required>
            <input type="time" name="starts_at" value="{{ old('starts_at') }}" title="Hora de inicio (opcional, por defecto la del horario)">
            <input type="time" name="ends_at" value="{{ old('ends_at') }}" title="Hora de fin (opcional, por defecto la del horario)">
            <button class="btn secondary" type="submit">Agregar clase</button>
        </form>
    @endif
    @if($sessions->count() > 0)
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Fecha</th>
                    <th scope="col">Horario</th>
                    <th scope="col">Programa planificado</th>
                    <th scope="col">Programa ejecutado</th>
                    <th scope="col">Estado programa</th>
                    <th scope="col">Observación</th>
                    <th scope="col">Asistencia</th>
                </tr>
                </thead>
                <tbody>
                @foreach($sessions as $session)
                    <tr>
                        <td>{{ $session->sequence ?: $loop->iteration }}</td>
                        <td>
                            {{ $session->session_date?->format('d/m/Y') ?? 'N/D' }}
                            @if(in_array($session->id, $holidaySessionIds ?? [], true))
                                @include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Feriado / sin clase'])
                            @endif
                            @if($session->is_extra)
                                @include('partials.ui.status-badge', ['tone' => 'info', 'text' => 'Clase extra'])
                            @endif
                            @if($session->date_locked && $session->rescheduled_from)
                                @include('partials.ui.status-badge', ['tone' => 'info', 'text' => 'Movida · antes '.$session->rescheduled_from->format('d/m')])
                            @endif
                        </td>
                        <td>{{ ($session->starts_at && $session->ends_at) ? substr($session->starts_at, 0, 5).' - '.substr($session->ends_at, 0, 5) : 'N/D' }}</td>
                        <td>
                            <div class="table-title">{{ $session->planned_class_label ?: 'Clase pendiente' }}</div>
                            <div class="table-sub">{{ $session->planned_unit ?: 'Sin unidad' }}</div>
                            <div class="table-sub">{{ $session->planned_content ?: 'Sin contenido planificado' }}</div>
                        </td>
                        <td>{{ $session->topic ?: 'Sin ejecución cargada' }}</td>
                        <td>
                            @if($session->program_status === 'on_track')
                                @include('partials.ui.status-badge', ['tone' => 'ok', 'text' => 'Al día'])
                            @elseif($session->program_status === 'delayed')
                                @include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Con retraso'])
                            @else
                                <span class="entity-sub">Sin indicar</span>
                            @endif
                        </td>
                        <td>{{ $session->program_notes ?: 'Sin observación' }}</td>
                        <td class="table-actions">
                            @if($session->canRecordAttendance())
                                <a href="{{ route('attendance.index', ['class_session_id' => $session->id]) }}">Asistencia</a>
                            @else
                                <a href="{{ route('attendance.index', ['class_session_id' => $session->id]) }}">Ver sesión</a>
                            @endif
                            <a href="{{ route('sessions.edit', ['session' => $session, 'redirect_to' => 'course']) }}">Editar fecha</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">No hay sesiones generadas para este curso.</div>
    @endif
</div>
