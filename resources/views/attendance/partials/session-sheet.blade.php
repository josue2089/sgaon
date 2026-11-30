{{-- Hoja de la sesión elegida: encabezado, alumnos y guardado. #559 --}}
<div class="card attendance-session-head">
    <div>
        <h2 class="section-title">{{ $selectedSession->group?->course?->name ?? $selectedSession->group?->name }}</h2>
        <div class="entity-sub">
            {{ $selectedSession->session_date?->locale('es')->isoFormat('dddd D [de] MMMM') }}
            @if($selectedSession->starts_at) · {{ substr($selectedSession->starts_at, 0, 5) }}{{ $selectedSession->ends_at ? ' - '.substr($selectedSession->ends_at, 0, 5) : '' }}@endif
        </div>
        @if($selectedSession->date_locked && $selectedSession->rescheduled_from)
            @include('partials.ui.status-badge', ['tone' => 'info', 'text' => 'Movida desde el '.$selectedSession->rescheduled_from->format('d/m/Y')])
        @endif
        @if($selectedSession->held_on_holiday)
            @include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Se dio en feriado'.($sessionHoliday ? ' ('.$sessionHoliday->name.')' : '')])
        @endif
    </div>
    <button class="btn secondary" type="button" data-modal-open="reschedule-modal">Cambiar fecha de la clase</button>
</div>
@if($sessionHoliday && ! $selectedSession->held_on_holiday)
    <div class="flash warn">
        Esta clase cae en feriado ({{ $sessionHoliday->name }}). Usa "Cambiar fecha de la clase" para moverla al día en que realmente se dio.
    </div>
@endif
<x-ui.modal id="reschedule-modal" title="Cambiar fecha de la clase" size="md"
    subtitle="Si la clase se dio (o se dará) otro día, cámbiala aquí. La asistencia se mueve con ella."
    :data-open-on-load="$errors->has('session_date') ? '1' : null">
    <p class="entity-sub">Si ese día el grupo ya tiene clase, marca "Correr también las clases siguientes": cada clase pasa al próximo día del horario con su asistencia.</p>
    <form method="POST" action="{{ route('attendance.reschedule') }}" data-guard-submit class="form-grid">
        @csrf
        <input type="hidden" name="class_session_id" value="{{ $selectedSession->id }}">
        <div>
            <label for="reschedule-date">Fecha</label>
            <input id="reschedule-date" type="date" name="session_date" required
                   value="{{ old('session_date', $selectedSession->session_date?->format('Y-m-d')) }}">
        </div>
        <label class="checkbox-inline">
            <input type="checkbox" name="cascade" value="1" @checked(old('cascade'))>
            Correr también las clases siguientes
        </label>
        <label class="checkbox-inline">
            <input type="checkbox" name="held_on_holiday" value="1" @checked(old('held_on_holiday'))>
            La clase se dio aunque era feriado
        </label>
        <div class="form-actions ui-modal-foot">
            <button class="btn secondary" type="button" data-modal-close>Cancelar</button>
            <button class="btn" type="submit" data-submit-busy-label="Moviendo…">Cambiar fecha</button>
        </div>
    </form>
</x-ui.modal>

<div class="card">
    @unless($canRecordAttendance)
        <div class="flash warn attendance-locked-notice">
            Esta sesión está programada para el {{ $selectedSession->session_date?->format('d/m/Y') }}.
            Podés consultar la ficha, pero la asistencia se habilitará ese día.
        </div>
    @endunless
    <form method="POST" action="{{ route('attendance.store') }}" @class(['attendance-form--locked' => ! $canRecordAttendance])>
        @csrf
        <input type="hidden" name="class_session_id" value="{{ $selectedSession->id }}">
        <fieldset @disabled(! $canRecordAttendance)>
        <div class="attendance-program-card">
            <div class="section-head">
                <h2 class="section-title">Programa de la sesión</h2>
                <div class="entity-sub">Indica el contenido visto y si el profesor va al día.</div>
            </div>
            <div class="detail-list detail-list-soft">
                <div><strong>Clase planificada:</strong> {{ $selectedSession->planned_class_label ?: 'N/D' }}</div>
                <div><strong>Unidad:</strong> {{ $selectedSession->planned_unit ?: 'N/D' }}</div>
                <div><strong>Contenido esperado:</strong> {{ $selectedSession->planned_content ?: 'Sin contenido planificado' }}</div>
                @if($selectedSession->plannedLesson?->typeLabel())
                    <div><strong>Tipo de clase:</strong> {{ $selectedSession->plannedLesson->typeLabel() }}</div>
                @endif
            </div>
            {{-- #470: estructura oficial de la clase del programa, como guía para el profesor. --}}
            @php
                $framework = $selectedSession->group?->course?->program?->class_framework ?? [];
            @endphp
            @if($framework !== [])
                <details class="attendance-framework" open>
                    <summary><strong>Estructura de la clase</strong></summary>
                    <ol>
                        @foreach($framework as $step)
                            <li>{{ $step }}</li>
                        @endforeach
                    </ol>
                </details>
            @endif
            <div class="grid-3">
                <div>
                    <label for="attendance-topic">Programa ejecutado / tema visto</label>
                    <input id="attendance-topic" type="text" name="topic" value="{{ old('topic', $selectedSession->topic ?? '') }}" placeholder="Ej. Verbo to be">
                </div>
                <div>
                    <label for="attendance-program-status">Avance del programa</label>
                    <select id="attendance-program-status" name="program_status">
                        <option value="">Sin indicar</option>
                        <option value="on_track" @selected(old('program_status', $selectedSession->program_status ?? '') === 'on_track')>Al día</option>
                        <option value="delayed" @selected(old('program_status', $selectedSession->program_status ?? '') === 'delayed')>Con retraso</option>
                    </select>
                </div>
                <div>
                    <label for="attendance-program-notes">Observación</label>
                    <input id="attendance-program-notes" type="text" name="program_notes" value="{{ old('program_notes', $selectedSession->program_notes ?? '') }}" placeholder="Observación del avance">
                </div>
            </div>
        </div>
        <div class="attendance-toolbar">
            <div class="attendance-toolbar-main">
                <div class="search attendance-search">
                    <input type="text" id="attendance-search" placeholder="Buscar por nombre, cédula o representante...">
                </div>
                <div class="attendance-shortcuts">
                    <span class="badge-pill badge-info">Atajos: P / A / T / J</span>
                    @if($previousSession)
                        @include('partials.ui.status-badge', ['tone' => 'info', 'text' => 'Base: '.$previousSession->session_date?->format('d M Y')])
                    @else
                        @include('partials.ui.status-badge', ['tone' => 'warn', 'text' => 'Sin sesión previa'])
                    @endif
                </div>
            </div>
            <div class="attendance-toolbar-actions">
                <div class="attendance-bulk">
                    <button class="btn secondary" type="button" data-bulk-status="present">Todos presentes</button>
                    <button class="btn secondary" type="button" data-bulk-status="absent">Todos ausentes</button>
                    <button class="btn secondary" type="button" data-bulk-status="late">Todos tarde</button>
                    <button class="btn secondary" type="button" data-bulk-status="justified">Todos justificadas</button>
                </div>
                <button class="btn secondary" type="button" id="btn-copy-last" @disabled(!$previousSession || ! $canRecordAttendance)>Copiar última asistencia</button>
                @if($canRecordAttendance)
                    <button class="btn" type="submit">Guardar asistencia</button>
                @endif
            </div>
        </div>
        <div class="attendance-sheet-wrap">
            <table class="attendance-sheet">
                <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">Alumno</th>
                    <th scope="col">Anterior</th>
                    <th scope="col">Marcación rápida</th>
                    <th scope="col">Estado</th>
                    <th scope="col">Nota</th>
                </tr>
                </thead>
                <tbody>
                @foreach($enrollments as $i => $enrollment)
                    @php
                        $currentStatus = $records[$enrollment->id]->status ?? 'present';
                        $previousStatus = $previousRecords[$enrollment->id]->status ?? null;
                    @endphp
                    <tr class="attendance-row attendance-row--{{ $currentStatus }}" data-student-name="{{ \App\Support\StudentSearch::haystack($enrollment->student) }}">
                        <td>{{ $loop->iteration }}</td>
                        <td>
                            <input type="hidden" name="records[{{ $i }}][enrollment_id]" value="{{ $enrollment->id }}">
                            <div class="attendance-student">
                                <span class="entity-avatar attendance-avatar">{{ strtoupper(substr($enrollment->student->first_name, 0, 1)) }}</span>
                                <div>
                                    <div class="attendance-student-name">{{ $enrollment->student->full_name }}</div>
                                    <div class="entity-sub">{{ $enrollment->student->email ?: 'Sin email' }}</div>
                                </div>
                            </div>
                        </td>
                        <td>
                            @if($previousStatus)
                                <span class="badge-pill attendance-pill attendance-pill--{{ $previousStatus }}">{{ \App\Support\StatusLabel::label($previousStatus, 'attendance') }}</span>
                            @else
                                <span class="entity-sub">N/D</span>
                            @endif
                        </td>
                        <td>
                            <div class="attendance-toggle-group">
                                <button type="button" class="attendance-toggle attendance-toggle--present" data-status-target="{{ $enrollment->id }}" data-status-value="present">P</button>
                                <button type="button" class="attendance-toggle attendance-toggle--absent" data-status-target="{{ $enrollment->id }}" data-status-value="absent">A</button>
                                <button type="button" class="attendance-toggle attendance-toggle--late" data-status-target="{{ $enrollment->id }}" data-status-value="late">T</button>
                                <button type="button" class="attendance-toggle attendance-toggle--justified" data-status-target="{{ $enrollment->id }}" data-status-value="justified">J</button>
                            </div>
                        </td>
                        <td>
                            <select name="records[{{ $i }}][status]" class="attendance-status" data-enrollment-id="{{ $enrollment->id }}">
                                @foreach($statuses as $status)
                                    <option value="{{ $status }}" @selected($currentStatus == $status)>{{ \App\Support\StatusLabel::label($status, 'attendance') }}</option>
                                @endforeach
                            </select>
                        </td>
                        <td>
                            <input name="records[{{ $i }}][notes]" class="attendance-notes" data-enrollment-id="{{ $enrollment->id }}" value="{{ $records[$enrollment->id]->notes ?? '' }}" placeholder="Observación opcional">
                            @if(($records[$enrollment->id]->status ?? null) === 'absent' && auth()->user()?->role === 'admin' && \Illuminate\Support\Facades\Route::has('students.makeups.create'))
                                <a class="attendance-makeup-link" href="{{ route('students.makeups.create', $enrollment->student) }}">Registrar recuperativa</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="attendance-footer attendance-savebar">
            <div class="entity-sub">
                @if($canRecordAttendance)
                    Consejo: usa `P`, `A`, `T`, `J` sobre la fila enfocada para registrar más rápido.
                @else
                    La marcación estará disponible a partir del {{ $selectedSession->session_date?->format('d/m/Y') }}.
                @endif
            </div>
            @if($canRecordAttendance)
                <button class="btn" type="submit">Guardar asistencia</button>
            @endif
        </div>
        </fieldset>
    </form>
</div>
