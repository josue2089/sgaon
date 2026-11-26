{{-- Pestaña Por cobrar: cargos con selección para anular en lote. #559 --}}
<div class="card table-card">
    <div class="section-head">
        <h2 class="section-title section-title-sm">{{ $showVoided ? 'Cargos anulados' : 'Cuentas por cobrar' }}</h2>
        <div class="entity-sub">{{ $charges->total() }} cargo(s)</div>
    </div>
    @php $bulkVoid = ! $showVoided && auth()->user()?->hasPermission('finance.manage'); @endphp
    @if($bulkVoid)
        {{-- #444: anular varios cargos con un solo motivo. Las casillas están fuera del form y se asocian con form="bulk-void-form". --}}
        <form method="POST" action="{{ route('finance.charges.void-bulk') }}" id="bulk-void-form" class="bulk-void-bar" data-bulk-form
              data-confirm-title="Anular cargos seleccionados" data-confirm="Los cargos seleccionados dejarán de contar en el saldo de cada alumno. Los que tengan pagos aplicados no se anulan. La acción queda registrada." data-confirm-reason="Motivo de la anulación" data-confirm-ok="Anular cargos" data-confirm-danger>
            @csrf
            <span class="table-sub"><strong data-bulk-count>0</strong> seleccionado(s)</span>
            <button class="btn btn-danger" type="submit" data-bulk-submit disabled>Anular seleccionados</button>
            @error('charge_ids')<div class="form-error">{{ $message }}</div>@enderror
        </form>
    @endif
    <div class="table-wrap">
    <table>
        <thead>
        <tr>@if($bulkVoid)<th class="bulk-col" scope="col"><input type="checkbox" data-bulk-all="bulk-void-form" aria-label="Seleccionar todos los cargos de esta página"></th>@endif<th scope="col">Alumno</th><th scope="col">Curso</th><th scope="col">Grupo</th><th scope="col">Período</th><th scope="col">Concepto</th><th scope="col">Monto</th><th scope="col">Pagado</th><th scope="col">Saldo</th><th scope="col">Mora</th><th scope="col">Estado</th><th scope="col"><span class="sr-only">Acciones</span></th></tr>
        </thead>
        <tbody>
        @forelse($charges as $charge)
            @php
                $daysOverdue = (int) ($charge->days_overdue ?? 0);
                $moraTone = $daysOverdue >= 30 ? 'danger' : ($daysOverdue >= 10 ? 'warn' : ($daysOverdue > 0 ? 'info' : 'ok'));
                $moraText = $daysOverdue > 0 ? $daysOverdue.' día(s)' : 'Al día';
                $paidTotal = \App\Support\FinanceReconcile::paidTotalForCharge($charge);
                $balance = \App\Support\FinanceReconcile::outstandingForCharge($charge);
            @endphp
            <tr>
                @if($bulkVoid)
                    <td class="bulk-col">
                        @if(! $charge->voided_at && $paidTotal <= 0)
                            <input type="checkbox" name="charge_ids[]" value="{{ $charge->id }}" form="bulk-void-form" data-bulk-item aria-label="Seleccionar {{ $charge->concept }} de {{ $charge->student->full_name ?? 'alumno' }}">
                        @endif
                    </td>
                @endif
                <td><a href="{{ route('finance.students.history', $charge->student) }}">{{ $charge->student->full_name ?? '' }}</a></td>
                <td>{{ $charge->course->name ?? 'Sin curso' }}</td>
                <td>{{ $charge->group->name ?? 'Sin grupo' }}</td>
                <td>{{ $charge->period->code ?? ($charge->billing_period_label ?: 'Sin período') }}</td>
                <td>{{ $charge->concept }}</td>
                <td>{{ \App\Support\MoneyFormat::chargeAmount($charge, $charge->isEur() ? ($bcvEurRate['rate'] ?? 0) : ($bcvRate['rate'] ?? 0)) }}</td>
                <td>{{ \App\Support\MoneyFormat::formatLedgerAmount($paidTotal, $charge->currencyCode()) }}</td>
                <td>{{ \App\Support\MoneyFormat::formatLedgerAmount($balance, $charge->currencyCode()) }}</td>
                <td>@include('partials.ui.status-badge', ['tone' => $moraTone, 'text' => $moraText])</td>
                <td>
                    @if($charge->voided_at)
                        <div class="table-sub">{{ $charge->voided_at->format('d/m/Y') }} · {{ $charge->void_reason ?: 'Sin motivo' }}</div>
                    @else
                        @include('partials.ui.status', ['status' => $charge->status])
                    @endif
                </td>
                <td>@include('partials.finance.void-charge', ['charge' => $charge])</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $bulkVoid ? 12 : 11 }}">
                    <div class="empty-state-inline">No hay cargos para el contexto seleccionado.</div>
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($charges->hasPages())
        {{ $charges->links() }}
    @endif
</div>
