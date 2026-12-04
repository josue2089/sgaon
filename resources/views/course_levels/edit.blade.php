@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar escala" subtitle="Actualiza posición, CEFR y recordatorio del nivel" />
<div class="card">
    <form method="POST" action="{{ route('course-levels.update', $level) }}">
        @csrf
        @method('PUT')
        @include('course_levels.form')
        <div class="form-actions">
            <button class="btn" type="submit">Actualizar escala</button>
            <a class="btn secondary" href="{{ route('course-levels.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
