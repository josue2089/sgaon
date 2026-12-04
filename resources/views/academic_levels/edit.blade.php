@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar nivel" subtitle="Ajusta nombre, código y orden del nivel" />
<div class="card">
    <form method="POST" action="{{ route('academic-levels.update', $level) }}">
        @csrf
        @method('PUT')
        @include('academic_levels.form')
        <div class="form-actions">
            <button class="btn" type="submit">Actualizar nivel</button>
            <a class="btn secondary" href="{{ route('academic-levels.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
