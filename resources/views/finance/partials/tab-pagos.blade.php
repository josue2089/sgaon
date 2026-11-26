{{-- Pestaña Pagos. #559 --}}
<div class="card table-card">
    <div class="section-head">
        <h2 class="section-title section-title-sm">Pagos y recibos</h2>
        <div class="entity-sub">{{ $payments->total() }} pago(s)</div>
    </div>
    <div class="table-wrap">
    <table>
        <thead>
        <tr><th scope="col">Alumno</th><th scope="col">Moneda</th><th scope="col">Monto original</th><th scope="col">Monto aplicado</th><th scope="col">Tasa</th><th scope="col">Fecha</th><th scope="col">Recibo</th><th scope="col"><span class="sr-only">Acciones</span></th></tr>
        </thead>
        <tbody>
        @forelse($payments as $payment)
            <tr>
                <td><a href="{{ route('finance.students.history', $payment->student) }}">{{ $payment->student->full_name ?? '' }}</a></td>
                <td>{{ $payment->currency ?? 'USD' }}</td>
                <td>
                    @if(($payment->currency ?? 'USD') === 'VES')
                        {{ \App\Support\MoneyFormat::ves((float) ($payment->original_amount ?? $payment->amount)) }}
                    @elseif(($payment->currency ?? 'USD') === 'EUR')
                        {{ \App\Support\MoneyFormat::eur((float) ($payment->original_amount ?? $payment->amount)) }}
                    @else
                        {{ \App\Support\MoneyFormat::usd((float) ($payment->original_amount ?? $payment->amount)) }}
                    @endif
                </td>
                <td>{{ \App\Support\MoneyFormat::formatLedgerAmount((float) $payment->amount, $payment->currency) }}</td>
                <td>{{ $payment->exchange_rate ? MoneyFormat::rate((float) $payment->exchange_rate) : '—' }}</td>
                <td>{{ \App\Support\DateFormat::date($payment->paid_at) }}</td>
                <td>
                    @if($payment->receipt)
                        <a href="{{ route('finance.receipts.show', $payment->receipt) }}">{{ $payment->receipt->receipt_number }}</a>
                    @endif
                    @if($payment->allocations->count() > 0)
                        <div class="table-sub">{{ $payment->allocations->count() }} cargo(s)</div>
                    @elseif($payment->charge_id)
                        <div class="table-sub">1 cargo</div>
                    @endif
                </td>
                <td>@include('partials.finance.void-payment', ['payment' => $payment])</td>
            </tr>
        @empty
            <tr>
                <td colspan="8">
                    <div class="empty-state-inline">Aún no hay pagos registrados.</div>
                </td>
            </tr>
        @endforelse
        </tbody>
    </table>
    </div>
    @if($payments->hasPages())
        {{ $payments->links() }}
    @endif
</div>
