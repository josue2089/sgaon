@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo curso 📚" subtitle="Configura profesor, horario, período y generación automática de sesiones" />
<div class="card"><form method="POST" action="{{ route('courses.store') }}">@csrf @include('courses.form')<div class="form-actions"><button class="btn">Crear curso</button><a class="btn secondary" href="{{ route('courses.index') }}">Volver</a></div></form></div>
@endsection
