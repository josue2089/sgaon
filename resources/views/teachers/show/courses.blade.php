{{-- Cursos del profesor. #559 --}}
<div class="card table-card" id="cursos">
    <div class="section-head">
        <h2 class="section-title">Cursos asignados</h2>
        <div class="entity-sub">{{ $courses->count() }} de {{ $allCoursesCount }} cursos visibles con el filtro actual</div>
    </div>
    @if($courses->count() > 0)
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Curso</th>
                    <th scope="col">Nivel</th>
                    <th scope="col">Período</th>
                    <th scope="col">Horario</th>
                    <th scope="col">Estudiantes</th>
                    <th scope="col">Progreso</th>
                    <th scope="col">Fechas</th>
                    <th scope="col"><span class="sr-only">Acciones</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($courses as $course)
                    @php
                        $sessions = $course->managedGroup?->sessions ?? collect();
                        $completed = $sessions->where('attendance_records_count', '>', 0)->count();
                        $planned = $sessions->count();
                        $students = $course->managedGroup?->enrollments?->count() ?? 0;
                    @endphp
                    <tr>
                        <td>
                            <div class="table-title">{{ $course->name }}</div>
                            <div class="table-sub">{{ $course->code ?: 'Sin código' }}</div>
                        </td>
                        <td>{{ $course->programLevel ? $course->programLevel->sort_order.'/'.$course->programLevel->program_total.' · '.$course->programLevel->name : ($course->courseLevel ? $course->courseLevel->scale_position.'/'.$course->courseLevel->scale_total.' · '.$course->courseLevel->name : ($course->level?->name ?? 'N/D')) }}</td>
                        <td>{{ $course->period?->code ?? 'N/D' }}</td>
                        <td>{{ $course->scheduleTemplate?->display_label ?? 'N/D' }}</td>
                        <td>{{ $students }}</td>
                        <td>{{ $completed }} / {{ $planned }} sesiones</td>
                        <td>
                            <div>{{ $course->start_date?->format('d/m/Y') ?? 'N/D' }}</div>
                            <div class="table-sub">{{ $course->end_date?->format('d/m/Y') ?? 'N/D' }}</div>
                        </td>
                        <td class="table-actions">
                            <a href="{{ route('courses.show', $course) }}">Ver curso</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">Este profesor todavía no tiene cursos asignados.</div>
    @endif
</div>
