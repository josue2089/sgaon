@extends('layouts.app')
@section('content')
@php
    $total = $groups->total();
    $withTeacher = $groups->getCollection()->filter(fn ($g) => !is_null($g->teacher_id))->count();
    $active = $groups->getCollection()->where('status', 'active')->count();
@endphp
<div class="module-head">
    <div>
        <h1 class="page-title">Grupos 🧩</h1>
        <p class="page-subtitle">Programación de grupos, docentes y horarios</p>
    </div>
    <a class="btn" href="{{ route('groups.create') }}">Nuevo grupo</a>
</div>

<div class="metric-grid" style="grid-template-columns:repeat(4,minmax(0,1fr));">
    <div class="metric-card metric-blue"><div class="metric-label">Total Grupos</div><div class="metric-value">{{ $total }}</div></div>
    <div class="metric-card metric-green"><div class="metric-label">Con Docente</div><div class="metric-value">{{ $withTeacher }}</div></div>
    <div class="metric-card metric-purple"><div class="metric-label">Activos</div><div class="metric-value">{{ $active }}</div></div>
    <div class="metric-card metric-orange"><div class="metric-label">Cobertura</div><div class="metric-value">{{ $total ? round(($active / $total) * 100) : 0 }}%</div></div>
</div>

<form method="GET" action="{{ route('groups.index') }}" class="card">
    <div class="fi-filter-bar">
        <div class="search">
            <input type="text" name="q" value="{{ $filters['q'] }}" placeholder="Buscar grupo, periodo, horario...">
        </div>
        <select class="max-w-[220px]" name="course_id" data-searchable aria-label="Curso" data-search-placeholder="Buscar curso…">
            <option value="">Todos los cursos</option>
            @foreach($courses as $course)
                <option value="{{ $course->id }}" @selected((string) $filters['course_id'] === (string) $course->id)>{{ $course->name }}</option>
            @endforeach
        </select>
        <select class="max-w-[220px]" name="teacher_id" data-searchable aria-label="Profesor" data-search-placeholder="Buscar profesor…">
            <option value="">Todos los docentes</option>
            <option value="unassigned" @selected($filters['teacher_id'] === 'unassigned')>Sin asignar</option>
            @foreach($teachers as $teacher)
                <option value="{{ $teacher->id }}" @selected((string) $filters['teacher_id'] === (string) $teacher->id)>{{ trim($teacher->first_name.' '.$teacher->last_name) }}</option>
            @endforeach
        </select>
        <select name="status" style="max-width:180px;">
            <option value="">Todos los estados</option>
            <option value="active" @selected($filters['status'] === 'active')>Activos</option>
            <option value="inactive" @selected($filters['status'] === 'inactive')>Inactivos</option>
            <option value="completed" @selected($filters['status'] === 'completed')>Completados</option>
        </select>
        @if(($canFilterByCampus ?? false) && ($campuses ?? collect())->count() > 1)
            <select class="max-w-[220px]" name="campus_id">
                <option value="">Todas las sedes</option>
                @foreach($campuses as $campus)
                    <option value="{{ $campus->id }}" @selected((string) $filters['campus_id'] === (string) $campus->id)>{{ $campus->name }}</option>
                @endforeach
            </select>
        @endif
        <button class="btn secondary" type="submit">Filtros</button>
        <a class="btn secondary" href="{{ route('groups.index', array_merge($filters, ['export' => 'csv'])) }}">Exportar CSV</a>
    </div>
</form>

@if($groups->count() === 0)
    <div class="card empty-state">No hay grupos para los filtros seleccionados.</div>
@else
    <div class="entity-grid">
        @foreach($groups as $group)
            <div class="entity-card">
                <div class="flex justify-between items-start">
                    <div style="width:60px;height:60px;border-radius:18px;background:linear-gradient(135deg,#3b82f6,#7c3aed);display:flex;align-items:center;justify-content:center;color:#fff;font-size:1.9rem;">👥</div>
                    @include('partials.ui.status', ['status' => $group->status])
                </div>
                <div class="entity-title">{{ $group->name }}</div>
                @if($canFilterByCampus ?? false)
                    <div class="entity-sub" style="font-weight:600;">🏫 {{ $group->campus->name ?? 'Sin sede' }}</div>
                @endif
                <div class="entity-sub">{{ $group->course->name ?? 'Sin curso' }}</div>
                <div class="entity-sub">{{ $group->teacher->full_name ?? 'Sin asignar' }}</div>
                <div class="entity-sub">{{ $group->schedule ?: 'Horario pendiente' }}</div>
                <div class="entity-sub">Cupo: {{ $group->enrollments_count }}/{{ $group->capacity ?: 'N/D' }}</div>
                <div style="margin-top:.85rem; display:flex; justify-content:flex-end;">
                    <a href="{{ route('groups.edit',$group) }}">Editar</a>
                </div>
            </div>
        @endforeach
    </div>
@endif

@if($groups->hasPages())
    <div class="card">{{ $groups->links() }}</div>
@endif
@endsection
