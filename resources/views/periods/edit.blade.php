@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar período ✏️" subtitle="Actualiza código, descripción o estado del período" />
<div class="card">
    <form method="POST" action="{{ route('periods.update', $period) }}">
        @csrf
        @method('PUT')
        @include('periods.form')
        <div class="form-actions">
            <button class="btn" type="submit">Actualizar período</button>
            <a class="btn secondary" href="{{ route('periods.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
