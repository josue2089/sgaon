{{-- Pestaña Comprobantes por validar. #559 --}}
<div class="card finance-payment-requests-card" id="comprobantes">
    <div class="section-head section-head-tight">
        <h2 class="section-title section-title-sm">Comprobantes enviados desde el portal</h2>
        <div class="entity-sub">Revisa el comprobante en pantalla y aprueba o rechaza.</div>
    </div>
    <div class="finance-payment-request-list">
        @forelse($paymentRequests as $paymentRequest)
            @php
                $proofUrl = route('files.payment-proof', $paymentRequest);
                $proofMime = strtolower((string) ($paymentRequest->proof_mime_type ?? ''));
                $proofExt = strtolower(pathinfo((string) $paymentRequest->proof_path, PATHINFO_EXTENSION));
                $imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'bmp', 'heic', 'heif', 'svg'];
                $isImage = str_starts_with($proofMime, 'image/')
                    || ($proofMime === '' && in_array($proofExt, $imageExtensions, true))
                    || ($proofMime === 'application/octet-stream' && in_array($proofExt, $imageExtensions, true));
                $isPdf = $proofMime === 'application/pdf'
                    || str_ends_with(strtolower($paymentRequest->proof_path), '.pdf');
            @endphp
            <article class="finance-payment-request-card">
                <div class="finance-payment-request-head">
                    <div>
                        <div class="table-title">{{ $paymentRequest->student?->full_name ?? 'N/D' }}</div>
                        <div class="table-sub">{{ $paymentRequest->representative?->full_name ? 'Enviado por representante: '.$paymentRequest->representative->full_name : 'Enviado por alumno' }}</div>
                        @if($paymentRequest->submitted_at)
                            <div class="table-sub">Recibido: {{ $paymentRequest->submitted_at->format('d/m/Y H:i') }}</div>
                        @endif
                    </div>
                    <div>
                        @include('partials.ui.status', ['status' => $paymentRequest->status])
                    </div>
                </div>
                <div class="finance-payment-request-meta">
                    <div><strong>Cargo:</strong> {{ $paymentRequest->charge?->concept ?? 'N/D' }}</div>
                    <div><strong>Monto solicitado:</strong>
                        @if(($paymentRequest->currency ?? 'USD') === 'VES')
                            {{ \App\Support\MoneyFormat::ves((float) ($paymentRequest->original_amount ?? $paymentRequest->amount)) }}
                            → {{ \App\Support\MoneyFormat::usd((float) $paymentRequest->amount) }}
                            @if($paymentRequest->exchange_rate)
                                <span class="table-sub">(tasa {{ MoneyFormat::rate((float) $paymentRequest->exchange_rate) }})</span>
                            @endif
                        @else
                            {{ \App\Support\MoneyFormat::usd((float) $paymentRequest->amount) }}
                        @endif
                    </div>
                    <div><strong>Referencia:</strong> {{ $paymentRequest->reference ?: 'Sin referencia' }}</div>
                    @if($paymentRequest->status === \App\Models\ChargePaymentRequest::STATUS_PENDING_VALIDATION
                        && ($duplicatePayment = \App\Services\PaymentRegistrationService::findDuplicateReference($paymentRequest->reference, $paymentRequest->payment_method_id)))
                        <div class="field-error">Atención: esta referencia ya está en el pago {{ $duplicatePayment->receipt?->receipt_number ?? '#'.$duplicatePayment->id }} del {{ $duplicatePayment->paid_at?->format('d/m/Y') }}. Revisa que no sea el mismo comprobante.</div>
                    @endif
                    @if($paymentRequest->payment_method)
                        <div><strong>Método declarado:</strong> {{ $paymentRequest->payment_method }}</div>
                    @endif
                </div>
                <div class="finance-payment-request-panes">
                    <div class="finance-payment-request-pane">
                        <h4>Comprobante</h4>
                        <button type="button" class="btn secondary finance-proof-open-btn" data-modal-open="finance-proof-dialog-{{ $paymentRequest->id }}">
                            Ver comprobante
                        </button>
                        <div class="table-sub">{{ $paymentRequest->proof_original_name ?: 'Archivo adjunto' }}</div>
                    </div>
                    <div class="finance-payment-request-pane finance-payment-request-pane-actions">
                        <h4>Decisión</h4>
                        @if($paymentRequest->status === \App\Models\ChargePaymentRequest::STATUS_PENDING_VALIDATION)
                            <div class="finance-payment-request-actions-row">
                                <form method="POST" action="{{ route('finance.payment-requests.review', $paymentRequest) }}" class="finance-payment-action-form" data-guard-submit>
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="action" value="approve">
                                    <label class="finance-reject-label" for="approve-paid-at-{{ $paymentRequest->id }}">Fecha del pago</label>
                                    <input type="date" id="approve-paid-at-{{ $paymentRequest->id }}" name="paid_at" required max="{{ now()->toDateString() }}" value="{{ ($paymentRequest->submitted_at ?? now())->toDateString() }}">
                                    <button class="btn" type="submit" data-submit-busy-label="Aprobando…">Aprobar</button>
                                </form>
                                <form method="POST" action="{{ route('finance.payment-requests.review', $paymentRequest) }}" class="finance-payment-action-form finance-payment-reject-form" data-guard-submit>
                                    @csrf
                                    @method('PATCH')
                                    <input type="hidden" name="action" value="reject">
                                    <label class="finance-reject-label" for="reject-reason-{{ $paymentRequest->id }}">Motivo de rechazo</label>
                                    <input id="reject-reason-{{ $paymentRequest->id }}" name="rejection_reason" required maxlength="500" list="reject-reasons" placeholder="Elige o escribe el motivo (se le envía a la familia)">
                                    <button class="btn secondary" type="submit" data-submit-busy-label="Rechazando…">Rechazar</button>
                                </form>
                            </div>
                        @else
                            <div class="table-sub">{{ $paymentRequest->status === \App\Models\ChargePaymentRequest::STATUS_APPROVED ? 'Esta solicitud ya fue aprobada y aplicada.' : 'Esta solicitud fue rechazada.' }}</div>
                            @if($paymentRequest->status === \App\Models\ChargePaymentRequest::STATUS_REJECTED && $paymentRequest->rejection_reason)
                                <div class="finance-payment-reject-note"><strong>Motivo registrado:</strong> {{ $paymentRequest->rejection_reason }}</div>
                            @endif
                        @endif
                    </div>
                </div>
            </article>
            <dialog id="finance-proof-dialog-{{ $paymentRequest->id }}" class="finance-proof-dialog">
                <div class="finance-proof-dialog-head">
                    <h3 class="finance-proof-dialog-title">Comprobante · {{ $paymentRequest->student?->full_name ?? 'Alumno' }}</h3>
                    <button type="button" class="charge-pay-dialog-close" data-modal-close aria-label="Cerrar">&times;</button>
                </div>
                <div class="finance-proof-dialog-body">
                    @if($isImage)
                        <img src="{{ $proofUrl }}" alt="Comprobante de pago" class="finance-proof-img">
                    @elseif($isPdf)
                        <iframe src="{{ $proofUrl }}" title="Comprobante PDF" class="finance-proof-iframe"></iframe>
                    @else
                        <p class="finance-proof-fallback">No hay vista previa para este tipo de archivo.</p>
                        <p><a class="btn secondary" href="{{ $proofUrl }}" target="_blank" rel="noopener">Abrir o descargar archivo</a></p>
                    @endif
                </div>
                <div class="finance-proof-dialog-footer">
                    <a class="btn secondary" href="{{ $proofUrl }}" target="_blank" rel="noopener">Abrir en pestaña nueva</a>
                    <button type="button" class="btn" data-modal-close>Cerrar</button>
                </div>
            </dialog>
        @empty
            <div class="empty-state-inline">No hay comprobantes en este estado.</div>
        @endforelse
    </div>
    @if($paymentRequests->hasPages())
        {{ $paymentRequests->links() }}
    @endif
    <datalist id="reject-reasons">
        <option value="El monto del comprobante no coincide con el cargo.">
        <option value="No se encontró la transferencia en la cuenta.">
        <option value="El comprobante no se lee bien. Envíalo de nuevo, por favor.">
        <option value="La referencia ya fue usada en otro pago.">
        <option value="El comprobante corresponde a otro alumno o a otro cargo.">
    </datalist>
</div>
