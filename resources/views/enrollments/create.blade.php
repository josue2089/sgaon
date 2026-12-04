@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nueva inscripción 📝" subtitle="Asocia un alumno a un grupo activo" />
<div class="card"><form method="POST" action="{{ route('enrollments.store') }}">@csrf @include('enrollments.form')<div class="form-actions"><button class="btn">Guardar</button><a class="btn secondary" href="{{ route('enrollments.index') }}">Volver</a></div></form></div>
@endsection
