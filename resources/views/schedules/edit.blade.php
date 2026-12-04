@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar horario ✏️" subtitle="Ajusta días, tramo horario o estado del catálogo" />
<div class="card">
    <form method="POST" action="{{ route('schedules.update', $schedule) }}">
        @csrf
        @method('PUT')
        @include('schedules.form')
        <div class="form-actions">
            <button class="btn" type="submit">Actualizar horario</button>
            <a class="btn secondary" href="{{ route('schedules.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
