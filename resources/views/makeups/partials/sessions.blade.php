{{-- Bloques recuperativos: tabla, modales de crear y editar, y su script. #559 --}}
<div class="card table-card">
    <div class="module-head">
        <div>
            <h3 class="section-title section-title-sm">Bloques recuperativos</h3>
            <nav class="section-tabs" aria-label="Bloques">
                <a href="{{ $sessionTab('upcoming') }}" @class(['section-tab', 'is-active' => $sessionsScope === 'upcoming'])>Próximos</a>
                <a href="{{ $sessionTab('past') }}" @class(['section-tab', 'is-active' => $sessionsScope === 'past'])>Anteriores (60 días)</a>
            </nav>
        </div>
        <button class="btn" type="button" data-modal-open="makeup-session-create">Nuevo bloque</button>
    </div>
    @error('session')<div class="form-error">{{ $message }}</div>@enderror
    <div class="table-wrap">
        <table class="data-table">
            <thead>
            <tr><th scope="col">Fecha</th><th scope="col">Horario</th><th scope="col">Profesor</th><th scope="col">Programa</th><th scope="col">Nivel</th><th scope="col">Cupos</th><th scope="col">Estado</th><th scope="col"><span class="sr-only">Acciones</span></th></tr>
            </thead>
            <tbody>
            @forelse($makeupSessions as $session)
                @php($editable = ! in_array($session->status, ['cancelled', 'completed'], true))
                <tr>
                    <td>{{ $session->session_date?->locale('es')->isoFormat('ddd D/MM/YYYY') ?? 'N/D' }}</td>
                    <td>{{ substr((string) $session->starts_at, 0, 5) }} - {{ substr((string) $session->ends_at, 0, 5) }}</td>
                    <td>{{ $session->teacher?->full_name ?? 'N/D' }}</td>
                    <td>{{ $session->program?->name ?? 'N/D' }}</td>
                    <td>{{ $session->programLevel?->name ?? 'N/D' }}</td>
                    <td>{{ $session->booked_count }}/{{ $session->capacity }}</td>
                    <td>@include('partials.ui.status', ['status' => $session->status, 'domain' => 'booking'])</td>
                    <td class="table-actions">
                        @if($editable)
                            <button class="btn-link" type="button" data-modal-open="makeup-session-edit"
                                    data-session-edit="{{ json_encode([
                                        'action' => route('makeups.sessions.update', $session),
                                        'teacher_id' => $session->teacher_id,
                                        'program_id' => $session->program_id,
                                        'program_level_id' => $session->program_level_id,
                                        'session_date' => $session->session_date?->toDateString(),
                                        'starts_at' => substr((string) $session->starts_at, 0, 5),
                                        'ends_at' => substr((string) $session->ends_at, 0, 5),
                                        'capacity' => $session->capacity,
                                        'notes' => $session->notes,
                                        'booked' => $session->booked_count,
                                    ]) }}">Editar</button>
                            <form method="POST" action="{{ route('makeups.sessions.cancel', $session) }}"
                                  data-confirm-title="Cancelar bloque" data-confirm-danger data-confirm-ok="Cancelar bloque" data-confirm-reason="Motivo (se incluye en la nota del bloque)"
                                  data-confirm="{{ $session->booked_count > 0 ? 'Este bloque tiene '.$session->booked_count.' reserva(s). Se liberarán y se avisará por correo a cada alumno para que reserve otro horario.' : 'El bloque dejará de estar disponible para reservar.' }}">
                                @csrf
                                <button class="btn-link-danger" type="submit">Cancelar</button>
                            </form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="8"><div class="empty-state-inline">{{ $sessionsScope === 'past' ? 'No hubo bloques en los últimos 60 días.' : 'No hay bloques próximos. Crea uno con "Nuevo bloque".' }}</div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</div>

@php($sessionFields = function (string $prefix) use ($teachers, $programs, $programLevels) { return compact('prefix', 'teachers', 'programs', 'programLevels'); })
<x-ui.modal id="makeup-session-create" title="Nuevo bloque recuperativo" size="md"
            :data-open-on-load="($errors->any() && old('form') === 'create') ? '1' : null">
    <form method="POST" action="{{ route('makeups.sessions.store') }}" class="stack-sm" id="makeup-session-create-form">
        @csrf
        <input type="hidden" name="form" value="create">
        <input type="hidden" name="status" value="open">
        @include('makeups.partials.session-fields', $sessionFields('create') + ['values' => old('form') === 'create' ? old() : ['capacity' => 8]])
    </form>
    <x-slot:footer>
        <button class="btn secondary" type="button" data-modal-close>Cerrar</button>
        <button class="btn" type="submit" form="makeup-session-create-form">Crear bloque</button>
    </x-slot:footer>
</x-ui.modal>

<x-ui.modal id="makeup-session-edit" title="Editar bloque recuperativo" size="md"
            subtitle="Si cambias la fecha o la hora, se avisa por correo a quienes lo tienen reservado.">
    <form method="POST" action="#" class="stack-sm" id="makeup-session-edit-form" data-session-edit-form>
        @csrf
        @method('PUT')
        @include('makeups.partials.session-fields', $sessionFields('edit') + ['values' => []])
        <p class="table-sub" data-session-booked></p>
    </form>
    <x-slot:footer>
        <button class="btn secondary" type="button" data-modal-close>Cerrar</button>
        <button class="btn" type="submit" form="makeup-session-edit-form">Guardar cambios</button>
    </x-slot:footer>
</x-ui.modal>

<script>
    (() => {
        // Nivel dependiente del programa: <select data-level-for="id-del-select-de-programa">.
        const syncLevels = (levelSelect) => {
            const program = document.getElementById(levelSelect.dataset.levelFor);
            if (!program) return;
            [...levelSelect.options].forEach((option) => {
                const hide = option.value !== '' && program.value !== '' && option.dataset.programId !== program.value;
                option.hidden = hide;
                option.disabled = hide;
                if (hide && option.selected) levelSelect.value = '';
            });
        };
        const levelSelects = [...document.querySelectorAll('select[data-level-for]')];
        levelSelects.forEach((levelSelect) => {
            document.getElementById(levelSelect.dataset.levelFor)?.addEventListener('change', () => syncLevels(levelSelect));
            syncLevels(levelSelect);
        });

        // Editar: un solo modal que se llena con los datos del bloque.
        const form = document.querySelector('[data-session-edit-form]');
        document.addEventListener('click', (event) => {
            const button = event.target.closest('[data-session-edit]');
            if (!button || !form) return;
            const data = JSON.parse(button.dataset.sessionEdit);
            form.action = data.action;
            ['teacher_id', 'program_id', 'session_date', 'starts_at', 'ends_at', 'capacity', 'notes'].forEach((field) => {
                const input = form.querySelector(`[name="${field}"]`);
                if (input) input.value = data[field] ?? '';
            });
            // #558: el selector de profesor con búsqueda muestra el valor cargado.
            form.querySelector('[name="teacher_id"]')?.dispatchEvent(new Event('change'));
            levelSelects.forEach(syncLevels);
            form.querySelector('[name="program_level_id"]').value = data.program_level_id ?? '';
            form.querySelector('[name="capacity"]').min = Math.max(1, data.booked);
            form.querySelector('[data-session-booked]').textContent = data.booked > 0 ? `Tiene ${data.booked} reserva(s): el cupo no puede ser menor.` : 'Todavía no tiene reservas.';
        });
    })();
</script>
