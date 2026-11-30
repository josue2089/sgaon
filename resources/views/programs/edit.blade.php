@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar programa" subtitle="Actualiza datos base del programa.">
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('programs.show', $program) }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('programs.update', $program) }}" class="card stack-sm">
    @csrf
    @method('PUT')
    @include('programs.form')
    <div class="form-actions">
        <button class="btn" type="submit">Actualizar programa</button>
    </div>
</form>
@endsection
