@extends('layouts.app')
@section('content')
{{-- Master: todos los grupos y alumnos activos, por profesor y nivel. #655 --}}
@php $active = array_filter($filters, fn ($value) => filled($value)); @endphp
<x-ui.page-header title="Master" subtitle="Todos los alumnos activos por profesor, nivel y grupo.">
    <x-slot:actions>
        <button class="btn secondary no-print" type="button" data-print>Imprimir</button>
        <a class="btn secondary no-print" href="{{ route('reports.master', $active + ['export' => 'csv']) }}">Exportar a Excel</a>
    </x-slot:actions>
</x-ui.page-header>
@include('partials.layout.reports-tabs')

<form method="GET" action="{{ route('reports.master') }}" class="card no-print">
    <div class="master-filters">
        @if($campuses->count() > 1)
            <div>
                <label for="master-campus">Sede</label>
                <select id="master-campus" name="campus_id">
                    <option value="">Todas las sedes</option>
                    @foreach($campuses as $campus)
                        <option value="{{ $campus->id }}" @selected($filters['campus_id'] === $campus->id)>{{ $campus->name }}</option>
                    @endforeach
                </select>
            </div>
        @endif
        <div>
            <label for="master-teacher">Profesor</label>
            <select id="master-teacher" name="teacher_id">
                <option value="">Todos los profesores</option>
                @foreach($report['teacherOptions'] as $id => $name)
                    <option value="{{ $id }}" @selected((string) $filters['teacher_id'] === (string) $id)>{{ $name }}</option>
                @endforeach
                <option value="none" @selected($filters['teacher_id'] === 'none')>Sin profesor</option>
            </select>
        </div>
        <div>
            <label for="master-level">Nivel</label>
            <select id="master-level" name="level">
                <option value="">Todos los niveles</option>
                @foreach($report['levelOptions'] as $key => $label)
                    <option value="{{ $key }}" @selected($filters['level'] === (string) $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label for="master-q">Alumno</label>
            <input id="master-q" type="search" name="q" value="{{ $filters['q'] }}" placeholder="Nombre o cédula">
        </div>
    </div>
    <div class="form-actions">
        <button class="btn" type="submit">Filtrar</button>
        @if($active)
            <a class="btn secondary" href="{{ route('reports.master') }}">Quitar filtros</a>
        @endif
    </div>
</form>

<div class="soft-kpi-grid soft-kpi-grid-4">
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Alumnos en grupos', 'value' => $report['totals']['students']])
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Grupos', 'value' => $report['totals']['groups']])
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Profesores', 'value' => $report['totals']['teachers']])
    @include('partials.ui.soft-kpi', ['class' => 'centered', 'label' => 'Activos sin grupo', 'value' => $report['totals']['ungrouped']])
</div>

@forelse($report['teachers'] as $section)
    <div class="card table-card">
        <div class="section-head section-head-tight">
            <h2 class="section-title section-title-md">{{ $section['teacher']?->full_name ?? 'Grupos sin profesor' }}</h2>
            <span class="entity-sub">{{ $section['groups']->count() }} {{ $section['groups']->count() === 1 ? 'grupo' : 'grupos' }} · {{ $section['students_count'] }} {{ $section['students_count'] === 1 ? 'alumno' : 'alumnos' }}</span>
        </div>
        <div class="table-wrap">
            <table class="data-table master-table">
                <thead><tr>
                    <th scope="col">Nivel</th><th scope="col">Grupo</th><th scope="col">Sede</th><th scope="col">Cupo</th><th scope="col">Alumnos</th>
                </tr></thead>
                <tbody>
                @foreach($section['groups'] as $row)
                    <tr>
                        <td><strong>{{ $row['level_label'] }}</strong></td>
                        <td>
                            @if($row['course'])<a href="{{ route('courses.show', $row['course']) }}">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif
                            <div class="entity-sub">{{ $row['schedule'] ?: 'Sin horario' }}</div>
                            @if($row['inactive'])@include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Grupo inactivo'])@endif
                            @if($row['ended'])@include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Curso terminado'])@endif
                        </td>
                        <td data-label="Sede">{{ $row['campus_name'] }}</td>
                        <td data-label="Cupo">{{ $row['enrolled'] }}{{ $row['capacity'] ? ' / '.$row['capacity'] : '' }}</td>
                        <td>
                            @if($row['students']->isEmpty())
                                <span class="entity-sub">Sin alumnos</span>
                            @else
                                <ol class="master-students">
                                    @foreach($row['students'] as $item)
                                        <li><a href="{{ route('students.show', $item['student']) }}">{{ $item['student']->full_name }}</a></li>
                                    @endforeach
                                </ol>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    </div>
@empty
    <div class="card"><div class="empty-state-inline">No hay grupos con esos filtros.</div></div>
@endforelse

@if($report['ungrouped']->isNotEmpty())
    <div class="card" id="sin-grupo">
        <div class="section-head section-head-tight">
            <h2 class="section-title section-title-md">Alumnos activos sin grupo</h2>
            <span class="entity-sub">{{ $report['ungrouped']->count() }} {{ $report['ungrouped']->count() === 1 ? 'alumno' : 'alumnos' }}</span>
        </div>
        <ol class="master-students">
            @foreach($report['ungrouped'] as $student)
                <li><a href="{{ route('students.show', $student) }}">{{ $student->full_name }}</a> <span class="entity-sub">{{ $student->campus?->name }}</span></li>
            @endforeach
        </ol>
    </div>
@endif
@endsection
