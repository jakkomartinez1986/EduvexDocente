<div class="mt-6" wire:key="calendar-trimester-summary">
    <flux:card>
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 mb-5">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-lg flex items-center justify-center bg-blue-100 text-blue-600 dark:bg-blue-950 dark:text-blue-300 shrink-0">
                    <flux:icon.calendar-days class="size-5" />
                </div>
                <div>
                    <flux:heading level="2">{{ __('Calendario académico') }}</flux:heading>
                    <flux:text class="text-xs text-zinc-500 dark:text-zinc-400">
                        {{ $yearName ? __('Año lectivo :year', ['year' => $yearName]) : __('Sin año lectivo activo') }}
                    </flux:text>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                @if (count($periods) > 0 || count($supletorioPeriods) > 0)
                    <flux:button
                        type="button"
                        variant="ghost"
                        size="sm"
                        wire:click="toggleExpanded"
                        aria-expanded="{{ $expanded ? 'true' : 'false' }}"
                    >
                        <span class="inline-flex items-center gap-1.5">
                            {{ $expanded ? __('Ver menos') : __('Ver más') }}
                            <flux:icon.chevron-down class="size-4 transition-transform {{ $expanded ? 'rotate-180' : '' }}" />
                        </span>
                    </flux:button>
                @endif
                <flux:button href="{{ route('calendar.index') }}" wire:navigate variant="outline" size="sm" icon="calendar-days">
                    {{ __('Ver calendario completo') }}
                </flux:button>
            </div>
        </div>

        @if ($alert)
            <flux:callout
                :icon="$alert['icon']"
                :color="$alert['tone']"
                :heading="$alert['title']"
                :text="$alert['message']"
                class="mb-4"
            />
        @endif

        @if (! $hasYear)
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50 px-4 py-5 text-sm text-zinc-500 dark:text-zinc-400">
                {{ __('Aún no hay un año lectivo activo configurado. Cuando se active un año lectivo verás aquí sus trimestres y fechas clave.') }}
            </div>
        @elseif (count($periods) === 0 && count($supletorioPeriods) === 0)
            <div class="rounded-xl border border-dashed border-zinc-200 dark:border-zinc-700 px-4 py-8 text-center">
                <flux:icon.calendar-date-range class="mx-auto size-8 text-zinc-300 dark:text-zinc-600 mb-2" />
                <p class="text-sm font-medium text-zinc-600 dark:text-zinc-300">{{ __('Este año lectivo aún no tiene trimestres configurados.') }}</p>
                @if ($this->canManage())
                    <div class="mt-3">
                        <flux:button href="{{ route('admin.settings.trimesters.index') }}" wire:navigate variant="primary" size="sm">
                            {{ __('Configurar periodos') }}
                        </flux:button>
                    </div>
                @endif
            </div>
        @else
            @if (count($periods) > 0)
                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    @foreach ($periods as $period)
                        <div
                            wire:key="summary-period-{{ $period['id'] }}"
                            class="rounded-xl border p-4 {{ $period['in_course'] ? 'border-blue-300 bg-blue-50/40 dark:border-blue-700 dark:bg-blue-950/20' : 'border-zinc-200 dark:border-zinc-700' }}"
                        >
                            <div class="flex items-center justify-between gap-2 mb-2">
                                <h3 class="font-semibold text-sm text-zinc-900 dark:text-zinc-100">{{ $period['name'] }}</h3>
                                <flux:badge :color="$period['phase_color']" size="sm">{{ $period['phase_label'] }}</flux:badge>
                            </div>

                            <p class="text-sm text-zinc-600 dark:text-zinc-300">
                                <span class="font-medium">{{ $period['start_label'] }}</span>
                                <span class="text-zinc-400"> – </span>
                                <span class="font-medium">{{ $period['end_label'] }}</span>
                            </p>

                            @if ($period['in_course'])
                                <div class="mt-3">
                                    <flux:progress
                                        :value="$period['progress']"
                                        :style="'--flux-progress-percentage: '.$period['progress'].'%'"
                                        color="green"
                                    />
                                    <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $period['progress'] }}% transcurrido</p>
                                </div>
                            @endif

                            @if ($period['milestone'])
                                <p class="mt-3 flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-300">
                                    <flux:icon.flag class="size-3.5 shrink-0 text-zinc-400" />
                                    <span>
                                        {{ $period['milestone']['label'] }} ({{ $period['milestone_date_label'] }})
                                        @if ($period['milestone']['days'] === 0)
                                            · {{ __('hoy') }}
                                        @elseif ($period['milestone']['days'] === 1)
                                            · {{ __('mañana') }}
                                        @else
                                            · {{ __('en :days días', ['days' => $period['milestone']['days']]) }}
                                        @endif
                                    </span>
                                </p>
                            @endif

                            @if ($expanded)
                                <dl class="mt-4 pt-3 border-t border-zinc-200/80 dark:border-zinc-700/80 space-y-2.5 text-xs">
                                    <div>
                                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Periodo de exámenes') }}</dt>
                                        <dd class="font-medium text-zinc-800 dark:text-zinc-100 mt-0.5">{{ $period['exam_label'] }}</dd>
                                    </div>
                                    <div>
                                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Ventana de calificaciones') }}</dt>
                                        <dd class="mt-1 flex flex-wrap items-center gap-2">
                                            <span class="font-medium text-zinc-800 dark:text-zinc-100">{{ $period['grading_label'] }}</span>
                                            <flux:badge :color="$period['grading_color']" size="xs">{{ $period['grading_state'] }}</flux:badge>
                                        </dd>
                                    </div>
                                </dl>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            @if (count($supletorioPeriods) > 0)
                <div class="mt-4 space-y-2">
                    @foreach ($supletorioPeriods as $period)
                        <div wire:key="summary-supletorio-{{ $period['id'] }}" class="rounded-xl border border-amber-200 bg-amber-50/50 dark:border-amber-900/60 dark:bg-amber-950/20 p-3 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-2 text-sm">
                                <flux:badge color="amber" size="sm">{{ __('Supletorio') }}</flux:badge>
                                <span class="font-medium text-zinc-900 dark:text-zinc-100">{{ $period['name'] }}</span>
                                <span class="text-xs text-zinc-600 dark:text-zinc-300">{{ $period['range_label'] }}</span>
                            </div>
                            <flux:badge :color="$period['phase_color']" size="xs">{{ $period['phase_label'] }}</flux:badge>
                            @if ($expanded)
                                <div class="w-full pt-2 mt-1 border-t border-amber-200/70 dark:border-amber-900/40 flex flex-wrap gap-x-6 gap-y-1 text-xs text-zinc-600 dark:text-zinc-300">
                                    <span>{{ __('Exámenes:') }} {{ $period['exam_label'] }}</span>
                                    <span>{{ __('Calificaciones:') }} {{ $period['grading_label'] }} ({{ $period['grading_state'] }})</span>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="mt-5 pt-4 border-t border-zinc-200 dark:border-zinc-700">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-xs font-semibold uppercase tracking-wide text-zinc-500 dark:text-zinc-400">{{ __('Próximos eventos') }}</h3>
                    <a href="{{ route('calendar.index') }}" wire:navigate class="text-xs font-medium text-blue-600 hover:text-blue-700 dark:text-blue-400 hover:underline">
                        {{ __('Ver todos') }}
                    </a>
                </div>
                @if (count($upcoming) > 0)
                    <ul class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                        @foreach ($upcoming as $item)
                            <li wire:key="upcoming-{{ $item['key'] }}" class="flex items-start gap-2.5 rounded-lg border border-zinc-100 dark:border-zinc-800 px-3 py-2">
                                <span class="mt-1.5 size-2 rounded-full shrink-0 {{ $item['dot_class'] }}"></span>
                                <div class="min-w-0 flex-1">
                                    <p class="text-xs font-medium text-zinc-900 dark:text-zinc-100 truncate">{{ $item['title'] }}</p>
                                    <p class="text-[11px] text-zinc-500 dark:text-zinc-400 truncate">
                                        {{ $item['category_label'] }}@if ($item['subtitle']) · {{ $item['subtitle'] }}@endif
                                    </p>
                                </div>
                                <span class="text-xs text-zinc-500 dark:text-zinc-400 whitespace-nowrap">{{ $item['date_label'] }}</span>
                            </li>
                        @endforeach
                    </ul>
                @else
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('No hay eventos próximos registrados en los próximos meses.') }}</p>
                @endif
            </div>
        @endif
    </flux:card>
</div>
