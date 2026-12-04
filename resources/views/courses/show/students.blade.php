{{-- Estudiantes del curso. #559 --}}
<div class="card table-card">
    <div class="section-head">
        <h2 class="section-title">Estudiantes del curso</h2>
        <div class="entity-sub">{{ $group?->enrollments?->count() ?? 0 }} inscritos</div>
    </div>
    @if($group && $group->enrollments->count() > 0)
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Alumno</th>
                    <th scope="col">Email</th>
                    <th scope="col">Estatus</th>
                    <th scope="col">Progreso</th>
                    <th scope="col"><span class="sr-only">Acciones</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($group->enrollments as $enrollment)
                    <tr>
                        <td>{{ $enrollment->student?->full_name ?? 'N/D' }}</td>
                        <td>{{ $enrollment->student?->email ?: 'Sin email' }}</td>
                        <td>@include('partials.ui.status', ['status' => $enrollment->status, 'domain' => 'enrollment'])</td>
                        <td>{{ (int) $enrollment->progress }}%</td>
                        <td class="table-actions">
                            @include('partials.enrollments.change-actions', ['enrollment' => $enrollment])
                            @if(! $enrollment->attendance_records_count && ! $enrollment->charges_count)
                                <form method="POST" action="{{ route('courses.students.remove', [$course, $enrollment]) }}" data-confirm="¿Quitar este alumno del curso? No tiene asistencia ni cargos, así que se borra la inscripción." data-confirm-danger>
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn-link-danger" type="submit">Quitar</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">Todavía no hay estudiantes inscritos en este curso.</div>
    @endif
</div>
