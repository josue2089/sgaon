@extends('layouts.app')
@section('content')
<x-ui.page-header title="Recuperativas" subtitle="Solicitudes, validación de pago y bloques recuperativos" />

<div class="soft-kpi-grid soft-kpi-grid-5">
    @include('partials.ui.soft-kpi', ['iconName' => 'warning', 'label' => 'Pend. validación', 'value' => $summary['pending_validation']])
    @include('partials.ui.soft-kpi', ['iconName' => 'calendar', 'label' => 'Aprobadas', 'value' => $summary['approved_for_booking']])
    @include('partials.ui.soft-kpi', ['iconName' => 'calendar', 'label' => 'Reservadas', 'value' => $summary['booked']])
    @include('partials.ui.soft-kpi', ['iconName' => 'check', 'label' => 'Completadas', 'value' => $summary['completed']])
    @include('partials.ui.soft-kpi', ['iconName' => 'warning', 'label' => 'No atendidas', 'value' => $summary['missed']])
</div>

<form method="GET" action="{{ route('makeups.index') }}" class="card">
    <div class="fi-filter-bar">
        <select name="status">
            <option value="">Todos los estados</option>
            @foreach(\App\Models\MakeupRequest::STATUS_LABELS as $value => $label)
                <option value="{{ $value }}" @selected(($filters['status'] ?? '') === $value)>{{ $label }}</option>
            @endforeach
        </select>
        @include('partials.ui.student-select', ['students' => $students, 'name' => 'student_id', 'id' => 'makeup-student-filter', 'fieldLabel' => 'Alumno', 'placeholder' => 'Todos los alumnos', 'selected' => $filters['student_id'] ?? '', 'remote' => true])
        <select name="program_id" id="makeup-program-filter">
            <option value="">Todos los programas</option>
            @foreach($programs as $program)
                <option value="{{ $program->id }}" @selected((int) ($filters['program_id'] ?? 0) === (int) $program->id)>{{ $program->name }}</option>
            @endforeach
        </select>
        <select name="program_level_id" data-level-for="makeup-program-filter">
            <option value="">Todos los niveles</option>
            @foreach($programLevels as $level)
                <option value="{{ $level->id }}" data-program-id="{{ $level->program_id }}" @selected((int) ($filters['program_level_id'] ?? 0) === (int) $level->id)>{{ $level->name }}</option>
            @endforeach
        </select>
        <input type="date" name="session_date" value="{{ $filters['session_date'] ?? '' }}">
        <button class="btn secondary" type="submit">Filtrar</button>
    </div>
</form>

{{-- #452: bloques en una tabla con próximos/anteriores; crear y editar en modales; cancelar avisa a los reservados. --}}
@php($sessionTab = fn (string $scope) => route('makeups.index', array_merge(request()->except(['sessions', 'page']), ['sessions' => $scope])))
@include('makeups.partials.sessions')

@include('makeups.partials.requests')
@endsection
