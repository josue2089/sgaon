@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar profesor ✏️" subtitle="Actualiza información del docente" />
<div class="card"><form method="POST" action="{{ route('teachers.update',$teacher) }}" enctype="multipart/form-data">@csrf @method('PUT') @include('teachers.form')<div class="form-actions"><button class="btn">Actualizar</button><a class="btn secondary" href="{{ route('teachers.index') }}">Volver</a></div></form></div>
@include('partials.ui.audit-timeline', ['auditLogs' => $auditLogs ?? collect()])
@endsection
