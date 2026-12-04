@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nueva sesión 🗓️" subtitle="Programa fecha y horario de clase" />
<div class="card"><form method="POST" action="{{ route('sessions.store') }}">@csrf @include('sessions.form')<div class="form-actions"><button class="btn">Guardar</button><a class="btn secondary" href="{{ route('sessions.index') }}">Volver</a></div></form></div>
@endsection
