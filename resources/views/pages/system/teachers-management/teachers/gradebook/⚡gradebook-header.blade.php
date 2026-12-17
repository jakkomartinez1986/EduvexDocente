<div>
    <div class="flex items-center justify-between mb-6">
        <div>
            <flux:heading size="xl">{{ __('Libro de Calificaciones') }}</flux:heading>
            <flux:text variant="subtle" class="mt-1">{{ __('Gestion de calificaciones por asignatura y grado') }}</flux:text>
        </div>
    </div>

    <nav class="mb-6 flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:text-zinc-700 dark:hover:text-zinc-300 transition">{{ __('Dashboard') }}</a>
        <span>/</span>
        <span class="text-zinc-900 dark:text-zinc-100 font-medium">{{ __('Libro de Calificaciones') }}</span>
    </nav>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-6">
        <div>
            <flux:label>{{ __('Asignatura') }}</flux:label>
            <flux:select wire:model.live="selectedSubjectId" wire:key="subject-select">
                <option value="0" @selected(!$selectedSubjectId)>{{ __('Seleccione asignatura') }}</option>
                @foreach($subjects as $subject)
                    <option value="{{ $subject['id'] }}" @selected((int) $selectedSubjectId === (int) $subject['id'])>{{ $subject['subject_name'] }}</option>
                @endforeach
            </flux:select>
        </div>
        <div>
            <flux:label>{{ __('Grado') }}</flux:label>
            <flux:select wire:model.live="selectedGradeId" wire:key="grade-select-{{ $selectedSubjectId ?? 'none' }}">
                <option value="0" @selected(!$selectedGradeId)>{{ __('Seleccione un grado') }}</option>
                @foreach($grades as $grade)
                    <option value="{{ $grade['id'] }}" @selected((int) $selectedGradeId === (int) $grade['id'])>{{ $grade['grade_name'] }} - {{ $grade['section'] }} - {{ $grade->nivel->shift['shift_name'] ?? '' }}</option>
                @endforeach
            </flux:select>
        </div>
        <div>
            <flux:label>{{ __('Trimestre') }}</flux:label>
            <div class="flex gap-1 bg-zinc-100 dark:bg-zinc-800 border border-zinc-200 dark:border-zinc-700 rounded-lg p-1">
                @foreach($trimesters as $trimester)
                    <button wire:click="$set('selectedTrimesterId', {{ $trimester['id'] }})"
                            class="flex-1 px-3 py-1.5 rounded-md text-xs font-semibold transition
                                   {{ $selectedTrimesterId == $trimester['id']
                                       ? 'bg-blue-600 text-white shadow-sm'
                                       : 'text-zinc-600 dark:text-zinc-400 hover:bg-white dark:hover:bg-zinc-700' }}">
                        {{ $trimester['trimester_name'] }}
                    </button>
                @endforeach
                @if(!$this->isQualitativeSubject())
                <button wire:click="$set('selectedTrimesterId', -1)"
                        class="flex-1 px-3 py-1.5 rounded-md text-xs font-semibold transition
                               {{ $selectedTrimesterId == -1
                                   ? 'bg-blue-600 text-white shadow-sm'
                                   : 'text-zinc-600 dark:text-zinc-400 hover:bg-white dark:hover:bg-zinc-700' }}">
                    {{ __('Supletorio') }}
                </button>
                @endif
            </div>
        </div>
    </div>

    @if($selectedSubjectId && $selectedGradeId)
        @php $formativeCompliance = ($selectedTrimesterId != -1 && ! $this->isQualitativeSubject()) ? $this->getFormativeCompliance() : null; @endphp
        <div class="mb-4 rounded-xl border border-blue-200 bg-blue-50/70 px-4 py-3 dark:border-blue-800 dark:bg-blue-900/20">
            <div class="grid grid-cols-1 gap-3 lg:grid-cols-[minmax(0,1.35fr)_minmax(0,1fr)] lg:items-start">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                        <h2 class="text-base font-bold leading-tight text-zinc-900 dark:text-zinc-100">{{ $this->getSubjectName() }}</h2>
                        <span class="text-sm text-zinc-600 dark:text-zinc-400">{{ $this->getGradeName() }}</span>
                        <span class="text-sm text-zinc-500 dark:text-zinc-400">{{ $this->getShiftName() }}</span>
                        <span class="inline-flex items-center rounded-full bg-white/80 px-2 py-0.5 text-xs font-medium text-zinc-600 ring-1 ring-blue-100 dark:bg-zinc-800/70 dark:text-zinc-300 dark:ring-blue-900/50">{{ $this->getStudentCount() }} {{ __('estudiantes') }}</span>
                    </div>

                    @if($formativeCompliance)
                        <div class="mt-2 flex flex-wrap items-center gap-1.5 text-[11px]">
                            <span class="font-semibold text-zinc-700 dark:text-zinc-200">{{ __('Control de insumos formativos') }}</span>
                            <span class="rounded-md bg-white/80 px-2 py-0.5 text-zinc-600 ring-1 ring-zinc-200 dark:bg-zinc-800/70 dark:text-zinc-300 dark:ring-zinc-700">{{ __('Bloques/sem.') }}: <span class="font-semibold">{{ $formativeCompliance['weekly_hours'] ?? '-' }}</span></span>
                            <span class="rounded-md bg-white/80 px-2 py-0.5 text-zinc-600 ring-1 ring-zinc-200 dark:bg-zinc-800/70 dark:text-zinc-300 dark:ring-zinc-700">{{ __('Mín.') }}: <span class="font-semibold">{{ $formativeCompliance['minimum_required'] ?? '-' }}</span></span>
                            <span class="rounded-md bg-white/80 px-2 py-0.5 text-zinc-600 ring-1 ring-zinc-200 dark:bg-zinc-800/70 dark:text-zinc-300 dark:ring-zinc-700">{{ __('Reg.') }}: <span class="font-semibold">{{ $formativeCompliance['registered'] }}</span></span>
                            <span class="rounded-md bg-white/80 px-2 py-0.5 text-zinc-600 ring-1 ring-zinc-200 dark:bg-zinc-800/70 dark:text-zinc-300 dark:ring-zinc-700">{{ __('Pend.') }}: <span class="font-semibold">{{ $formativeCompliance['missing'] }}</span></span>
                            @if($formativeCompliance['minimum_required'] === null)
                                <span class="inline-flex items-center rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ __('Sin validación automática') }}</span>
                            @elseif($formativeCompliance['compliant'])
                                <span class="inline-flex items-center rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300">{{ __('Cumplimiento completado') }}</span>
                            @else
                                <span class="inline-flex items-center rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-semibold text-amber-700 dark:bg-amber-900/30 dark:text-amber-300">{{ __('Faltan :n', ['n' => $formativeCompliance['missing']]) }}</span>
                            @endif
                        </div>
                        <p class="mt-1.5 text-[11px] leading-relaxed {{ $formativeCompliance['minimum_required'] === null ? 'text-zinc-600 dark:text-zinc-400' : ($formativeCompliance['compliant'] ? 'text-emerald-700 dark:text-emerald-300' : 'text-amber-700 dark:text-amber-300') }}">
                            @if($formativeCompliance['weekly_hours'] === null)
                                {{ __('No se encontró horario activo para esta asignatura/curso/trimestre. Configure el horario para validar automáticamente el mínimo de insumos formativos.') }}
                            @elseif($formativeCompliance['minimum_required'] === null)
                                {{ __('No existe una política/rango configurado para :n bloques/horas semanales en el período académico seleccionado.', ['n' => $formativeCompliance['weekly_hours']]) }}
                            @elseif($formativeCompliance['compliant'])
                                {{ __('Cumplimiento de insumos formativos completado. La impresión del reporte sumativo está habilitada.') }}
                            @else
                                {{ __('Para habilitar la impresión del reporte sumativo debes completar los :min insumos formativos mínimos establecidos para esta asignatura. Actualmente tienes :registered registrados; te faltan :missing.', ['min' => $formativeCompliance['minimum_required'], 'registered' => $formativeCompliance['registered'], 'missing' => $formativeCompliance['missing']]) }}
                            @endif
                        </p>
                    @endif
                </div>

                @if(!$this->isQualitativeSubject())
                    <div class="flex flex-col gap-2 lg:border-l lg:border-blue-200/80 lg:pl-3 dark:lg:border-blue-800/80">
                        @if($gradingScheme && $selectedTrimesterId != -1)
                            <div class="flex flex-wrap items-center gap-1.5">
                                <span class="text-[11px] font-semibold uppercase tracking-wide text-blue-700 dark:text-blue-300">{{ __('Esquema') }}</span>
                                <span class="rounded-full border border-zinc-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ __('Formativo') }} {{ number_format($gradingScheme->formative_percentage, 2) }}%</span>
                                <span class="rounded-full border border-zinc-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ __('Examen') }} {{ number_format($gradingScheme->exam_percentage, 2) }}%</span>
                                <span class="rounded-full border border-zinc-200 bg-white px-2 py-0.5 text-[11px] font-semibold text-zinc-600 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">{{ __('Proyecto') }} {{ number_format($gradingScheme->project_percentage, 2) }}%</span>
                            </div>
                        @endif

                        @if($selectedTrimesterId != -1)
                            <div class="grid grid-cols-2 gap-2">
                                <div class="flex flex-col gap-1.5">
                                    <span class="px-0.5 text-[10px] font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Formativas') }}</span>
                                    <flux:button size="sm" variant="primary" icon="printer" class="w-full justify-center"
                                                 href="{{ route('admin.summaries.gradebook.pdf.print-formative', [
                                                     'subject_id' => $selectedSubjectId,
                                                     'grade_id' => $selectedGradeId,
                                                     'trimester_id' => $selectedTrimesterId,
                                                 ]) }}"
                                                 target="_blank"
                                                 title="{{ __('Imprimir notas formativas') }}">
                                        {{ __('Imprimir') }}
                                    </flux:button>
                                    <flux:button size="sm" variant="filled" color="green" icon="document-arrow-down" class="w-full justify-center"
                                                 href="{{ route('admin.summaries.gradebook.excel.formative', [
                                                     'subject_id' => $selectedSubjectId,
                                                     'grade_id' => $selectedGradeId,
                                                     'trimester_id' => $selectedTrimesterId,
                                                 ]) }}"
                                                 title="{{ __('Exportar notas formativas a Excel') }}">
                                        {{ __('Excel') }}
                                    </flux:button>
                                </div>
                                <div class="flex flex-col gap-1.5">
                                    <span class="px-0.5 text-[10px] font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Sumativas') }}</span>
                                    @if($formativeCompliance && $formativeCompliance['minimum_required'] !== null && ! $formativeCompliance['compliant'])
                                        <flux:button size="sm" variant="filled" color="emerald" icon="printer" class="w-full justify-center" disabled
                                                     title="{{ __('Completa los insumos formativos mínimos para habilitar este reporte.') }}">
                                            {{ __('Imprimir') }}
                                        </flux:button>
                                        <flux:button size="sm" variant="filled" color="green" icon="document-arrow-down" class="w-full justify-center" disabled
                                                     title="{{ __('Completa los insumos formativos mínimos para habilitar este reporte.') }}">
                                            {{ __('Excel') }}
                                        </flux:button>
                                    @else
                                        <flux:button size="sm" variant="filled" color="emerald" icon="printer" class="w-full justify-center"
                                                     href="{{ route('admin.summaries.gradebook.pdf.print-summative', [
                                                         'subject_id' => $selectedSubjectId,
                                                         'grade_id' => $selectedGradeId,
                                                         'trimester_id' => $selectedTrimesterId,
                                                     ]) }}"
                                                     target="_blank"
                                                     title="{{ __('Imprimir notas sumativas') }}">
                                            {{ __('Imprimir') }}
                                        </flux:button>
                                        <flux:button size="sm" variant="filled" color="green" icon="document-arrow-down" class="w-full justify-center"
                                                     href="{{ route('admin.summaries.gradebook.excel.summative', [
                                                         'subject_id' => $selectedSubjectId,
                                                         'grade_id' => $selectedGradeId,
                                                         'trimester_id' => $selectedTrimesterId,
                                                     ]) }}"
                                                     title="{{ __('Exportar notas sumativas a Excel') }}">
                                            {{ __('Excel') }}
                                        </flux:button>
                                        <flux:button size="sm" variant="filled" color="blue" icon="document-arrow-down" class="w-full justify-center"
                                                     href="{{ route('admin.summaries.gradebook.excel.all-summative', [
                                                         'subject_id' => $selectedSubjectId,
                                                         'grade_id' => $selectedGradeId,
                                                         'trimester_id' => $selectedTrimesterId,
                                                     ]) }}"
                                                     title="{{ __('Exportar todas las sumativas a Excel') }}">
                                            {{ __('Todas las sumativas') }}
                                        </flux:button>
                                    @endif
                                </div>
                            </div>
                        @endif

                        @if($selectedTrimesterId == ($trimesters[2]['id'] ?? null))
                            <div>
                                <flux:button size="sm" variant="filled" color="blue" icon="document-chart-bar" class="w-full justify-center sm:w-auto"
                                             href="{{ route('admin.summaries.gradebook.pdf.subject-annual-report', [
                                                 'subject_id' => $selectedSubjectId,
                                                 'grade_id' => $selectedGradeId,
                                             ]) }}"
                                             target="_blank"
                                             title="{{ __('Informe anual de la asignatura') }}">
                                    {{ __('Informe Anual') }}
                                </flux:button>
                            </div>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
