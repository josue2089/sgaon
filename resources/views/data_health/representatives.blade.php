@extends('layouts.app')
@section('content')
<x-ui.page-header title="Representantes por revisar" subtitle="Fichas que podrían ser la misma persona pero no se unieron solas. Revísalas y decide en cada grupo." />
@include('partials.layout.config-tabs')

<p><a href="{{ route('data-health.index') }}">← Volver a Salud de datos</a></p>

<div class="card">
    <p class="entity-sub">Al unir, la ficha marcada en <strong>Queda</strong> recibe a los hijos, las solicitudes de pago y los datos que le falten de las demás. Las demás fichas se eliminan y queda registro en la auditoría. Si una ficha eliminada tenía su propia cuenta del portal, esa cuenta se desactiva.</p>
</div>

@forelse($groups as $group)
    <div class="card table-card">
        <div class="section-head section-head-tight">
            <h2 class="section-title section-title-md">{{ $group['reason'] }}</h2>
            @include('partials.ui.status-badge', ['tone' => 'warn', 'text' => $group['representatives']->count().' fichas'])
        </div>
        <form method="POST" action="{{ route('data-health.representatives.merge') }}" data-guard-submit data-confirm="Se unen las fichas marcadas en la que queda. Las demás se eliminan. ¿Continuar?">
            @csrf
            <input type="hidden" name="key" value="{{ $group['key'] }}">
            <div class="table-wrap">
                <table class="data-table">
                    <thead><tr>
                        <th scope="col">Queda</th><th scope="col">Unir</th><th scope="col">Nombre</th><th scope="col">Cédula</th>
                        <th scope="col">Contacto</th><th scope="col">Sede</th><th scope="col">Hijos</th><th scope="col">Cuenta del portal</th>
                    </tr></thead>
                    <tbody>
                    @foreach($group['representatives'] as $rep)
                        <tr>
                            <td><input type="radio" name="survivor_id" value="{{ $rep->id }}" aria-label="Queda la ficha {{ $rep->id }}" @checked($loop->first) required></td>
                            <td><input type="checkbox" name="ids[]" value="{{ $rep->id }}" aria-label="Unir la ficha {{ $rep->id }}" checked></td>
                            <td>{{ $rep->full_name ?: '—' }}<div class="entity-sub">Ficha {{ $rep->id }}@if($rep->relation) · {{ $rep->relation }}@endif</div></td>
                            <td>{{ $rep->document_id ?: '—' }}</td>
                            <td>{{ $rep->email ?: '—' }}<div class="entity-sub">{{ $rep->mobile_phone ?: $rep->phone ?: 'Sin teléfono' }}</div></td>
                            <td>{{ $rep->campus?->name ?? '—' }}</td>
                            <td>
                                @forelse($rep->students as $student)
                                    <div><a href="{{ route('students.show', $student) }}">{{ $student->first_name }} {{ $student->last_name }}</a></div>
                                @empty
                                    <span class="entity-sub">Sin hijos</span>
                                @endforelse
                            </td>
                            <td>
                                @if($rep->user)
                                    {{ $rep->user->status === 'inactive' ? 'Desactivada' : 'Activa' }}
                                    <div class="entity-sub">@if($lastLogins->has($rep->user_id))Último acceso {{ \Illuminate\Support\Carbon::parse($lastLogins[$rep->user_id])->format('d/m/Y') }}@else Nunca entró @endif</div>
                                @else
                                    <span class="entity-sub">Sin cuenta</span>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
            </div>
            <div class="form-actions mt-2">
                <button class="btn" type="submit" data-submit-busy-label="Uniendo…">Unir las marcadas</button>
                <button class="btn secondary" type="submit" form="dismiss-{{ $group['key'] }}">No son la misma persona</button>
            </div>
        </form>
        <form id="dismiss-{{ $group['key'] }}" method="POST" action="{{ route('data-health.representatives.dismiss') }}" data-guard-submit data-confirm="El grupo deja de aparecer aquí y no se une. ¿Son personas distintas?">
            @csrf
            <input type="hidden" name="key" value="{{ $group['key'] }}">
        </form>
    </div>
@empty
    <div class="card"><div class="empty-state-inline">No hay representantes por revisar.</div></div>
@endforelse
@endsection
