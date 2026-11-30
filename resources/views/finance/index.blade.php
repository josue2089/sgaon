@php use App\Support\MoneyFormat; @endphp
@extends('layouts.app')
@section('content')
<?php
    $baseQuery = array_filter(['student_id' => $focusStudentId, 'campus_id' => $filters['campus_id'] ?? null]);
    $tabUrl = fn (string $key) => route('finance.index', $baseQuery + ['tab' => $key]);
    $reopen = $focusStudent && $errors->any()
        ? (old('concept') !== null ? 'finance-charge-modal' : (old('paid_at') !== null || old('charge_ids') !== null ? 'finance-payment-modal' : null))
        : null;
?>
<x-ui.page-header title="Finanzas">
    <x-slot:subtitle>Cobranza, pagos y comprobantes
            @if(($bcvRate['rate'] ?? 0) > 0) · Tasa BCV USD: Bs {{ MoneyFormat::rate($bcvRate['rate']) }}@endif
            @if(($bcvEurRate['rate'] ?? 0) > 0) · EUR: Bs {{ MoneyFormat::rate($bcvEurRate['rate']) }}@endif</x-slot:subtitle>
    <x-slot:actions>
        @if($focusStudent)
            <button class="btn" type="button" data-modal-open="finance-payment-modal">Registrar pago</button>
            <button class="btn secondary" type="button" data-modal-open="finance-charge-modal">Nuevo cargo</button>
        @else
            <button class="btn" type="button" data-modal-open="finance-pick-student" data-pick-intent="payment">Registrar pago</button>
            <button class="btn secondary" type="button" data-modal-open="finance-pick-student" data-pick-intent="charge">Nuevo cargo</button>
        @endif
    </x-slot:actions>
</x-ui.page-header>

@if($focusStudent)
    <div class="flash info finance-focus">
        Viendo solo a <strong>{{ $focusStudent->full_name }}</strong>{{ $focusStudent->document_id ? ' · '.$focusStudent->document_id : '' }}.
        <a href="{{ route('students.show', $focusStudent) }}#finanzas">Ficha del alumno</a> ·
        <a href="{{ route('finance.index', ['tab' => $tab]) }}">Ver todos</a>
    </div>
@endif

<div class="soft-kpi-grid soft-kpi-grid-4">
    @include('partials.ui.soft-kpi', ['iconName' => 'warning', 'label' => 'Alumnos en mora', 'value' => $kpis['overdueStudents'], 'valueClass' => 'value-danger'])
    @include('partials.ui.soft-kpi', ['iconName' => 'trend', 'label' => 'Mora crítica (30+ días)', 'value' => $kpis['criticalOverdue'], 'valueClass' => 'value-danger'])
    @include('partials.ui.soft-kpi', ['iconName' => 'payment', 'label' => 'Comprobantes por validar', 'value' => $kpis['pendingProofs']])
    @include('partials.ui.soft-kpi', ['iconName' => 'payment', 'label' => 'Cobrado este mes', 'value' => MoneyFormat::usd($kpis['monthPayments'])])
</div>

<nav class="section-tabs" aria-label="Secciones de finanzas">
    @foreach(['cobrar' => 'Por cobrar', 'pagos' => 'Pagos', 'comprobantes' => 'Comprobantes por validar'] as $key => $label)
        <a href="{{ $tabUrl($key) }}" @class(['section-tab', 'is-active' => $tab === $key]) aria-current="{{ $tab === $key ? 'page' : 'false' }}">
            {{ $label }}@if($key === 'comprobantes' && $kpis['pendingProofs'] > 0)<span class="portal-tab-badge">{{ $kpis['pendingProofs'] }}</span>@endif
        </a>
    @endforeach
    @if(\Illuminate\Support\Facades\Route::has('finance.summary'))
        <a href="{{ route('finance.summary') }}" class="section-tab">Resumen</a>
    @endif
</nav>

<form method="GET" action="{{ route('finance.index') }}" class="card finance-filters">
    <input type="hidden" name="tab" value="{{ $tab }}">
    @if($focusStudentId)<input type="hidden" name="student_id" value="{{ $focusStudentId }}">@endif
    <div class="fi-filter-bar">
        <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" maxlength="100" aria-label="Buscar"
               placeholder="{{ $tab === 'cobrar' ? 'Concepto, alumno o cédula' : 'Referencia, recibo, alumno o cédula' }}">
        @if($campuses->count() > 1)
            <select name="campus_id" aria-label="Sede">
                <option value="">Todas las sedes</option>
                @foreach($campuses as $campus)
                    <option value="{{ $campus->id }}" @selected((int) ($filters['campus_id'] ?? 0) === $campus->id)>{{ $campus->name }}</option>
                @endforeach
            </select>
        @endif
        @if($tab === 'comprobantes')
            <select name="status" aria-label="Estado">
                @foreach(['pending_validation', 'approved', 'rejected'] as $option)
                    <option value="{{ $option }}" @selected(($filters['status'] ?? 'pending_validation') === $option)>{{ \App\Support\StatusLabel::label($option) }}</option>
                @endforeach
            </select>
        @else
            <select name="status" aria-label="Estado">
                <option value="">{{ $tab === 'cobrar' ? 'Con saldo (pendiente, abonado, vencido)' : 'Todos los pagos' }}</option>
                @foreach($tab === 'cobrar' ? ['pending', 'partial', 'overdue', 'paid', 'voided'] : ['voided'] as $option)
                    <option value="{{ $option }}" @selected(($filters['status'] ?? '') === $option)>{{ $option === 'voided' ? 'Anulados' : \App\Support\StatusLabel::label($option) }}</option>
                @endforeach
            </select>
            <input type="month" name="month" value="{{ $filters['month'] ?? '' }}" aria-label="Mes">
            <select name="currency" aria-label="Moneda">
                <option value="">Todas las monedas</option>
                @foreach($tab === 'cobrar' ? ['USD', 'EUR'] : ['USD', 'EUR', 'VES'] as $currency)
                    <option value="{{ $currency }}" @selected(($filters['currency'] ?? '') === $currency)>{{ $currency }}</option>
                @endforeach
            </select>
        @endif
        <button class="btn" type="submit">Filtrar</button>
        @if($tab === 'cobrar')
            <a class="btn secondary" href="{{ route('finance.index', array_merge(request()->query(), ['export' => 'mora_csv'])) }}">Exportar CSV</a>
        @endif
    </div>
</form>

@if($tab === 'cobrar')
@include('finance.partials.tab-cobrar')
@elseif($tab === 'pagos')
@include('finance.partials.tab-pagos')
@else
@include('finance.partials.tab-comprobantes')
@endif

{{-- Registrar pago / Nuevo cargo: primero se elige el alumno; el formulario carga solo sus cargos. --}}
@include('finance.partials.student-modals')
@endsection

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', () => {
        document.querySelectorAll('dialog.finance-proof-dialog').forEach(function (dlg) {
            dlg.addEventListener('click', function (e) {
                if (e.target === dlg) {
                    dlg.close();
                }
            });
        });
    });
</script>
@endpush
