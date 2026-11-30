@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo profesor 👨‍🏫" subtitle="Registra un docente y su sede operativa" />
<div class="card"><form method="POST" action="{{ route('teachers.store') }}" enctype="multipart/form-data">@csrf @include('teachers.form')<div class="form-actions"><button class="btn">Guardar</button><a class="btn secondary" href="{{ route('teachers.index') }}">Volver</a></div></form></div>
@endsection
