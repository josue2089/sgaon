@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar clase base">
    <x-slot:subtitle>Actualiza la clase {{ $lesson->class_number }} del nivel {{ $level->name }}.</x-slot:subtitle>
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('program-levels.show', $level) }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('program-level-lessons.update', $lesson) }}" class="card stack-sm">
    @csrf
    @method('PUT')
    @include('program_level_lessons.form')
    <div class="form-actions">
        <button class="btn" type="submit">Actualizar clase base</button>
    </div>
</form>
@endsection
