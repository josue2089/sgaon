@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar grupo ✏️" subtitle="Actualiza calendario y asignaciones del grupo" />
<div class="card"><form method="POST" action="{{ route('groups.update',$group) }}" data-guard-submit>@csrf @method('PUT') @include('groups.form')<div class="form-actions"><button class="btn" type="submit" data-submit-busy-label="Actualizando…">Actualizar</button><a class="btn secondary" href="{{ route('groups.index') }}">Volver</a></div></form></div>
@include('partials.ui.audit-timeline', ['auditLogs' => $auditLogs ?? collect()])
@endsection
