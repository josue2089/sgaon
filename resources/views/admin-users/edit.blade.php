@extends('layouts.app')
@section('content')
<x-ui.page-header title="Editar usuario admin">
    <x-slot:subtitle>{{ $user->email }}</x-slot:subtitle>
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('admin-users.index') }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

<div class="card">
    <form class="stack-sm" method="POST" action="{{ route('admin-users.update', $user) }}">
        @csrf
        @method('PUT')
        @include('admin-users.form', ['user' => $user, 'campuses' => $campuses, 'accessMode' => $accessMode, 'selectedCampusIds' => $selectedCampusIds])
        <div class="form-actions">
            <button class="btn" type="submit">Guardar cambios</button>
        </div>
    </form>
</div>
@endsection
