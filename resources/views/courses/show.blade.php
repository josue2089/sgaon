@extends('layouts.app')
@section('content')
<x-ui.page-header subtitle="Detalle operativo del curso, sesiones y avance del programa">
    <x-slot:title>{{ $course->name }}</x-slot:title>
    <x-slot:actions>
        @if(auth()->user()?->isMasterAdmin())
            <a class="btn secondary" href="{{ route('courses.report.pdf', $course) }}">Descargar PDF</a>
        @endif
        <a class="btn" href="{{ route('courses.grades.index', $course) }}">Evaluaciones / Notas</a>
        <form method="POST" action="{{ route('courses.recalculate-calendar', $course) }}" data-guard-submit
              data-confirm="Se recalculará el calendario con los feriados vigentes. Las clases sin asistencia que caigan en feriado se moverán y la fecha de fin puede cambiar. ¿Continuar?">
            @csrf
            <button class="btn secondary" type="submit" data-submit-busy-label="Recalculando…">Recalcular calendario</button>
        </form>
        @if($course->isExtracurricular())
            <form method="POST" action="{{ route('courses.extracurricular-charges.generate', $course) }}" data-guard-submit
                  data-confirm="Se crearán las cuotas que falten hasta el fin del curso para todos los alumnos activos. Las que ya existen no se duplican. ¿Continuar?">
                @csrf
                <button class="btn secondary" type="submit" data-submit-busy-label="Generando…">Generar cuotas faltantes</button>
            </form>
        @endif
        @if(! $course->isExtracurricular() && $course->programLevel?->nextLevel())
            <a class="btn" href="{{ route('courses.next-level.create', $course) }}">Abrir siguiente nivel</a>
        @endif
        <a class="btn secondary" href="{{ route('courses.edit', $course) }}">Editar curso</a>
        <a class="btn secondary" href="{{ route('courses.index') }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<div class="metric-grid metric-grid-4">
    @include('partials.ui.metric-card', ['tone' => 'metric-blue', 'iconName' => 'teacher', 'label' => 'Profesor Asignado', 'value' => $course->teacher?->full_name ?? 'N/D'])
    @include('partials.ui.metric-card', ['tone' => 'metric-green', 'iconName' => 'users', 'label' => 'Total Estudiantes', 'value' => $group?->enrollments?->count() ?? 0])
    @include('partials.ui.metric-card', ['tone' => 'metric-purple', 'iconName' => 'calendar', 'label' => 'Sesiones Completadas', 'value' => $completedSessions])
    @include('partials.ui.metric-card', ['tone' => 'metric-orange', 'iconName' => 'trend', 'label' => 'Sesiones Pendientes', 'value' => $pendingSessions])
</div>

@include('courses.show.summary')

@include('courses.show.students')

@include('courses.show.sessions')
@endsection
