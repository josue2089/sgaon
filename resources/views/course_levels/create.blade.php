@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nueva escala" subtitle="Configura la escala secuencial de progresión de cursos" />
<div class="card">
    <form method="POST" action="{{ route('course-levels.store') }}">
        @csrf
        @include('course_levels.form')
        <div class="form-actions">
            <button class="btn" type="submit">Guardar escala</button>
            <a class="btn secondary" href="{{ route('course-levels.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
