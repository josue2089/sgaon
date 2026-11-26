{{-- Estudiantes del profesor. #559 --}}
<div class="card table-card" id="estudiantes">
    <div class="section-head">
        <h2 class="section-title">Estudiantes asignados</h2>
        <div class="entity-sub">{{ $summary['students_total'] }} estudiantes únicos</div>
    </div>
    @if($studentRows->count() > 0)
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                <tr>
                    <th scope="col">Alumno</th>
                    <th scope="col">Curso</th>
                    <th scope="col">Email</th>
                    <th scope="col">Estatus</th>
                    <th scope="col">Progreso</th>
                    <th scope="col"><span class="sr-only">Acciones</span></th>
                </tr>
                </thead>
                <tbody>
                @foreach($studentRows as $row)
                    <tr>
                        <td>{{ $row['student']->full_name }}</td>
                        <td>{{ $row['course']->name }}</td>
                        <td>{{ $row['student']->email ?: 'Sin email' }}</td>
                        <td>{{ \App\Support\StatusLabel::label($row['enrollment']->status, 'enrollment') }}</td>
                        <td>{{ (int) $row['enrollment']->progress }}%</td>
                        <td class="table-actions">
                            <a href="{{ route('students.show', $row['student']) }}">Ver alumno</a>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @else
        <div class="empty-state">Todavía no hay estudiantes vinculados a este profesor.</div>
    @endif
</div>
