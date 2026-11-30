@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo programa" subtitle="Crea una ruta académica principal.">
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('programs.index') }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<form method="POST" action="{{ route('programs.store') }}" class="card stack-sm">
    @csrf
    @include('programs.form')
    <div class="form-actions">
        <button class="btn" type="submit">Guardar programa</button>
    </div>
</form>
@endsection
