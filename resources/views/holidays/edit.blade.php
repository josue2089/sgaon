@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar feriado" subtitle="Actualiza nombre, alcance y tipo del feriado." />

<form method="POST" action="{{ route('holidays.update', $holiday) }}" class="card">
    @csrf
    @method('PUT')
    @include('holidays.form')
    <button class="btn" type="submit">Guardar cambios</button>
</form>
@endsection
