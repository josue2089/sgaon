@extends('layouts.app')
@section('content')
<div class="detail-hero">
    <div class="detail-hero-main">
        <div class="detail-hero-avatar">
            @if($teacher->profile_photo_path)
                <img src="{{ \Illuminate\Support\Facades\Storage::url($teacher->profile_photo_path) }}" alt="{{ $teacher->full_name }}">
            @else
                {{ strtoupper(substr($teacher->first_name, 0, 1)) }}
            @endif
        </div>
        <div class="detail-hero-copy">
            <div class="detail-hero-kicker">Ficha docente</div>
            <h1 class="page-title">Prof. {{ $teacher->full_name }}</h1>
            <p class="page-subtitle">Detalle operativo del profesor, sus cursos asignados y progreso académico.</p>
            <div class="detail-hero-meta">
                @include('partials.ui.status', ['status' => $teacher->status])
                <span>{{ $teacher->campus?->name ?? 'Sin campus' }}</span>
                <span>{{ $teacher->email ?: 'Sin email' }}</span>
                <span>{{ $teacher->phone ?: 'Sin teléfono' }}</span>
            </div>
        </div>
    </div>
    <div class="form-actions">
        <a class="btn secondary" href="{{ route('teachers.edit', $teacher) }}">Editar profesor</a>
        <a class="btn secondary" href="{{ route('teachers.index') }}">Volver</a>
    </div>
</div>

<div class="metric-grid metric-grid-4">
    @include('partials.ui.metric-card', ['tone' => 'metric-purple', 'iconName' => 'book', 'label' => 'Cursos asignados', 'value' => $summary['courses_total']])
    @include('partials.ui.metric-card', ['tone' => 'metric-green', 'iconName' => 'users', 'label' => 'Estudiantes asignados', 'value' => $summary['students_total']])
    @include('partials.ui.metric-card', ['tone' => 'metric-blue', 'iconName' => 'calendar', 'label' => 'Sesiones completadas', 'value' => $summary['completed_sessions'].' / '.$summary['planned_sessions']])
    @include('partials.ui.metric-card', ['tone' => 'metric-orange', 'iconName' => 'trend', 'label' => 'Asistencia promedio', 'value' => is_null($summary['attendance_rate']) ? 'N/D' : $summary['attendance_rate'].'%'])
</div>

<div class="card">
    <div class="teacher-section-nav">
        <a href="#calendario">Calendario</a>
        <a href="#agenda">Agenda</a>
        <a href="#cursos">Cursos</a>
        <a href="#estudiantes">Estudiantes</a>
        <a href="#auditoria">Auditoría</a>
    </div>
    <form method="GET" action="{{ route('teachers.show', $teacher) }}" class="teacher-detail-filters">
        <div class="teacher-filter-chip">
            <span class="table-sub">Campus</span>
            <strong>{{ $teacher->campus?->name ?? 'N/D' }}</strong>
        </div>
        <select name="course_status">
            <option value="">Todos los cursos</option>
            <option value="active" @selected($filters['course_status'] === 'active')>Cursos activos</option>
            <option value="inactive" @selected($filters['course_status'] === 'inactive')>Cursos inactivos</option>
        </select>
        <select name="student_status">
            <option value="">Todos los alumnos</option>
            <option value="active" @selected($filters['student_status'] === 'active')>Inscripciones activas</option>
            <option value="inactive" @selected($filters['student_status'] === 'inactive')>Inscripciones inactivas</option>
            <option value="withdrawn" @selected($filters['student_status'] === 'withdrawn')>Retirados</option>
            <option value="completed" @selected($filters['student_status'] === 'completed')>Completados</option>
        </select>
        <select name="audit_action">
            <option value="">Toda la auditoría</option>
            <option value="create" @selected($filters['audit_action'] === 'create')>Altas</option>
            <option value="update" @selected($filters['audit_action'] === 'update')>Actualizaciones</option>
            <option value="delete" @selected($filters['audit_action'] === 'delete')>Eliminaciones</option>
        </select>
        <div class="form-actions">
            <button class="btn secondary" type="submit">Aplicar</button>
            <a class="btn secondary" href="{{ route('teachers.show', $teacher) }}">Limpiar</a>
        </div>
    </form>
</div>

@include('partials.teachers.access')

<div class="detail-grid">
    <div class="card">
        <h2 class="section-title">Datos del profesor</h2>
        <div class="detail-list">
            <div><strong>Nombre:</strong> {{ $teacher->full_name }}</div>
            <div><strong>Documento:</strong> {{ $teacher->document_id ?: 'N/D' }}</div>
            <div><strong>Email:</strong> {{ $teacher->email ?: 'N/D' }}</div>
            <div><strong>Teléfono:</strong> {{ $teacher->phone ?: 'N/D' }}</div>
            <div><strong>Campus:</strong> {{ $teacher->campus?->name ?? 'N/D' }}</div>
            <div><strong>Cursos activos:</strong> {{ $summary['active_courses'] }}</div>
            <div><strong>Volumen financiero ligado:</strong> {{ \App\Support\MoneyFormat::usd($summary['finance_total']) }}</div>
        </div>
    </div>

    <div class="card">
        <h2 class="section-title">Lectura operativa</h2>
        <div class="detail-list">
            <div><strong>Carga docente:</strong> {{ $summary['courses_total'] }} cursos</div>
            <div><strong>Base de alumnos:</strong> {{ $summary['students_total'] }} estudiantes únicos</div>
            <div><strong>Sesiones planificadas:</strong> {{ $summary['planned_sessions'] }}</div>
            <div><strong>Sesiones registradas:</strong> {{ $summary['completed_sessions'] }}</div>
            <div><strong>Asistencia promedio:</strong> {{ is_null($summary['attendance_rate']) ? 'N/D' : $summary['attendance_rate'].'%' }}</div>
            <div><strong>Estado general:</strong> {{ \App\Support\StatusLabel::label($teacher->status) }}</div>
        </div>
    </div>
</div>

@include('teachers.show.calendar')

@include('teachers.show.agenda')

@include('teachers.show.courses')

@include('teachers.show.students')

@include('teachers.show.audit')
@endsection
