{{-- Solicitudes de recuperativas. #559 --}}
<div class="card">
    <h3 class="section-title section-title-sm">Solicitudes</h3>
    <div class="makeup-admin-list">
        @forelse($requests as $makeupRequest)
            @php($course = $makeupRequest->enrollment?->group?->course)
            <article class="makeup-admin-card">
                <div class="makeup-admin-head">
                    <div>
                        <div class="table-title">{{ $makeupRequest->student?->full_name ?? 'N/D' }}</div>
                        <div class="table-sub">{{ $makeupRequest->student?->email ?? 'Sin email' }}</div>
                    </div>
                    <div>@include('partials.ui.status', ['status' => $makeupRequest->status, 'domain' => 'makeup'])</div>
                </div>

                <div class="makeup-admin-meta">
                    <div><strong>Clase perdida:</strong> {{ $course?->name ?? 'N/D' }} · {{ $makeupRequest->missedSession?->session_date?->format('d/m/Y') ?? 'N/D' }}</div>
                    <div><strong>Programa:</strong> {{ $course?->program?->name ?? 'N/D' }} · {{ $course?->programLevel?->name ?? 'N/D' }}</div>
                    <div><strong>Costo:</strong> {{ \App\Support\MoneyFormat::usd($makeupRequest->price) }}</div>
                    <div><strong>Cargo:</strong>
                        @if($makeupRequest->charge)
                            {{ $makeupRequest->charge->voided_at ? 'Anulado' : \App\Support\StatusLabel::label($makeupRequest->charge->status) }}
                        @else
                            Sin cargo
                        @endif
                    </div>
                </div>

                <div class="grid-3">
                    <div class="makeup-admin-pane">
                        <h4>Evidencias</h4>
                        <div class="table-sub">
                            Pago:
                            @if($makeupRequest->payment_proof)
                                <a href="{{ route('files.makeup-attachment', $makeupRequest->payment_proof) }}" target="_blank" rel="noopener">Ver archivo</a>
                            @else
                                No
                            @endif
                        </div>
                        <div class="table-sub">
                            Reposo:
                            @if($makeupRequest->medical_support_attachment)
                                <a href="{{ route('files.makeup-attachment', $makeupRequest->medical_support_attachment) }}" target="_blank" rel="noopener">Ver archivo</a>
                            @else
                                No
                            @endif
                        </div>
                    </div>

                    <div class="makeup-admin-pane">
                        <h4>Reserva</h4>
                        @if($makeupRequest->booking)
                            <div>{{ $makeupRequest->booking->makeupSession?->session_date?->format('d/m/Y') ?? 'N/D' }}</div>
                            <div class="table-sub">{{ $makeupRequest->booking->makeupSession?->starts_at ?? '' }} - {{ $makeupRequest->booking->makeupSession?->ends_at ?? '' }}</div>
                            <form method="POST" action="{{ route('makeups.bookings.update', $makeupRequest->booking) }}" class="stack-xs">
                                @csrf
                                @method('PATCH')
                                <select name="status">
                                    @foreach(['reserved','attended','missed','cancelled'] as $status)
                                        <option value="{{ $status }}" @selected($makeupRequest->booking->status === $status)>{{ \App\Support\StatusLabel::label($status) }}</option>
                                    @endforeach
                                </select>
                                <button class="btn secondary" type="submit">Actualizar reserva</button>
                            </form>
                        @else
                            <span class="table-sub">Sin reserva</span>
                        @endif
                    </div>

                    <div class="makeup-admin-pane">
                        <h4>Acciones</h4>
                        @if($makeupRequest->status === 'pending_validation')
                            <form method="POST" action="{{ route('makeups.requests.review', $makeupRequest) }}" class="stack-xs">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="action" value="approve">
                                <input type="date" name="paid_at" value="{{ now()->format('Y-m-d') }}">
                                <input name="method" placeholder="Método" value="Transferencia">
                                <input name="reference" placeholder="Referencia">
                                <button class="btn secondary" type="submit">Aprobar comprobante</button>
                            </form>
                            <form method="POST" action="{{ route('makeups.requests.review', $makeupRequest) }}" class="stack-xs" style="margin-top:.5rem;">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="action" value="reject">
                                <input name="rejection_reason" placeholder="Motivo rechazo">
                                <button class="btn secondary" type="submit">Rechazar comprobante</button>
                            </form>
                        @elseif($makeupRequest->payment?->receipt)
                            <a href="{{ route('finance.receipts.show', $makeupRequest->payment->receipt) }}">Ver recibo</a>
                        @else
                            <a href="{{ route('students.show', $makeupRequest->student_id) }}">Ver alumno</a>
                        @endif
                    </div>
                </div>
            </article>
        @empty
            <div class="empty-state-inline">No hay solicitudes recuperativas.</div>
        @endforelse
    </div>
    @if($requests->hasPages())
        {{ $requests->links() }}
    @endif
</div>
