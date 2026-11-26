{{-- Calendario del profesor. #559 --}}
<div class="card table-card" id="calendario">
    <div class="section-head">
        <div>
            <h2 class="section-title">Calendario semanal</h2>
            <div class="entity-sub">Ocupación real del profesor para la semana del {{ $weekStart->format('d/m/Y') }} al {{ $weekEnd->format('d/m/Y') }}</div>
        </div>
        <div class="form-actions">
            <a class="btn secondary" href="{{ route('teachers.show', array_merge(['teacher' => $teacher], request()->except('week_start') + ['week_start' => $weekStart->copy()->subWeek()->toDateString()])) }}">Semana anterior</a>
            <a class="btn secondary" href="{{ route('teachers.show', array_merge(['teacher' => $teacher], request()->except('week_start') + ['week_start' => now()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString()])) }}">Semana actual</a>
            <a class="btn secondary" href="{{ route('teachers.show', array_merge(['teacher' => $teacher], request()->except('week_start') + ['week_start' => $weekStart->copy()->addWeek()->toDateString()])) }}">Semana siguiente</a>
        </div>
    </div>
    @if($calendarRows->count() > 0)
        <div class="teacher-calendar-wrap">
            <table class="teacher-calendar-table">
                <thead>
                <tr>
                    <th scope="col">Horario</th>
                    @foreach($weekDays as $day)
                        <th scope="col">{{ $day['label'] }}</th>
                    @endforeach
                </tr>
                </thead>
                <tbody>
                @foreach($calendarRows as $row)
                    <tr>
                        <td class="teacher-calendar-slot">
                            <div class="table-title">{{ $row['schedule']->compact_label }}</div>
                            <div class="table-sub">{{ $row['schedule']->display_label }}</div>
                        </td>
                        @foreach($row['cells'] as $cell)
                            <td class="teacher-calendar-cell {{ $cell['occupied'] ? 'is-occupied' : ($cell['available'] ? 'is-available' : 'is-off') }}">
                                @if($cell['occupied'])
                                    <div class="teacher-calendar-badge">Ocupado</div>
                                    <div class="teacher-calendar-title">{{ $cell['session']->group?->course?->name ?? 'Curso asignado' }}</div>
                                    <div class="teacher-calendar-sub">{{ $cell['session']->planned_class_label ?: ($cell['session']->topic ?: 'Sesión planificada') }}</div>
                                    <a class="teacher-calendar-link" href="{{ route('attendance.index', ['class_session_id' => $cell['session']->id]) }}">{{ $cell['session']->canRecordAttendance() ? 'Asistencia' : 'Ver sesión' }}</a>
                                @elseif($cell['available'])
                                    <div class="teacher-calendar-badge teacher-calendar-badge--available">Disponible</div>
                                    <div class="teacher-calendar-sub">Sin curso programado</div>
                                @else
                                    <div class="teacher-calendar-sub">No aplica</div>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">No hay horarios activos para construir el calendario de este profesor.</div>
    @endif
</div>
