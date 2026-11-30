@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo período 🗂️" subtitle="Crea un identificador informativo para organizar la operación académica" />
<div class="card">
    <form method="POST" action="{{ route('periods.store') }}">
        @csrf
        @include('periods.form')
        <div class="form-actions">
            <button class="btn" type="submit">Guardar período</button>
            <a class="btn secondary" href="{{ route('periods.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
