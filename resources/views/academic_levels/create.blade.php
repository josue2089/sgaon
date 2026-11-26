@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo nivel" subtitle="Configura niveles académicos disponibles por campus" />
<div class="card">
    <form method="POST" action="{{ route('academic-levels.store') }}">
        @csrf
        @include('academic_levels.form')
        <div class="form-actions">
            <button class="btn" type="submit">Guardar nivel</button>
            <a class="btn secondary" href="{{ route('academic-levels.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
