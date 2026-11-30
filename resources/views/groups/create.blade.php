@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo grupo 🧩" subtitle="Crea un grupo académico y asigna curso/profesor" />
<div class="card"><form method="POST" action="{{ route('groups.store') }}" data-guard-submit>@csrf @include('groups.form')<div class="form-actions"><button class="btn" type="submit" data-submit-busy-label="Guardando grupo…">Guardar</button><a class="btn secondary" href="{{ route('groups.index') }}">Volver</a></div></form></div>
@endsection
