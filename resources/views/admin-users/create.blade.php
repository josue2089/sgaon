@extends('layouts.app')
@section('content')
<x-ui.page-header title="Nuevo usuario admin" subtitle="Crear cuenta administrativa con acceso por sede">
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('admin-users.index') }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<div class="card">
    <form class="stack-sm" method="POST" action="{{ route('admin-users.store') }}">
        @csrf
        @include('admin-users.form', ['user' => $user, 'campuses' => $campuses, 'accessMode' => $accessMode, 'selectedCampusIds' => $selectedCampusIds])
        <div class="form-actions">
            <button class="btn" type="submit">Crear y enviar credenciales</button>
        </div>
    </form>
</div>
@endsection
