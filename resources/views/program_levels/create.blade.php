@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo nivel">
    <x-slot:subtitle>Agrega un nivel editable al programa {{ $program->name }}.</x-slot:subtitle>
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('programs.show', $program) }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('program-levels.store', $program) }}" class="card stack-sm">
    @csrf
    @include('program_levels.form')
    <div class="form-actions">
        <button class="btn" type="submit">Guardar nivel</button>
    </div>
</form>
@endsection
