@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo feriado" subtitle="Registra una fecha puntual o un feriado recurrente anual." />

<form method="POST" action="{{ route('holidays.store') }}" class="card">
    @csrf
    @include('holidays.form')
    <button class="btn" type="submit">Guardar</button>
</form>
@endsection
