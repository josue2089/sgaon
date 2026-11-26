@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar nivel">
    <x-slot:subtitle>Actualiza el nivel {{ $level->name }} del programa {{ $program->name }}.</x-slot:subtitle>
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('program-levels.show', $level) }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('program-levels.update', $level) }}" class="card stack-sm">
    @csrf
    @method('PUT')
    @include('program_levels.form')
    <div class="form-actions">
        <button class="btn" type="submit">Actualizar nivel</button>
    </div>
</form>
@endsection
