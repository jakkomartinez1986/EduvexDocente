<?php

declare(strict_types=1);

use App\Enums\CalendarEventCategory;
use App\Exports\CalendarEventsTemplateExport;
use App\Imports\CalendarEventsImport;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Services\Academic\CalendarEventService;
use App\Services\Academic\SchoolCalendarService;
use App\Support\ImportStorage;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Flux\Flux;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithFileUploads;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;

new #[Title('Calendario Escolar')] class extends Component {
    use WithFileUploads;

    public ?int $yearId = null;

    public string $viewMode = 'month';

    public string $month = '';

    public string $search = '';

    /** @var array<int, string> */
    public array $selectedCategories = [];

    public ?string $selectedDate = null;

    public bool $showDayModal = false;

    public bool $showEventModal = false;

    public ?int $editingEventId = null;

    public ?int $eventYearId = null;

    public string $title = '';

    public string $category = CalendarEventCategory::Academic->value;

    public string $start_date = '';

    public string $end_date = '';

    public ?int $trimester_id = null;

    public string $location = '';

    public string $description = '';

    public bool $is_non_working = false;

    public bool $showDeleteModal = false;

    public ?int $deletingEventId = null;

    public string $deletingEventTitle = '';

    public bool $showImportModal = false;

    public ?int $importYearId = null;

    public $file = null;

    public string $storedPath = '';

    public array $previewData = [];

    public int $totalRows = 0;

    public int $validRows = 0;

    public int $errorRows = 0;

    public bool $showPreview = false;

    public bool $importing = false;

    public string $importErrorMessage = '';

    public function mount(): void
    {
        $service = app(SchoolCalendarService::class);
        $this->yearId = $service->resolveYearId();
        $this->month = CarbonImmutable::now()->format('Y-m');
        $this->selectedCategories = array_keys(CalendarEventCategory::options());
    }

    protected function rules(): array
    {
        return [
            'eventYearId' => ['required', 'integer', Rule::exists('scolar_years', 'id')->whereNull('deleted_at')],
            'title' => ['required', 'string', 'max:150'],
            'category' => ['required', Rule::enum(CalendarEventCategory::class)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'trimester_id' => [
                'nullable',
                'integer',
                Rule::exists('academic_periods', 'id')->where('year_id', $this->eventYearId),
            ],
            'location' => ['nullable', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:2000'],
            'is_non_working' => ['boolean'],
        ];
    }

    protected function messages(): array
    {
        return [
            'title.required' => 'El título del evento es obligatorio.',
            'title.max' => 'El título no puede superar los 150 caracteres.',
            'start_date.required' => 'La fecha de inicio es obligatoria.',
            'end_date.required' => 'La fecha de fin es obligatoria.',
            'end_date.after_or_equal' => 'La fecha de fin debe ser igual o posterior a la fecha de inicio.',
            'trimester_id.exists' => 'El trimestre seleccionado no pertenece al año lectivo elegido.',
        ];
    }

    public function canManage(): bool
    {
        return (bool) auth()->user()?->hasRole(['SUPER-ADMIN', 'ADMIN']);
    }

    private function authorizeManage(): void
    {
        abort_unless($this->canManage(), 403);
    }

    #[Computed]
    public function years(): Collection
    {
        return ScolarYear::query()
            ->orderByDesc('start_date')
            ->orderByDesc('id')
            ->get(['id', 'year_name', 'start_date', 'end_date', 'status']);
    }

    #[Computed]
    public function formTrimesters(): Collection
    {
        if ($this->eventYearId === null) {
            return collect();
        }

        return AcademicPeriod::query()
            ->where('year_id', $this->eventYearId)
            ->orderBy('is_supletorio')
            ->orderBy('start_date')
            ->get(['id', 'trimester_name', 'is_supletorio']);
    }

    #[Computed]
    public function categoryOptions(): array
    {
        return CalendarEventCategory::options();
    }

    #[Computed]
    public function calendarData(): array
    {
        $monthDate = $this->parseMonthValue($this->month) ?? CarbonImmutable::now();
        $monthStart = $monthDate->startOfMonth();
        $monthEnd = $monthDate->endOfMonth();
        $gridStart = $monthStart->startOfWeek(CarbonInterface::MONDAY);
        $gridEnd = $monthEnd->endOfWeek(CarbonInterface::SUNDAY);

        $service = app(SchoolCalendarService::class);
        $categories = array_values(array_filter(
            $this->selectedCategories,
            fn ($value): bool => is_string($value) && CalendarEventCategory::tryFrom($value) !== null,
        ));
        $search = trim($this->search) !== '' ? trim($this->search) : null;

        $items = collect();
        $itemsByDate = [];
        $holidays = [];

        if ($this->yearId !== null) {
            $items = $service->itemsForRange($this->yearId, $gridStart, $gridEnd, $categories, $search);
            $itemsByDate = $service->groupByDate($items, $gridStart, $gridEnd);
            $holidays = $service->holidaysByDate($this->yearId, $gridStart, $gridEnd);
        }

        $todayStr = CarbonImmutable::now()->toDateString();
        $weeks = [];
        $cursor = $gridStart;

        while ($cursor->lte($gridEnd)) {
            $week = [];

            for ($i = 0; $i < 7; $i++) {
                $dateStr = $cursor->toDateString();
                $week[] = [
                    'date' => $dateStr,
                    'day' => $cursor->day,
                    'in_month' => $cursor->month === $monthStart->month && $cursor->year === $monthStart->year,
                    'is_weekend' => $cursor->dayOfWeekIso >= 6,
                    'is_today' => $dateStr === $todayStr,
                    'is_selected' => $this->selectedDate === $dateStr,
                    'is_holiday' => isset($holidays[$dateStr]),
                    'holiday_activity' => $holidays[$dateStr]['activity'] ?? null,
                    'items' => array_values($itemsByDate[$dateStr] ?? []),
                ];
                $cursor = $cursor->addDay();
            }

            $weeks[] = $week;
        }

        $monthStartStr = $monthStart->toDateString();
        $monthEndStr = $monthEnd->toDateString();

        $agenda = $items
            ->filter(fn (array $item): bool => $item['end_date'] >= $monthStartStr && $item['start_date'] <= $monthEndStr)
            ->groupBy(fn (array $item): string => $item['start_date'] > $monthStartStr ? $item['start_date'] : $monthStartStr)
            ->map(fn (Collection $dayItems, string $date): array => [
                'date' => $date,
                'label' => ucfirst(CarbonImmutable::parse($date)->locale('es')->translatedFormat('l j \d\e F')),
                'items' => $dayItems->values()->all(),
            ])
            ->values()
            ->all();

        $selectedDate = $this->selectedDate;
        $selectedDayItems = $selectedDate !== null ? ($itemsByDate[$selectedDate] ?? null) : null;

        if ($selectedDate !== null && $selectedDayItems === null && $this->yearId !== null) {
            $parsedSelected = $this->parseIsoDateValue($selectedDate);

            if ($parsedSelected !== null) {
                $dayItems = $service->itemsForRange($this->yearId, $parsedSelected, $parsedSelected, $categories, $search);
                $selectedDayItems = array_values($dayItems->all());
            } else {
                $selectedDayItems = [];
            }
        }

        $selectedDayLabel = null;
        if ($selectedDate !== null) {
            $parsedSelected = $this->parseIsoDateValue($selectedDate);
            if ($parsedSelected !== null) {
                $selectedDayLabel = ucfirst($parsedSelected->locale('es')->translatedFormat('l j \d\e F \d\e Y'));
            }
        }

        return [
            'monthLabel' => ucfirst($monthDate->locale('es')->translatedFormat('F Y')),
            'weeks' => $weeks,
            'agenda' => $agenda,
            'selectedDayItems' => array_values($selectedDayItems ?? []),
            'selectedDayLabel' => $selectedDayLabel,
            'selectedDayIsHoliday' => $selectedDate !== null && isset($holidays[$selectedDate]),
            'selectedDayHolidayActivity' => $selectedDate !== null ? ($holidays[$selectedDate]['activity'] ?? null) : null,
        ];
    }

    public function previousMonth(): void
    {
        $current = $this->parseMonthValue($this->month) ?? CarbonImmutable::now();
        $this->month = $current->subMonthNoOverflow()->startOfMonth()->format('Y-m');
    }

    public function nextMonth(): void
    {
        $current = $this->parseMonthValue($this->month) ?? CarbonImmutable::now();
        $this->month = $current->addMonthNoOverflow()->startOfMonth()->format('Y-m');
    }

    public function goToToday(): void
    {
        $today = CarbonImmutable::now();
        $this->month = $today->format('Y-m');

        if ($this->yearId === null) {
            $this->yearId = app(SchoolCalendarService::class)->resolveYearId();
        }
    }

    public function setViewMode(string $mode): void
    {
        if (in_array($mode, ['month', 'agenda'], true)) {
            $this->viewMode = $mode;
        }
    }

    public function toggleCategory(string $category): void
    {
        if (CalendarEventCategory::tryFrom($category) === null) {
            return;
        }

        if (in_array($category, $this->selectedCategories, true)) {
            $this->selectedCategories = array_values(array_diff($this->selectedCategories, [$category]));
        } else {
            $this->selectedCategories[] = $category;
        }
    }

    public function selectAllCategories(): void
    {
        $this->selectedCategories = array_keys(CalendarEventCategory::options());
    }

    public function clearCategories(): void
    {
        $this->selectedCategories = [];
    }

    public function openDay(string $date): void
    {
        $parsed = $this->parseIsoDateValue($date);

        if ($parsed === null) {
            return;
        }

        $this->selectedDate = $date;
        $this->showDayModal = true;
    }

    public function openCreateEventModal(?string $date = null): void
    {
        $this->authorizeManage();

        $this->resetValidation();
        $this->reset([
            'editingEventId',
            'title',
            'location',
            'description',
            'trimester_id',
        ]);
        $this->category = CalendarEventCategory::Academic->value;
        $this->is_non_working = false;
        $this->eventYearId = $this->yearId;

        $parsed = $date !== null ? $this->parseIsoDateValue($date) : null;

        if ($parsed === null) {
            $monthDate = $this->parseMonthValue($this->month) ?? CarbonImmutable::now();
            $today = CarbonImmutable::now();
            $default = $today->format('Y-m') === $monthDate->format('Y-m')
                ? $today
                : $monthDate->startOfMonth();
            $parsed = $default;
        }

        $this->start_date = $parsed->toDateString();
        $this->end_date = $parsed->toDateString();

        if ($this->eventYearId !== null) {
            $this->trimester_id = app(CalendarEventService::class)
                ->findTrimesterForDate((int) $this->eventYearId, $this->start_date)?->id;
        }

        $this->showDayModal = false;
        $this->showEventModal = true;
    }

    public function openEditEventModal(int $eventId): void
    {
        $this->authorizeManage();

        $event = CalendarEvent::query()->findOrFail($eventId);

        $this->resetValidation();
        $this->editingEventId = (int) $event->id;
        $this->eventYearId = (int) $event->year_id;
        $this->title = $event->title;
        $this->category = $event->category instanceof CalendarEventCategory
            ? $event->category->value
            : (string) $event->category;
        $this->start_date = $event->start_date->toDateString();
        $this->end_date = $event->end_date->toDateString();
        $this->trimester_id = $event->trimester_id !== null ? (int) $event->trimester_id : null;
        $this->location = $event->location ?? '';
        $this->description = $event->description ?? '';
        $this->is_non_working = (bool) $event->is_non_working;

        $this->showDayModal = false;
        $this->showEventModal = true;
    }

    public function updatedCategory($value): void
    {
        $this->is_non_working = ($value === CalendarEventCategory::PublicHoliday->value);
    }

    public function updatedStartDate($value): void
    {
        if (! is_string($value) || $value === '') {
            return;
        }

        if ($this->end_date === '' || $this->end_date < $value) {
            $this->end_date = $value;
        }

        if ($this->eventYearId !== null) {
            $this->trimester_id = app(CalendarEventService::class)
                ->findTrimesterForDate((int) $this->eventYearId, $value)?->id;
        }
    }

    public function updatedEventYearId($value): void
    {
        $this->eventYearId = ($value === null || $value === '') ? null : (int) $value;
        $this->trimester_id = null;

        if ($this->eventYearId !== null && $this->start_date !== '') {
            $this->trimester_id = app(CalendarEventService::class)
                ->findTrimesterForDate((int) $this->eventYearId, $this->start_date)?->id;
        }
    }

    public function updatedTrimesterId($value): void
    {
        $this->trimester_id = ($value === null || $value === '') ? null : (int) $value;
    }

    public function saveEvent(): void
    {
        $this->persistEvent(false);
    }

    public function saveEventAndCreateAnother(): void
    {
        $this->persistEvent(true);
    }

    private function persistEvent(bool $createAnother): void
    {
        $this->authorizeManage();

        $validated = $this->validate();

        $payload = [
            'year_id' => (int) $validated['eventYearId'],
            'trimester_id' => $validated['trimester_id'] !== null ? (int) $validated['trimester_id'] : null,
            'title' => trim($validated['title']),
            'category' => $validated['category'],
            'start_date' => $validated['start_date'],
            'end_date' => $validated['end_date'],
            'description' => trim((string) ($validated['description'] ?? '')) !== '' ? trim((string) $validated['description']) : null,
            'location' => trim((string) ($validated['location'] ?? '')) !== '' ? trim((string) $validated['location']) : null,
            'is_non_working' => (bool) $validated['is_non_working'],
        ];

        $service = app(CalendarEventService::class);

        if ($this->editingEventId !== null) {
            $event = CalendarEvent::query()->findOrFail($this->editingEventId);
            $service->update($event, $payload);
            Flux::toast(variant: 'success', text: 'Evento actualizado correctamente.');
        } else {
            $service->create($payload);
            Flux::toast(variant: 'success', text: 'Evento creado correctamente.');
        }

        $this->showDayModal = false;
        $this->resetValidation();

        if ($createAnother) {
            $this->editingEventId = null;
            $this->title = '';
            $this->location = '';
            $this->description = '';
            $this->showEventModal = true;

            return;
        }

        $this->showEventModal = false;
        $this->editingEventId = null;
    }

    public function confirmDeleteEvent(int $eventId): void
    {
        $this->authorizeManage();

        $event = CalendarEvent::query()->findOrFail($eventId);
        $this->deletingEventId = (int) $event->id;
        $this->deletingEventTitle = $event->title;
        $this->showDayModal = false;
        $this->showDeleteModal = true;
    }

    public function deleteEvent(): void
    {
        $this->authorizeManage();

        if ($this->deletingEventId !== null) {
            $event = CalendarEvent::query()->find($this->deletingEventId);

            if ($event !== null) {
                app(CalendarEventService::class)->delete($event);
                Flux::toast(variant: 'success', text: 'Evento eliminado correctamente.');
            }
        }

        $this->showDeleteModal = false;
        $this->deletingEventId = null;
        $this->deletingEventTitle = '';
    }

    public function openImportModal(): void
    {
        $this->authorizeManage();

        $this->cleanupStoredFile();
        $this->resetImportState();
        $this->importYearId = $this->yearId ?? app(SchoolCalendarService::class)->resolveYearId();
        $this->showImportModal = true;
    }

    public function closeImportModal(): void
    {
        $this->cleanupStoredFile();
        $this->resetImportState();
        $this->file = null;
        $this->showImportModal = false;
    }

    public function updatedImportYearId($value): void
    {
        $this->importYearId = ($value === null || $value === '') ? null : (int) $value;

        if ($this->file !== null && ! $this->importing) {
            $this->previewImport();
        }
    }

    public function updatedFile(): void
    {
        $this->authorizeManage();

        $this->importErrorMessage = '';

        if ($this->file === null) {
            return;
        }

        $this->cleanupStoredFile();
        $this->resetImportState();

        try {
            $this->validateOnly('file', [
                'file' => ['required', 'file', 'mimes:xlsx,xls,csv', 'max:10240'],
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->file = null;
            throw $e;
        }

        $this->previewImport();
    }

    public function previewImport(): void
    {
        $this->authorizeManage();

        $this->importErrorMessage = '';

        if ($this->file === null && $this->storedPath === '') {
            return;
        }

        $targetYearId = $this->importYearId ?? $this->yearId;

        if ($targetYearId === null || ! ScolarYear::query()->whereKey($targetYearId)->exists()) {
            $this->importErrorMessage = 'Selecciona un año lectivo válido antes de importar.';
            return;
        }

        try {
            if ($this->file !== null) {
                $this->cleanupStoredFile();
                $this->storedPath = ImportStorage::store($this->file);
            }

            $import = new CalendarEventsImport(previewOnly: true, yearId: (int) $targetYearId);
            ImportStorage::withLocalCopy(
                $this->storedPath,
                fn (string $localPath) => Excel::import($import, $localPath),
            );

            $this->previewData = $import->getRows();
            $this->totalRows = $import->getTotalRows();
            $this->validRows = $import->getValidRows();
            $this->errorRows = $import->getErrorRows();
            $this->showPreview = true;
        } catch (\Throwable $e) {
            Log::error('Fallo al previsualizar importación de eventos.', [
                'year_id' => $targetYearId,
                'exception' => $e,
            ]);
            $this->showPreview = false;
            $this->previewData = [];
            $this->importErrorMessage = 'No se pudo leer el archivo Excel. Verifica que uses la plantilla oficial. ('.$e->getMessage().')';
        }
    }

    public function confirmEventImport(): void
    {
        $this->authorizeManage();

        if ($this->importing) {
            return;
        }

        $targetYearId = $this->importYearId ?? $this->yearId;

        if ($targetYearId === null || $this->storedPath === '') {
            $this->importErrorMessage = 'No hay un archivo preparado para importar.';
            return;
        }

        $this->importing = true;
        $this->importErrorMessage = '';

        try {
            $import = new CalendarEventsImport(previewOnly: false, yearId: (int) $targetYearId);
            ImportStorage::withLocalCopy(
                $this->storedPath,
                fn (string $localPath) => Excel::import($import, $localPath),
            );

            $created = $import->getCreatedRows();
            $updated = $import->getUpdatedRows();
            $errors = $import->getErrorRows();

            $this->closeImportModal();

            Flux::toast(
                variant: $errors > 0 ? 'warning' : 'success',
                text: "Importación completada: {$created} eventos creados, {$updated} actualizados, {$errors} filas con errores.",
            );
        } catch (\Throwable $e) {
            Log::error('Fallo al confirmar importación de eventos.', [
                'year_id' => $targetYearId,
                'exception' => $e,
            ]);
            $this->importErrorMessage = 'Error al importar eventos: '.$e->getMessage();
        } finally {
            $this->importing = false;
        }
    }

    public function cancelEventImport(): void
    {
        $this->authorizeManage();

        $this->cleanupStoredFile();
        $this->resetImportState();
        $this->file = null;
    }

    public function downloadEventsTemplate(): \Symfony\Component\HttpFoundation\StreamedResponse
    {
        $this->authorizeManage();

        $fileName = 'plantilla_eventos_'.now()->format('Y-m-d').'.xlsx';
        $contents = Excel::raw(new CalendarEventsTemplateExport, ExcelWriter::XLSX);

        return response()->streamDownload(function () use ($contents): void {
            echo $contents;
        }, $fileName, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        ]);
    }

    private function parseMonthValue(string $value): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m', $value);

            return $parsed instanceof CarbonImmutable && $parsed->format('Y-m') === $value ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function parseIsoDateValue(string $value): ?CarbonImmutable
    {
        try {
            $parsed = CarbonImmutable::createFromFormat('!Y-m-d', $value);

            return $parsed instanceof CarbonImmutable && $parsed->format('Y-m-d') === $value ? $parsed : null;
        } catch (\Throwable) {
            return null;
        }
    }

    private function cleanupStoredFile(): void
    {
        if ($this->storedPath !== '') {
            ImportStorage::delete($this->storedPath);
        }
        $this->storedPath = '';
    }

    private function resetImportState(): void
    {
        $this->previewData = [];
        $this->totalRows = 0;
        $this->validRows = 0;
        $this->errorRows = 0;
        $this->showPreview = false;
        $this->importing = false;
        $this->importErrorMessage = '';
        $this->resetValidation();
    }
}; ?>

<div class="space-y-5">
    @php
        $data = $this->calendarData;
        $canManage = $this->canManage();
        $weekDayNames = ['Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom'];
    @endphp

    <div class="flex flex-wrap items-start justify-between gap-3">
        <div>
            <flux:heading size="xl">Calendario Escolar</flux:heading>
            <flux:text variant="subtle" class="mt-1">
                Vista unificada de eventos, trimestres, exámenes y días no laborables.
            </flux:text>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if ($canManage)
                <flux:button icon="arrow-down-tray" variant="outline" wire:click="downloadEventsTemplate">
                    Plantilla
                </flux:button>
                <flux:button icon="arrow-up-tray" variant="outline" wire:click="openImportModal">
                    Importar
                </flux:button>
                <flux:button icon="plus" variant="primary" wire:click="openCreateEventModal()">
                    Nuevo evento
                </flux:button>
            @endif
        </div>
    </div>

    @if ($this->years->isEmpty())
        <flux:card>
            <div class="py-10 text-center space-y-3">
                <flux:icon.calendar-days class="size-10 mx-auto text-zinc-400" />
                <flux:heading size="lg">Aún no hay años lectivos configurados</flux:heading>
                <flux:text variant="subtle">
                    Cuando se configure un año lectivo y sus periodos podrás consultar el calendario escolar aquí.
                </flux:text>
                @if ($canManage)
                    <div class="pt-2">
                        <flux:button variant="primary" :href="route('admin.settings.years.index')">
                            Configurar años lectivos
                        </flux:button>
                    </div>
                @endif
            </div>
        </flux:card>
    @else
        <flux:card class="space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div class="flex flex-wrap items-center gap-2">
                    <flux:button size="sm" icon="chevron-left" square wire:click="previousMonth" aria-label="Mes anterior" />
                    <flux:button size="sm" wire:click="goToToday">Hoy</flux:button>
                    <flux:button size="sm" icon="chevron-right" square wire:click="nextMonth" aria-label="Mes siguiente" />
                    <span class="ml-2 text-lg font-semibold text-zinc-900 dark:text-white">{{ $data['monthLabel'] }}</span>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <div class="flex items-center rounded-lg border border-zinc-200 dark:border-zinc-700 p-0.5">
                        <button type="button"
                                wire:click="setViewMode('month')"
                                class="rounded-md px-3 py-1 text-xs font-medium {{ $viewMode === 'month' ? 'bg-blue-600 text-white' : 'text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800' }}">
                            Mes
                        </button>
                        <button type="button"
                                wire:click="setViewMode('agenda')"
                                class="rounded-md px-3 py-1 text-xs font-medium {{ $viewMode === 'agenda' ? 'bg-blue-600 text-white' : 'text-zinc-600 dark:text-zinc-300 hover:bg-zinc-100 dark:hover:bg-zinc-800' }}">
                            Agenda
                        </button>
                    </div>

                    <flux:select wire:model.live="yearId" size="sm" class="w-40" aria-label="Año lectivo">
                        @foreach ($this->years as $yearOption)
                            <flux:select.option value="{{ $yearOption->id }}">{{ $yearOption->year_name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-center">
                <div class="md:col-span-4 relative">
                    <flux:input wire:model.live.debounce.300ms="search" placeholder="Buscar evento, lugar..." icon="magnifying-glass" size="sm" clearable />
                </div>
                <div class="md:col-span-8 flex flex-wrap items-center justify-end gap-2">
                    <button type="button" wire:click="selectAllCategories" class="text-xs text-blue-600 dark:text-blue-400 hover:underline px-1">
                        Todas
                    </button>
                    <button type="button" wire:click="clearCategories" class="text-xs text-zinc-500 dark:text-zinc-400 hover:underline px-1">
                        Ninguna
                    </button>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                @foreach ($this->categoryOptions as $value => $label)
                    @php
                        $catEnum = App\Enums\CalendarEventCategory::from($value);
                        $isSelected = in_array($value, $selectedCategories, true);
                    @endphp
                    <button type="button"
                            wire:click="toggleCategory('{{ $value }}')"
                            aria-pressed="{{ $isSelected ? 'true' : 'false' }}"
                            class="inline-flex items-center gap-1.5 rounded-full border px-2.5 py-1 text-xs font-medium transition {{ $isSelected ? $catEnum->chipClasses() : 'border-zinc-200 bg-white text-zinc-400 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-500' }}">
                        <span class="size-2 rounded-full {{ $isSelected ? $catEnum->dotClass() : 'bg-zinc-300 dark:bg-zinc-600' }}"></span>
                        {{ $label }}
                    </button>
                @endforeach
            </div>

            @if (count($selectedCategories) === 0)
                <div class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center space-y-3">
                    <flux:text variant="subtle">No hay categorías seleccionadas. Activa al menos una para ver eventos.</flux:text>
                    <div>
                        <flux:button size="sm" wire:click="selectAllCategories">Mostrar todas</flux:button>
                    </div>
                </div>
            @elseif ($viewMode === 'month')
                <div class="overflow-x-auto">
                    <div class="min-w-[760px]">
                        <div class="grid grid-cols-7 gap-1 mb-1">
                            @foreach ($weekDayNames as $index => $weekDay)
                                <div class="px-2 py-1.5 text-xs font-semibold uppercase tracking-wide {{ $index >= 5 ? 'text-zinc-400' : 'text-zinc-500 dark:text-zinc-400' }}">
                                    {{ $weekDay }}
                                </div>
                            @endforeach
                        </div>

                        <div class="grid grid-cols-7 gap-1">
                            @foreach ($data['weeks'] as $week)
                                @foreach ($week as $day)
                                    @php
                                        $cellClasses = 'min-h-[112px] rounded-lg border p-1.5 flex flex-col gap-1 transition cursor-pointer';
                                        if (! $day['in_month']) {
                                            $cellClasses .= ' bg-zinc-50/60 text-zinc-400 border-zinc-100 dark:bg-zinc-900/40 dark:border-zinc-800/60';
                                        } elseif ($day['is_weekend']) {
                                            $cellClasses .= ' bg-zinc-50 dark:bg-zinc-900/50 border-zinc-200 dark:border-zinc-800';
                                        } else {
                                            $cellClasses .= ' bg-white dark:bg-zinc-900 border-zinc-200 dark:border-zinc-700 hover:border-blue-300';
                                        }
                                        if ($day['is_holiday']) {
                                            $cellClasses .= ' !bg-rose-50/80 dark:!bg-rose-950/30 !border-rose-200 dark:!border-rose-900';
                                        }
                                        if ($day['is_selected']) {
                                            $cellClasses .= ' ring-2 ring-blue-500';
                                        }
                                    @endphp
                                    <div wire:key="day-{{ $day['date'] }}"
                                         wire:click="openDay('{{ $day['date'] }}')"
                                         data-date="{{ $day['date'] }}"
                                         class="{{ $cellClasses }}">
                                        <div class="flex items-center justify-between">
                                            <span class="inline-flex size-6 items-center justify-center rounded-full text-xs font-semibold {{ $day['is_today'] ? 'bg-blue-600 text-white' : ($day['in_month'] ? 'text-zinc-800 dark:text-zinc-100' : 'text-zinc-400') }}">
                                                {{ $day['day'] }}
                                            </span>
                                            @if ($day['is_holiday'])
                                                <span class="text-[9px] font-semibold uppercase text-rose-600 dark:text-rose-300">No lab.</span>
                                            @endif
                                        </div>

                                        @foreach (array_slice($day['items'], 0, 3) as $item)
                                            <div wire:key="chip-{{ $day['date'] }}-{{ $item['key'] }}"
                                                 title="{{ $item['full_title'] }}"
                                                 class="flex items-center gap-1 truncate rounded border px-1 py-0.5 text-[10px] font-medium {{ $item['chip_classes'] }}">
                                                <span class="size-1.5 shrink-0 rounded-full {{ $item['dot_class'] }}"></span>
                                                <span class="truncate">{{ $item['title'] }}</span>
                                            </div>
                                        @endforeach

                                        @if (count($day['items']) > 3)
                                            <span class="px-1 text-[10px] font-semibold text-blue-600 dark:text-blue-400">
                                                +{{ count($day['items']) - 3 }} más
                                            </span>
                                        @endif
                                    </div>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                </div>
            @else
                <div class="space-y-3">
                    @if (empty($data['agenda']))
                        <div class="rounded-xl border border-dashed border-zinc-300 dark:border-zinc-700 p-8 text-center">
                            <flux:text variant="subtle">No hay eventos ni hitos en este mes con los filtros actuales.</flux:text>
                        </div>
                    @else
                        @foreach ($data['agenda'] as $group)
                            <div wire:key="agenda-{{ $group['date'] }}" class="rounded-xl border border-zinc-200 dark:border-zinc-700 overflow-hidden">
                                <button type="button"
                                        wire:click="openDay('{{ $group['date'] }}')"
                                        class="w-full flex items-center justify-between bg-zinc-50 dark:bg-zinc-800/60 px-4 py-2 text-left">
                                    <span class="text-sm font-semibold text-zinc-800 dark:text-zinc-100">{{ $group['label'] }}</span>
                                    <span class="text-xs text-zinc-500">{{ count($group['items']) }} ítem(s)</span>
                                </button>
                                <div class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach ($group['items'] as $item)
                                        <div wire:key="agenda-item-{{ $group['date'] }}-{{ $item['key'] }}" class="flex flex-wrap items-start justify-between gap-2 px-4 py-2.5">
                                            <div class="space-y-0.5">
                                                <div class="flex items-center gap-2">
                                                    <span class="size-2 rounded-full {{ $item['dot_class'] }}"></span>
                                                    <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $item['full_title'] }}</span>
                                                </div>
                                                @if ($item['is_multiday'])
                                                    <p class="text-xs text-zinc-500">
                                                        {{ Carbon\CarbonImmutable::parse($item['start_date'])->format('d/m/Y') }} — {{ Carbon\CarbonImmutable::parse($item['end_date'])->format('d/m/Y') }}
                                                    </p>
                                                @endif
                                                @if ($item['location'])
                                                    <p class="text-xs text-zinc-500">{{ $item['location'] }}</p>
                                                @endif
                                            </div>
                                            <div class="flex items-center gap-2">
                                                @if ($item['is_non_working'])
                                                    <span class="inline-flex rounded-full bg-rose-50 px-2 py-0.5 text-[10px] font-semibold text-rose-700 dark:bg-rose-950/50 dark:text-rose-200">No laborable</span>
                                                @endif
                                                <span class="inline-flex rounded-full border px-2 py-0.5 text-[10px] font-medium {{ $item['chip_classes'] }}">
                                                    {{ $item['category_label'] }}
                                                </span>
                                            </div>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endforeach
                    @endif
                </div>
            @endif

            <div class="flex flex-wrap items-center gap-4 pt-2 text-xs text-zinc-500 dark:text-zinc-400 border-t border-zinc-100 dark:border-zinc-800">
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2.5 rounded-sm bg-rose-100 border border-rose-200 dark:bg-rose-950"></span>
                    Día no laborable
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <span class="size-2.5 rounded-sm bg-zinc-100 border border-zinc-200 dark:bg-zinc-800"></span>
                    Fin de semana
                </span>
                <span>Haz clic en cualquier día para ver el detalle completo.</span>
            </div>
        </flux:card>
    @endif

    <flux:modal wire:model.live="showDayModal" class="max-w-2xl">
        <div class="space-y-4">
            <div>
                <flux:heading size="lg">{{ $data['selectedDayLabel'] ?? 'Detalle del día' }}</flux:heading>
                @if ($selectedDate)
                    <flux:text variant="subtle">{{ Carbon\CarbonImmutable::parse($selectedDate)->format('d/m/Y') }}</flux:text>
                @endif
            </div>

            @if ($data['selectedDayIsHoliday'])
                <div class="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-xs text-rose-800 dark:border-rose-900 dark:bg-rose-950/40 dark:text-rose-200">
                    <strong>No laborable en calendario escolar.</strong>
                    @if ($data['selectedDayHolidayActivity'])
                        {{ $data['selectedDayHolidayActivity'] }}
                    @endif
                    Este día está marcado como feriado o no laborable (afecta asistencia y notas).
                </div>
            @endif

            @if (empty($data['selectedDayItems']))
                <flux:text variant="subtle">No hay eventos ni hitos registrados para este día.</flux:text>
            @else
                <div class="space-y-3 max-h-[55vh] overflow-y-auto pr-1">
                    @foreach ($data['selectedDayItems'] as $item)
                        <div wire:key="day-modal-{{ $item['key'] }}" class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-3 space-y-2">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <div>
                                    <p class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $item['full_title'] }}</p>
                                    @if ($item['is_multiday'])
                                        <p class="text-xs text-zinc-500">
                                            Del {{ Carbon\CarbonImmutable::parse($item['start_date'])->format('d/m/Y') }}
                                            al {{ Carbon\CarbonImmutable::parse($item['end_date'])->format('d/m/Y') }}
                                        </p>
                                    @endif
                                </div>
                                <span class="inline-flex rounded-full border px-2 py-0.5 text-[11px] font-medium {{ $item['chip_classes'] }}">
                                    {{ $item['category_label'] }}
                                </span>
                            </div>

                            @if ($item['trimester_name'] || $item['subtitle'])
                                <p class="text-xs text-zinc-500">{{ $item['trimester_name'] ?? $item['subtitle'] }}</p>
                            @endif
                            @if ($item['location'])
                                <p class="flex items-center gap-1.5 text-xs text-zinc-600 dark:text-zinc-300">
                                    <flux:icon.map-pin class="size-3.5" />
                                    {{ $item['location'] }}
                                </p>
                            @endif
                            @if ($item['description'])
                                <p class="text-xs text-zinc-600 dark:text-zinc-300">{{ $item['description'] }}</p>
                            @endif
                            @if ($item['is_non_working'])
                                <span class="inline-flex rounded-full bg-rose-100 px-2 py-0.5 text-[11px] font-medium text-rose-700 dark:bg-rose-950 dark:text-rose-200">
                                    Día no laborable
                                </span>
                            @endif

                            @if ($item['is_derived'])
                                <div class="flex items-center justify-between pt-1 border-t border-zinc-100 dark:border-zinc-800 text-xs text-zinc-500">
                                    <span>Hito definido por configuración del trimestre</span>
                                    @if ($canManage)
                                        <a href="{{ route('admin.settings.trimesters.index') }}" wire:navigate class="text-blue-600 dark:text-blue-400 hover:underline">
                                            Editar trimestre
                                        </a>
                                    @endif
                                </div>
                            @elseif ($canManage)
                                <div class="flex items-center justify-end gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                                    <flux:button size="xs" icon="pencil" wire:click="openEditEventModal({{ $item['id'] }})">
                                        Editar
                                    </flux:button>
                                    <flux:button size="xs" variant="danger" icon="trash" wire:click="confirmDeleteEvent({{ $item['id'] }})">
                                        Eliminar
                                    </flux:button>
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                @if ($canManage)
                    <flux:button icon="plus" wire:click="openCreateEventModal('{{ $selectedDate }}')">
                        Nuevo evento en esta fecha
                    </flux:button>
                @else
                    <span></span>
                @endif
                <flux:button wire:click="$set('showDayModal', false)">Cerrar</flux:button>
            </div>
        </div>
    </flux:modal>

    @if ($canManage)
        <flux:modal wire:model.live="showEventModal" class="max-w-2xl">
            <form wire:submit="saveEvent" class="space-y-4">
                <div>
                    <flux:heading size="lg">{{ $editingEventId ? 'Editar evento' : 'Nuevo evento' }}</flux:heading>
                    <flux:text variant="subtle" class="mt-1">
                        Los hitos de inicio/fin de clases y ventanas de calificaciones se gestionan desde los periodos académicos.
                    </flux:text>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <flux:field>
                        <flux:label>Año lectivo *</flux:label>
                        <flux:select wire:model.live="eventYearId">
                            @foreach ($this->years as $yearOption)
                                <flux:select.option value="{{ $yearOption->id }}">{{ $yearOption->year_name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="eventYearId" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Categoría *</flux:label>
                        <flux:select wire:model.live="category">
                            @foreach ($this->categoryOptions as $value => $label)
                                <flux:select.option value="{{ $value }}">{{ $label }}</flux:select.option>
                            @endforeach
                        </flux:select>
                        <flux:error name="category" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label>Título del evento *</flux:label>
                    <flux:input wire:model="title" placeholder="Ej.: Semana de evaluaciones, Feriado nacional..." maxlength="150" />
                    <flux:error name="title" />
                </flux:field>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <flux:field>
                        <flux:label>Fecha de inicio *</flux:label>
                        <flux:input type="date" wire:model.live="start_date" />
                        <flux:error name="start_date" />
                    </flux:field>

                    <flux:field>
                        <flux:label>Fecha de fin *</flux:label>
                        <flux:input type="date" wire:model.live="end_date" />
                        <flux:error name="end_date" />
                    </flux:field>
                </div>

                <flux:field>
                    <flux:label>Trimestre asociado</flux:label>
                    <flux:select wire:model.live="trimester_id" placeholder="Automático según la fecha de inicio">
                        <flux:select.option value="">Sin asignar / automático</flux:select.option>
                        @foreach ($this->formTrimesters as $trimester)
                            <flux:select.option value="{{ $trimester->id }}">
                                {{ $trimester->trimester_name }}{{ $trimester->is_supletorio ? ' (Supletorio)' : '' }}
                            </flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:error name="trimester_id" />
                </flux:field>

                <flux:field>
                    <flux:label>Lugar (opcional)</flux:label>
                    <flux:input wire:model="location" placeholder="Ej.: Aulas, Cancha principal" maxlength="120" />
                    <flux:error name="location" />
                </flux:field>

                <flux:field>
                    <flux:label>Descripción (opcional)</flux:label>
                    <flux:textarea wire:model="description" rows="3" />
                    <flux:error name="description" />
                </flux:field>

                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-3 space-y-2">
                    <div class="flex items-center justify-between gap-3">
                        <flux:label class="font-medium">Día no laborable</flux:label>
                        <flux:switch wire:model.live="is_non_working" aria-label="Marcar como día no laborable" />
                    </div>
                    <p class="text-xs text-zinc-500 dark:text-zinc-400">
                        Si se activa, los días de <strong>lunes a viernes</strong> dentro del rango se marcarán como feriado en el calendario escolar,
                        por lo que <strong>bloquearán la asistencia y el registro de notas</strong>. Los sábados y domingos no se modifican.
                    </p>
                </div>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-2">
                    <flux:button wire:click="$set('showEventModal', false)">Cancelar</flux:button>
                    <flux:button type="button" variant="outline" wire:click="saveEventAndCreateAnother">
                        Guardar y crear otro
                    </flux:button>
                    <flux:button type="submit" variant="primary" wire:loading.attr="disabled" wire:target="saveEvent">
                        Guardar
                    </flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal wire:model.live="showDeleteModal" class="max-w-md">
            <div class="space-y-4">
                <flux:heading size="lg">Eliminar evento</flux:heading>
                <flux:text>
                    ¿Estás seguro de eliminar <strong>{{ $deletingEventTitle }}</strong>?
                    Si tenía activado «Día no laborable», los días sincronizados se revisarán automáticamente.
                </flux:text>
                <div class="flex justify-end gap-2">
                    <flux:button wire:click="$set('showDeleteModal', false)">Cancelar</flux:button>
                    <flux:button variant="danger" wire:click="deleteEvent">Eliminar</flux:button>
                </div>
            </div>
        </flux:modal>

        <flux:modal wire:model.live="showImportModal" class="max-w-3xl">
            <div class="space-y-4">
                <div>
                    <flux:heading size="lg">Importar eventos desde Excel</flux:heading>
                    <flux:text variant="subtle" class="mt-1">
                        Descarga la plantilla oficial y revisa la vista previa antes de guardar. Los registros existentes con el mismo título, fecha de inicio y categoría se actualizan.
                    </flux:text>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 items-end">
                    <flux:field>
                        <flux:label>Año lectivo de destino *</flux:label>
                        <flux:select wire:model.live="importYearId">
                            @foreach ($this->years as $yearOption)
                                <flux:select.option value="{{ $yearOption->id }}">{{ $yearOption->year_name }}</flux:select.option>
                            @endforeach
                        </flux:select>
                    </flux:field>

                    <div class="flex justify-start sm:justify-end">
                        <flux:button icon="arrow-down-tray" wire:click="downloadEventsTemplate">
                            Descargar plantilla oficial
                        </flux:button>
                    </div>
                </div>

                <flux:field>
                    <flux:label>Archivo Excel (.xlsx, .xls, .csv, máx. 10 MB)</flux:label>
                    <input type="file"
                           wire:model="file"
                           accept=".xlsx,.xls,.csv"
                           class="block w-full text-sm text-zinc-600 file:mr-3 file:rounded-lg file:border-0 file:bg-blue-50 file:px-3 file:py-2 file:text-xs file:font-semibold file:text-blue-700 hover:file:bg-blue-100 dark:text-zinc-300 dark:file:bg-blue-950 dark:file:text-blue-200" />
                    @error('file')
                        <flux:error name="file" />
                    @enderror
                    <div wire:loading wire:target="file" class="text-xs text-blue-600 dark:text-blue-400 mt-1">
                        Cargando y validando archivo...
                    </div>
                </flux:field>

                @if ($importErrorMessage !== '')
                    <div class="rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-xs text-red-700 dark:border-red-900 dark:bg-red-950/40 dark:text-red-200">
                        {{ $importErrorMessage }}
                    </div>
                @endif

                @if ($showPreview)
                    <div class="space-y-3">
                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="rounded-full bg-zinc-100 px-2.5 py-1 font-medium text-zinc-700 dark:bg-zinc-800 dark:text-zinc-200">
                                Total: {{ $totalRows }}
                            </span>
                            <span class="rounded-full bg-emerald-100 px-2.5 py-1 font-medium text-emerald-700 dark:bg-emerald-950 dark:text-emerald-200">
                                Válidas: {{ $validRows }}
                            </span>
                            <span class="rounded-full bg-rose-100 px-2.5 py-1 font-medium text-rose-700 dark:bg-rose-950 dark:text-rose-200">
                                Con errores: {{ $errorRows }}
                            </span>
                        </div>

                        <div class="max-h-72 overflow-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                            <table class="min-w-full text-left text-xs">
                                <thead class="bg-zinc-50 dark:bg-zinc-800 sticky top-0">
                                    <tr>
                                        <th class="px-3 py-2 font-semibold">Título</th>
                                        <th class="px-3 py-2 font-semibold">Categoría</th>
                                        <th class="px-3 py-2 font-semibold">Fechas</th>
                                        <th class="px-3 py-2 font-semibold">No lab.</th>
                                        <th class="px-3 py-2 font-semibold">Estado</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
                                    @foreach (array_slice($previewData, 0, 50) as $index => $row)
                                        <tr wire:key="preview-row-{{ $index }}" class="{{ $row['errors'] !== '' ? 'bg-rose-50/60 dark:bg-rose-950/20' : '' }}">
                                            <td class="px-3 py-2 font-medium text-zinc-800 dark:text-zinc-100">{{ $row['title'] }}</td>
                                            <td class="px-3 py-2">{{ $row['category_label'] !== '' ? $row['category_label'] : $row['category'] }}</td>
                                            <td class="px-3 py-2 whitespace-nowrap">{{ $row['start_date'] }} — {{ $row['end_date'] }}</td>
                                            <td class="px-3 py-2">{{ $row['is_non_working'] }}</td>
                                            <td class="px-3 py-2">
                                                @if ($row['errors'] !== '')
                                                    <span class="text-rose-600 dark:text-rose-300">{{ $row['errors'] }}</span>
                                                @else
                                                    <span class="text-emerald-700 dark:text-emerald-300">{{ $row['status'] === 'actualizar' ? 'Se actualizará' : 'Nuevo' }}</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>

                        @if ($errorRows > 0)
                            <p class="text-xs text-amber-700 dark:text-amber-300">
                                Las filas con errores se omitirán al confirmar; solo se guardarán las {{ $validRows }} filas válidas.
                            </p>
                        @endif
                    </div>
                @endif

                <div class="flex flex-wrap items-center justify-end gap-2 pt-2 border-t border-zinc-100 dark:border-zinc-800">
                    <flux:button wire:click="closeImportModal">Cancelar</flux:button>
                    @if ($showPreview)
                        <flux:button wire:click="cancelEventImport">Cargar otro archivo</flux:button>
                        <flux:button variant="primary"
                                     wire:click="confirmEventImport"
                                     :disabled="$validRows === 0 || $importing">
                            Confirmar importación ({{ $validRows }})
                        </flux:button>
                    @endif
                </div>
            </div>
        </flux:modal>
    @endif
</div>
