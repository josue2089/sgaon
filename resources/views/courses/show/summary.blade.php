{{-- Resumen del curso: datos, programa y acciones. #559 --}}
<div class="detail-grid">
    <div class="card">
        <h2 class="section-title">Ficha del curso</h2>
        <div class="detail-list">
            <div><strong>Código:</strong> {{ $course->code ?: 'Sin código' }}</div>
            <div><strong>Etapa:</strong> {{ $course->level?->name ?? 'N/D' }}</div>
            <div><strong>Programa:</strong> {{ $course->program?->name ?? 'N/D' }}</div>
            <div><strong>Nivel real:</strong> {{ $course->programLevel ? $course->programLevel->sort_order.'/'.$course->programLevel->program_total.' · '.$course->programLevel->name : ($course->courseLevel?->name ?? 'N/D') }}</div>
            @if($course->programLevel?->cefrSummary())
                <div><strong>Equivalencia:</strong> {{ $course->programLevel->cefrSummary() }}@if($course->programLevel->book) · {{ $course->programLevel->book }}@endif</div>
            @endif
            <div><strong>Precio base:</strong>
                @php $resolvedPrice = $course->programLevel?->resolvedBasePriceEur(); @endphp
                @if($resolvedPrice)
                    {{ \App\Support\MoneyFormat::eur($resolvedPrice) }}
                    @if(! $course->programLevel?->base_price_eur)
                        <span class="entity-sub">(programa)</span>
                    @endif
                @else
                    Sin definir
                @endif
            </div>
            <div><strong>Período:</strong> {{ $course->period?->code ?? 'N/D' }}</div>
            <div><strong>Horario:</strong> {{ $course->scheduleTemplate?->display_label ?? 'N/D' }}</div>
            <div><strong>Fecha inicio:</strong> {{ $course->start_date?->format('d/m/Y') ?? 'N/D' }}</div>
            <div><strong>Fecha fin:</strong> {{ $course->end_date?->format('d/m/Y') ?? 'N/D' }}</div>
            <div><strong>Duración:</strong> {{ $course->academic_hours ? $course->academic_hours.' horas académicas' : 'N/D' }}</div>
            <div><strong>Grupo operativo:</strong> {{ $group?->name ?? 'No generado' }}</div>
        </div>
    </div>

    <div class="card">
        <h2 class="section-title">Agregar estudiantes</h2>
        @if($group)
            <form method="POST" action="{{ route('courses.students.sync', $course) }}" data-student-picker>
                @csrf
                <div class="stack-sm student-picker">
                    <div class="student-picker-summary">
                        <div>
                            <div class="table-title">Selección de alumnos</div>
                            <div class="table-sub">
                                {{ $availableStudents->count() }} disponibles para este curso
                            </div>
                        </div>
                        <div class="student-picker-summary-meta" data-picker-count>0 seleccionados</div>
                    </div>
                    <div class="form-actions">
                        <button class="btn secondary" type="button" data-picker-open>Seleccionar estudiantes</button>
                        @include('partials.finance.skip-tuition')
                        <button class="btn" type="submit">Agregar estudiantes</button>
                    </div>
                    <div class="student-picker-selection" data-picker-selection>Sin alumnos seleccionados.</div>
                    @error('student_ids')
                        <div class="flash err">{{ $message }}</div>
                    @enderror
                </div>

                <div class="student-picker-modal" data-picker-modal hidden role="dialog" aria-modal="true" aria-labelledby="course-picker-title">
                    <div class="student-picker-backdrop" data-picker-close></div>
                    <div class="student-picker-dialog card">
                        <div class="student-picker-head">
                            <div>
                                <h3 class="section-title" id="course-picker-title">Seleccionar estudiantes</h3>
                                <p class="page-subtitle">Solo se muestran alumnos activos del campus del curso que aún no están inscritos.</p>
                            </div>
                            <button class="btn secondary" type="button" data-picker-close>Cerrar</button>
                        </div>

                        @if($availableStudents->count() > 0)
                            <div class="student-picker-toolbar">
                                <input type="text" placeholder="Buscar por nombre, email, cédula o representante" aria-label="Buscar alumno" data-picker-search>
                                <label class="student-picker-toggle">
                                    <input type="checkbox" data-picker-toggle-all>
                                    <span>Seleccionar visibles</span>
                                </label>
                            </div>

                            <div class="table-wrap">
                                <table class="data-table">
                                    <thead>
                                    <tr>
                                        <th scope="col"><span class="sr-only">Seleccionar</span></th>
                                        <th scope="col">Alumno</th>
                                        <th scope="col">Email</th>
                                        <th scope="col">Nivel actual</th>
                                        <th scope="col">Estatus</th>
                                    </tr>
                                    </thead>
                                    <tbody data-picker-rows>
                                    @foreach($availableStudents as $student)
                                        @php
                                            $currentEnrollment = $student->enrollments->firstWhere('status', 'active') ?: $student->enrollments->first();
                                            $currentLevel = $currentEnrollment?->group?->course?->programLevel ?: $currentEnrollment?->group?->course?->courseLevel;
                                        @endphp
                                        <tr data-picker-row data-search="{{ \App\Support\StudentSearch::haystack($student) }}">
                                            <td>
                                                <input
                                                    type="checkbox"
                                                    name="student_ids[]"
                                                    value="{{ $student->id }}"
                                                    data-picker-checkbox
                                                    aria-label="Seleccionar a {{ $student->full_name }}"
                                                    @checked(in_array($student->id, old('student_ids', [])))
                                                >
                                            </td>
                                            <td>
                                                <div class="table-user">
                                                    <span class="table-avatar">
                                                        @if($student->profile_photo_path)
                                                            <img src="{{ asset('storage/'.$student->profile_photo_path) }}" alt="{{ $student->full_name }}">
                                                        @else
                                                            {{ strtoupper(substr($student->first_name, 0, 1)) }}
                                                        @endif
                                                    </span>
                                                    <div>
                                                        <div class="table-title">{{ $student->full_name }}</div>
                                                    </div>
                                                </div>
                                            </td>
                                            <td>{{ $student->email ?: 'Sin email' }}</td>
                                            <td>{{ $currentLevel ? (($currentLevel->sort_order ?? $currentLevel->scale_position).'/'.($currentLevel->program_total ?? $currentLevel->scale_total).' · '.$currentLevel->name) : 'N/D' }}</td>
                                            <td>@include('partials.ui.status', ['status' => $student->status])</td>
                                        </tr>
                                    @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <div class="form-actions">
                                <button class="btn secondary" type="button" data-picker-close>Listo</button>
                                <button class="btn" type="submit">Agregar estudiantes</button>
                            </div>
                        @else
                            <div class="empty-state">No hay alumnos activos disponibles para agregar a este curso.</div>
                        @endif
                    </div>
                </div>
            </form>
        @else
            <div class="empty-state">Completa la configuración operativa del curso para generar el grupo y habilitar inscripciones.</div>
        @endif
    </div>
</div>
