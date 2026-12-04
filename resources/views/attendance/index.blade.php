@extends('layouts.app')
@section('content')
@php
    $present = $records->where('status', 'present')->count();
    $absent = $records->where('status', 'absent')->count();
    $late = $records->where('status', 'late')->count();
    $justified = $records->where('status', 'justified')->count();
    $total = $enrollments->count();
    $registered = $present + $absent + $late + $justified;
    $pending = max(0, $total - $registered);
    $previousPayload = $previousRecords->mapWithKeys(fn ($record, $enrollmentId) => [
        $enrollmentId => [
            'status' => $record->status,
            'notes' => $record->notes,
        ],
    ]);
@endphp
<x-ui.page-header title="Asistencia" subtitle="Registra la asistencia por sesión">
    <x-slot:actions>
        @if($selectedSession)
            @include('partials.ui.status-badge', ['tone' => $canRecordAttendance ? 'info' : 'warn', 'text' => $selectedSession->session_date?->format('d M Y').($canRecordAttendance ? '' : ' · Programada')])
        @endif
    </x-slot:actions>
</x-ui.page-header>

@if($selectedSession)
<div class="metric-grid metric-grid-5 attendance-metrics">
    @include('partials.ui.metric-card', ['tone' => 'metric-blue', 'iconName' => 'users', 'label' => 'Total', 'value' => $total])
    @include('partials.ui.metric-card', ['tone' => 'metric-green', 'iconName' => 'check', 'label' => 'Presentes', 'value' => $present])
    @include('partials.ui.metric-card', ['tone' => 'metric-red', 'iconName' => 'warning', 'label' => 'Ausentes', 'value' => $absent])
    @include('partials.ui.metric-card', ['tone' => 'metric-orange', 'iconName' => 'trend', 'label' => 'Tarde', 'value' => $late])
    @include('partials.ui.metric-card', ['tone' => 'metric-purple', 'iconName' => 'calendar', 'label' => 'Justificadas', 'value' => $justified, 'subtitle' => $pending > 0 ? $pending.' pendientes' : 'Todos marcados'])
</div>
@endif

@if(! $selectedSession && ! $filterDate && ($sessionGroups['Hoy'] ?? collect())->isNotEmpty())
    <section class="card" aria-labelledby="today-classes-title">
        <div class="attendance-today-head">
            <h2 class="section-title" id="today-classes-title">{{ auth()->user()?->role === 'teacher' ? 'Mis clases de hoy' : 'Clases de hoy' }}</h2>
            <p class="entity-sub">Toca una clase para tomar la asistencia.</p>
        </div>
        <div class="attendance-today-grid">
            @foreach($sessionGroups['Hoy'] as $todaySession)
                <?php $taken = (int) $todaySession->attendance_records_count > 0; ?>
                <a class="attendance-today-card {{ $taken ? 'is-done' : '' }}" href="{{ route('attendance.index', ['class_session_id' => $todaySession->id]) }}">
                    <span class="attendance-today-time">{{ $todaySession->starts_at ? substr($todaySession->starts_at, 0, 5) : '--:--' }}</span>
                    <span class="attendance-today-body">
                        <strong>{{ $todaySession->group?->course?->name ?? $todaySession->group?->name ?? 'Grupo' }}</strong>
                        <small>{{ $todaySession->group?->teacher?->full_name ?? 'Profesor sin asignar' }} · {{ (int) ($todaySession->group?->active_enrollments_count ?? 0) }} alumnos</small>
                    </span>
                    @include('partials.ui.status-badge', ['tone' => $taken ? 'ok' : 'warn', 'text' => $taken ? 'Tomada' : 'Pendiente'])
                </a>
            @endforeach
        </div>
    </section>
@endif

<details class="card attendance-picker" @unless($selectedSession) open @endunless>
    <summary><h2 class="section-title section-title-sm">{{ $selectedSession ? 'Cambiar de clase' : 'Otra fecha o clase' }}</h2></summary>
    <form method="GET" action="{{ route('attendance.index') }}">
        <div class="fi-filter-bar fi-filter-bar-attendance">
            <div>
                <input type="date" name="date" value="{{ $filterDate?->toDateString() }}" aria-label="Buscar clases de una fecha" onchange="this.form.class_session_id.value='';this.form.submit()">
            </div>
            <div class="search">
                <select name="class_session_id">
                    <option value="">{{ $sessionGroups->isEmpty() ? ($pendingOnly ? 'No hay clases pendientes' : ($filterDate ? 'No hay clases ese día' : 'No hay clases en estas fechas')) : 'Seleccione sesión' }}</option>
                    @foreach($sessionGroups as $label => $items)
                        <optgroup label="{{ $label }}">
                            @foreach($items as $session)
                                <option value="{{ $session->id }}" @selected(request('class_session_id')==$session->id)>
                                    {{ $session->session_date?->format('d/m/Y') }}{{ $session->starts_at ? ' '.substr($session->starts_at, 0, 5) : '' }} - {{ $session->group->name ?? '' }}{{ $session->canRecordAttendance() ? '' : ' (programada)' }}
                                </option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </div>
            <button class="btn" type="submit">Cargar sesión</button>
            @if($filterDate || $pendingOnly)
                <a class="btn secondary" href="{{ route('attendance.index') }}">Hoy</a>
            @endif
        </div>
        @if($pendingOnly)
            <div class="form-hint">{{ $sessionGroups->flatten()->count() ? 'Estas clases de los últimos 14 días todavía no tienen asistencia.' : 'No quedan clases sin asistencia en los últimos 14 días.' }}</div>
        @elseif(! $filterDate && ! $selectedSession)
            <div class="form-hint">{{ $todayCount ? 'Hoy hay '.$todayCount.' '.($todayCount === 1 ? 'clase' : 'clases').'.' : 'No hay clases hoy.' }} Para otra fecha, usa el calendario.</div>
        @endif
    </form>
</details>



@if($selectedSession)
    @include('attendance.partials.session-sheet')
@endif

@if(!$selectedSession)
    <div class="card empty-state">Selecciona una sesión para cargar alumnos y registrar asistencia.</div>
@endif

@if($selectedSession && $canRecordAttendance)
@include('attendance.partials.session-script')
@endif
@endsection
