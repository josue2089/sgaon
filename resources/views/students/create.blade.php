@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo alumno 👨‍🎓" subtitle="Registra un nuevo alumno en el sistema" />
<div class="card"><form method="POST" action="{{ route('students.store') }}" enctype="multipart/form-data" data-guard-submit>@csrf @include('students.form')<div class="form-actions"><button class="btn" type="submit" data-submit-busy-label="Guardando alumno…">Guardar</button><a class="btn secondary" href="{{ route('students.index') }}">Volver</a></div></form></div>
@endsection
