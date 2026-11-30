@extends('layouts.app')
@section('content')
<x-ui.page-header title="Ficha de inscripción" subtitle="Versión imprimible completa del alumno.">
    <x-slot:actions>
        <a class="btn secondary" href="{{ route('students.enrollment-sheet.pdf', $student) }}">Descargar PDF</a>
        <button class="btn secondary" type="button" data-print>Imprimir</button>
        <a class="btn secondary" href="{{ route('students.show', $student) }}">Volver</a>
    </x-slot:actions>
</x-ui.page-header>

@include('students.partials.enrollment-sheet-content')
@endsection
