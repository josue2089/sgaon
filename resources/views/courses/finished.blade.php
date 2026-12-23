@extends('layouts.app')
@section('content')
{{-- Cursos con fecha de fin pasada y alumnos todavía activos. #658 --}}
<x-ui.page-header title="Cursos terminados por cerrar" subtitle="Ya pasó su fecha de fin y todavía tienen alumnos inscritos como activos.">
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('courses.index') }}">Volver a cursos</a>
    </x-slot:actions>
</x-ui.page-header>

<div class="card">
    <ul class="finished-help">
        <li><strong>Si el grupo continúa:</strong> usa «Abrir siguiente nivel». Al inscribir a los alumnos, este curso queda completado solo.</li>
        <li><strong>Si el alumno terminó y no sigue por ahora:</strong> márcalo como «Completó el curso».</li>
        <li><strong>Si dejó de asistir:</strong> márcalo como «Se retiró».</li>
        <li><strong>Si el curso sigue en clases:</strong> corrige su fecha en «Editar curso».</li>
    </ul>
    <p class="entity-sub">Las notas, la asistencia y los cargos no cambian. Lo que esté sin pagar se sigue debiendo.</p>
</div>

<form method="GET" action="{{ route('courses.finished.index') }}" class="card">
    <div class="fi-filter-bar finished-bar">
        @if($campuses->count() > 1)
            <select name="campus_id" aria-label="Sede">
                <option value="">Todas las sedes</option>
                @foreach($campuses as $campus)
                    <option value="{{ $campus->id }}" @selected($campusId === $campus->id)>{{ $campus->name }}</option>
                @endforeach
            </select>
        @endif
        <select name="only" aria-label="Alumnos">
            <option value="">Todos los alumnos</option>
            <option value="without_course" @selected($only === 'without_course')>Solo sin curso vigente</option>
        </select>
        <button class="btn secondary" type="submit">Filtrar</button>
    </div>
</form>

<div class="soft-kpi-grid soft-kpi-grid-3">
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Cursos por cerrar', 'value' => $items->count()])
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Alumnos', 'value' => $studentsCount])
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Sin curso vigente', 'value' => $withoutCourseCount])
</div>

@forelse($items as $item)
    @php($course = $item['course'])
    <div class="card table-card" id="curso-{{ $course->id }}">
        <div class="section-head section-head-tight">
            <div>
                <h2 class="section-title section-title-md"><a href="{{ route('courses.show', $course) }}">{{ $course->name }}</a></h2>
                <span class="entity-sub">Terminó el {{ $course->end_date->format('d/m/Y') }} · {{ $course->campus?->name ?? 'Sin sede' }} · {{ $course->teacher?->full_name ?? 'Sin profesor' }}</span>
            </div>
            <div class="form-actions">
                @if(! $course->isExtracurricular() && $course->programLevel?->nextLevel())
                    <a class="btn" href="{{ route('courses.next-level.create', $course) }}">Abrir siguiente nivel</a>
                @endif
                <a class="btn secondary" href="{{ route('courses.edit', $course) }}">Editar curso</a>
            </div>
        </div>
        <form method="POST" action="{{ route('courses.finished.close', $course) }}" data-guard-submit data-confirm="Se aplica a los alumnos marcados de este curso. ¿Continuar?">
            @csrf
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr>
                        <th scope="col"><input type="checkbox" data-mark-all aria-label="Marcar a todos los alumnos de {{ $course->name }}"></th><th scope="col">Alumno</th><th scope="col">Última asistencia</th><th scope="col">Curso vigente</th>
                    </tr></thead>
                    <tbody>
                    @foreach($item['rows'] as $row)
                        <tr>
                            <td><input type="checkbox" name="enrollment_ids[]" value="{{ $row['enrollment']->id }}" aria-label="Marcar a {{ $row['enrollment']->student->full_name }}"></td>
                            <td><a href="{{ route('students.show', $row['enrollment']->student) }}">{{ $row['enrollment']->student->full_name }}</a></td>
                            <td>{{ $row['last_attended'] ? \Illuminate\Support\Carbon::parse($row['last_attended'])->format('d/m/Y') : 'Sin registros' }}</td>
                            <td>
                                @if($row['current'] === [])
                                    @include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Ninguno'])
                                @else
                                    {{ implode(', ', $row['current']) }}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="fi-filter-bar finished-bar mt-2">
                <select name="result" aria-label="Qué hacer con los marcados" required>
                    <option value="">Con los marcados…</option>
                    <option value="completed">Completó el curso</option>
                    <option value="withdrawn">Se retiró</option>
                </select>
                <div class="search"><input type="text" name="reason" maxlength="255" aria-label="Motivo del retiro" placeholder="Motivo (solo si se retiró)"></div>
                <button class="btn secondary" type="submit" data-submit-busy-label="Guardando…">Aplicar</button>
            </div>
        </form>
    </div>
@empty
    <div class="card"><div class="empty-state-inline">No hay cursos terminados por cerrar.</div></div>
@endforelse
<script>
document.querySelectorAll('[data-mark-all]').forEach((all) => all.addEventListener('change', () => {
    all.closest('form').querySelectorAll('input[name="enrollment_ids[]"]').forEach((box) => { box.checked = all.checked; });
}));
</script>
@endsection
