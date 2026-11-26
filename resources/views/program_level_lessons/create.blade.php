@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nueva clase base">
    <x-slot:subtitle>Agrega una clase a la plantilla del nivel {{ $level->name }}.</x-slot:subtitle>
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('program-levels.show', $level) }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('program-level-lessons.store', $level) }}" class="card stack-sm">
    @csrf
    @include('program_level_lessons.form')
    <div class="form-actions">
        <button class="btn" type="submit">Guardar clase base</button>
    </div>
</form>
@endsection
