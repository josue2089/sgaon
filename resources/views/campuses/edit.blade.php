@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar campus" subtitle="Actualiza datos de la sede" />
<div class="card">
    <form method="POST" action="{{ route('campuses.update', $campus) }}" enctype="multipart/form-data">
        @csrf
        @method('PUT')
        @include('campuses.form')
        <div class="form-actions">
            <button class="btn" type="submit">Actualizar campus</button>
            <a class="btn secondary" href="{{ route('campuses.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
