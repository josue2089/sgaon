@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo horario 🕒" subtitle="Selecciona días de la semana y define una franja operativa" />
<div class="card">
    <form method="POST" action="{{ route('schedules.store') }}">
        @csrf
        @include('schedules.form')
        <div class="form-actions">
            <button class="btn" type="submit">Guardar horario</button>
            <a class="btn secondary" href="{{ route('schedules.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
