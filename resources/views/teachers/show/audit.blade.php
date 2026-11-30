{{-- Auditoría del profesor. #559 --}}
<div class="card" id="auditoria">
    <div class="section-head">
        <h2 class="section-title">Auditoría reciente</h2>
        <div class="entity-sub">Cambios sobre el perfil docente</div>
    </div>
    @include('partials.ui.audit-timeline', ['auditLogs' => $auditLogs])
</div>
