@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo campus" subtitle="Registra una sede operativa de la academia" />
<div class="card">
    <form method="POST" action="{{ route('campuses.store') }}" enctype="multipart/form-data">
        @csrf
        @include('campuses.form')
        <div class="form-actions">
            <button class="btn" type="submit">Guardar campus</button>
            <a class="btn secondary" href="{{ route('campuses.index') }}">Volver</a>
        </div>
    </form>
</div>
@endsection
