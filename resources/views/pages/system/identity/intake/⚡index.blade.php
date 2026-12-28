<?php

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Models\Identity\Intake\StudentIntakeSubmission;
use App\Models\Setting\EducationalSettings\Grade;
use App\Services\AcademicYearService;
use App\Services\Identity\StudentIntakeService;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Flux\Flux;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Compartir formulario de registro')] class extends Component {
    use WithPagination;

    public ?int $gradeId = null;
    public ?int $yearId = null;
    public array $grades = [];
    public string $accessContext = 'teacher';
    public string $linkType = 'student';
    public ?string $expiresAt = null;
    public ?int $maxUses = null;
    public ?string $generatedUrl = null;
    public string $statusFilter = 'pending';
    public string $reviewReason = '';

    public function mount(AcademicYearService $years): void
    {
        $this->yearId = $years->getActiveYearId();
        $user = auth()->user();

        if ($user?->hasAnyRole(['ADMIN', 'SUPER-ADMIN'])) {
            $this->accessContext = 'admin';
            $this->grades = Grade::query()
                ->with('nivel.shift')
                ->where('status', 1)
                ->orderBy('grade_name')
                ->orderBy('section')
                ->get()
                ->map(fn (Grade $grade) => [
                    'id' => $grade->id,
                    'name' => $this->gradeLabel($grade),
                ])
                ->all();
            $this->gradeId = $this->grades[0]['id'] ?? null;
            return;
        }

        $requestedContext = request()->query('context');
        if ($requestedContext === 'tutor') {
            abort_unless($user?->hasRole('TUTOR'), 403);
            $this->accessContext = 'tutor';
        } elseif ($requestedContext === 'teacher') {
            abort_unless($user?->hasRole('DOCENTE'), 403);
            $this->accessContext = 'teacher';
        } elseif ($user?->hasRole('DOCENTE')) {
            $this->accessContext = 'teacher';
        } elseif ($user?->hasRole('TUTOR')) {
            $this->accessContext = 'tutor';
        } else {
            abort(403);
        }

        $teacher = $user?->teacher;
        if ($teacher && $this->yearId) {
            $schedules = $teacher->classSchedules()
                ->where('year_id', $this->yearId)
                ->where('is_active', true)
                ->when(
                    $this->accessContext === 'tutor',
                    fn ($query) => $query->whereHas(
                        'subject',
                        fn ($subjectQuery) => $subjectQuery->where('subject_name', 'like', '%Acompañamiento integral en el aula%'),
                    ),
                )
                ->with('grade.nivel.shift')
                ->get();

            $this->grades = $schedules
                ->map(fn ($schedule) => $schedule->grade)
                ->filter()
                ->unique('id')
                ->sortBy(fn (Grade $grade) => $grade->grade_name.' '.$grade->section)
                ->map(fn (Grade $grade) => [
                    'id' => $grade->id,
                    'name' => $this->gradeLabel($grade),
                ])
                ->values()
                ->all();

            $this->gradeId = $this->grades[0]['id'] ?? null;
        }

        abort_unless($this->gradeId && $this->yearId, 403);
    }

    private function gradeLabel(Grade $grade): string
    {
        $course = trim($grade->grade_name.' '.($grade->section ?? ''));
        $shift = $grade->nivel?->shift?->shift_name;

        return $shift ? $course.' · '.$shift : $course;
    }

    public function updatedGradeId(): void
    {
        $this->resetPage();
        $this->generatedUrl = null;
    }

    public function getGeneratedQrSvgProperty(): ?string
    {
        if (! $this->generatedUrl) {
            return null;
        }

        return (new QRCode(new QROptions([
            'outputBase64' => false,
            'drawLightModules' => false,
            'moduleValues' => [
                'light' => '#ffffff',
                'dark' => '#18181b',
            ],
        ])))->render($this->generatedUrl);
    }

    private function canManageContext(int $gradeId, int $yearId): bool
    {
        $user = auth()->user();
        if (! $user) {
            return false;
        }
        if ($user->hasAnyRole(['ADMIN', 'SUPER-ADMIN'])) {
            return true;
        }

        $teacher = $user->teacher;
        if (! $teacher) {
            return false;
        }

        if ($this->accessContext === 'teacher' && ! $user->hasRole('DOCENTE')) {
            return false;
        }

        if ($this->accessContext === 'tutor' && ! $user->hasRole('TUTOR')) {
            return false;
        }

        if (! in_array($this->accessContext, ['teacher', 'tutor'], true)) {
            return false;
        }

        return $teacher->classSchedules()
            ->where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->where('is_active', true)
            ->when(
                $this->accessContext === 'tutor',
                fn ($query) => $query->whereHas(
                    'subject',
                    fn ($subjectQuery) => $subjectQuery->where('subject_name', 'like', '%Acompañamiento integral en el aula%'),
                ),
            )
            ->exists();
    }

    private function linkRouteForType(string $type): string
    {
        return match ($type) {
            'representative' => 'public.intake.representative',
            'teacher' => 'public.intake.teacher',
            default => 'public.intake.student',
        };
    }

    private function linkTypeLabel(string $type): string
    {
        return match ($type) {
            'representative' => 'Representante',
            'teacher' => 'Docente',
            default => 'Estudiante',
        };
    }

    public function generateLink(StudentIntakeService $service): void
    {
        $allowedTypes = $this->accessContext === 'admin'
            ? ['student', 'representative', 'teacher']
            : ['student', 'representative'];

        if (! $this->gradeId || ! $this->yearId || ! in_array($this->linkType, $allowedTypes, true) || ! $this->canManageContext($this->gradeId, $this->yearId)) {
            abort(403);
        }

        $expires = $this->expiresAt ? Carbon::parse($this->expiresAt) : now()->addDays(7);
        $result = $service->createLink($this->gradeId, $this->yearId, $this->linkType, auth()->id(), $expires, $this->maxUses ?: null);
        $this->generatedUrl = route($this->linkRouteForType($this->linkType), ['token' => $result['token']]);
        Flux::toast(variant: 'success', text: 'Enlace generado.');
    }

    public function revokeLink(int $id, StudentIntakeService $service): void
    {
        $link = StudentIntakeLink::query()->whereKey($id)->firstOrFail();
        abort_unless($this->canManageContext($link->grade_id, $link->year_id), 403);
        $service->revokeLink($link);
        Flux::toast(variant: 'success', text: 'Enlace desactivado.');
    }

    public function activateLink(int $id, StudentIntakeService $service): void
    {
        $link = StudentIntakeLink::query()->whereKey($id)->firstOrFail();
        abort_unless($this->canManageContext($link->grade_id, $link->year_id), 403);
        abort_unless($link->canBeReactivated(), 422);

        $service->activateLink($link, $link->expires_at, $link->max_uses);
        Flux::toast(variant: 'success', text: 'Enlace activado.');
    }

    public function shareLink(int $id, StudentIntakeService $service): void
    {
        $link = StudentIntakeLink::query()->whereKey($id)->firstOrFail();
        abort_unless($this->canManageContext($link->grade_id, $link->year_id), 403);

        if (! $link->isUsable()) {
            Flux::toast(variant: 'danger', text: 'Solo se puede compartir un enlace activo.');

            return;
        }

        $result = $service->regenerateLink($link);
        $this->generatedUrl = route($this->linkRouteForType($link->type), ['token' => $result['token']]);
        $this->js("navigator.clipboard?.writeText(".json_encode($this->generatedUrl).")");
        Flux::toast(variant: 'success', text: 'Enlace generado para compartir (copiado si el navegador lo permite).');
    }

    public function deleteLink(int $id): void
    {
        $link = StudentIntakeLink::query()->whereKey($id)->firstOrFail();
        abort_unless($this->canManageContext($link->grade_id, $link->year_id), 403);

        if ($link->isUsable()) {
            Flux::toast(variant: 'danger', text: 'Desactive el enlace antes de eliminarlo.');

            return;
        }

        $link->submissions()->delete();
        $link->delete();
        Flux::toast(variant: 'success', text: 'Enlace eliminado.');
    }

    public function approve(int $id, StudentIntakeService $service): void
    {
        $submission = StudentIntakeSubmission::query()->whereKey($id)->firstOrFail();
        abort_unless($this->canManageContext($submission->grade_id, $submission->year_id), 403);
        $service->approve($submission, auth()->id(), $this->reviewReason ?: null);
        $this->reviewReason = '';
        Flux::toast(variant: 'success', text: 'Ficha aprobada.');
    }

    public function reject(int $id, StudentIntakeService $service): void
    {
        $submission = StudentIntakeSubmission::query()->whereKey($id)->firstOrFail();
        abort_unless($this->canManageContext($submission->grade_id, $submission->year_id), 403);
        $service->reject($submission, auth()->id(), $this->reviewReason ?: 'Rechazado en revisión');
        $this->reviewReason = '';
        Flux::toast(variant: 'success', text: 'Ficha rechazada.');
    }

    public function getSubmissionsProperty()
    {
        if (! $this->gradeId || ! $this->yearId || ! $this->canManageContext($this->gradeId, $this->yearId)) {
            return StudentIntakeSubmission::query()->whereRaw('1 = 0')->paginate(15);
        }

        $query = StudentIntakeSubmission::query()
            ->where('grade_id', $this->gradeId)
            ->where('year_id', $this->yearId)
            ->when($this->statusFilter !== 'all', fn ($q) => $q->where('status', $this->statusFilter))
            ->latest();

        return $query->paginate(15);
    }

    public function getLinksProperty()
    {
        if (! $this->gradeId || ! $this->yearId || ! $this->canManageContext($this->gradeId, $this->yearId)) {
            return collect();
        }

        return StudentIntakeLink::query()
            ->where('grade_id', $this->gradeId)
            ->where('year_id', $this->yearId)
            ->latest()
            ->limit(10)
            ->get();
    }
}; ?>

<div>
    <div class="mb-6 flex flex-col gap-3 md:flex-row md:items-end md:justify-between">
        <div>
            <flux:heading size="xl">Compartir formulario de registro</flux:heading>
            <flux:text class="mt-1">Genera enlaces y códigos QR por curso/año, recibe fichas pendientes y aprueba o rechaza.</flux:text>
        </div>
        @if($grades !== [])
            <div class="w-full md:w-72">
                <flux:select wire:model.live="gradeId" label="Curso">
                    @foreach($grades as $grade)
                        <option value="{{ $grade['id'] }}">{{ $grade['name'] }}</option>
                    @endforeach
                </flux:select>
            </div>
        @endif
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 mb-6">
        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-6 space-y-4">
            <flux:heading size="lg">Compartir formulario</flux:heading>
            <flux:select wire:model="linkType" label="Tipo">
                <option value="student">Estudiante</option>
                <option value="representative">Representante</option>
                @if ($accessContext === 'admin')
                    <option value="teacher">Docente</option>
                @endif
            </flux:select>
            <flux:input wire:model="expiresAt" type="datetime-local" label="Expira (opcional)" />
            <flux:input wire:model="maxUses" type="number" min="1" label="Máximo de usos (opcional)" />
            <flux:button wire:click="generateLink" variant="primary">Generar enlace</flux:button>
            @if ($generatedUrl)
                <div class="grid grid-cols-1 items-center gap-4 sm:grid-cols-[minmax(0,1fr)_auto]">
                    <flux:textarea readonly label="Enlace para compartir" rows="3">{{ $generatedUrl }}</flux:textarea>
                    <div class="flex flex-col items-center gap-2">
                        <flux:text variant="subtle">Escanea para abrir el formulario</flux:text>
                        <div class="rounded-lg border border-zinc-200 bg-white p-2 dark:border-zinc-700 [&>svg]:h-40 [&>svg]:w-40" role="img" aria-label="Código QR del formulario">
                            {!! $this->generatedQrSvg !!}
                        </div>
                    </div>
                </div>
                <flux:button :href="$generatedUrl" target="_blank" rel="noopener" variant="ghost">Probar enlace</flux:button>
            @endif
        </div>

        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-6 space-y-3">
            <flux:heading size="lg">Enlaces recientes</flux:heading>
            @forelse ($this->links as $link)
                <div class="flex items-center justify-between gap-3 border-b border-zinc-100 dark:border-zinc-800 py-2">
                    <div class="text-sm min-w-0">
                        <div class="font-medium">{{ $this->linkTypeLabel($link->type) }} · {{ $link->isUsable() ? 'Activo' : 'Inactivo' }}</div>
                        <div class="text-zinc-500">Usos: {{ $link->uses_count }} {{ $link->max_uses ? '/ '.$link->max_uses : '' }} ? Expira: {{ $link->expires_at?->format('d/m/Y H:i') ?? 'sin expiraci?n' }}</div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @if ($link->isUsable())
                            <flux:button size="sm" variant="primary" wire:click="shareLink({{ $link->id }})">Compartir enlace</flux:button>
                            <flux:button size="sm" variant="danger" wire:click="revokeLink({{ $link->id }})">Desactivar</flux:button>
                        @else
                            @if ($link->canBeReactivated())
                                <flux:button size="sm" variant="primary" wire:click="activateLink({{ $link->id }})">Activar</flux:button>
                            @endif
                            <flux:button size="sm" variant="ghost" wire:click="deleteLink({{ $link->id }})" wire:confirm="?Eliminar este enlace desactivado?">Eliminar</flux:button>
                        @endif
                    </div>
                </div>
            @empty
                <flux:text>No hay enlaces.</flux:text>
            @endforelse
        </div>
    </div>

    <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between mb-4 gap-4">
            <flux:heading size="lg">Fichas recibidas</flux:heading>
            <div class="flex gap-3 items-end">
                <flux:input wire:model="reviewReason" label="Motivo/nota de revisión (opcional)" />
                <flux:select wire:model.live="statusFilter" class="max-w-48" label="Estado">
                    <option value="pending">Pendientes</option>
                    <option value="approved">Aprobadas</option>
                    <option value="rejected">Rechazadas</option>
                    <option value="all">Todas</option>
                </flux:select>
            </div>
        </div>

        <div class="space-y-3">
            @forelse ($this->submissions as $submission)
                <div class="rounded-lg border border-zinc-200 dark:border-zinc-700 p-4" wire:key="submission-{{ $submission->id }}">
                    <div class="flex items-start justify-between gap-4">
                        <div class="min-w-0">
                            <div class="font-medium">{{ $this->linkTypeLabel($submission->type) }} · {{ strtoupper($submission->action) }} · {{ strtoupper($submission->status) }}</div>
                            <div class="text-sm text-zinc-500">DNI: {{ $submission->student_dni ?? $submission->representative_dni ?? $submission->teacher_dni }} · {{ $submission->created_at?->format('d/m/Y H:i') }}</div>
                            <div class="text-sm mt-2">
                                {{ data_get($submission->payload, 'lastname') }} {{ data_get($submission->payload, 'name') }}
                                @if($submission->type === 'representative')
                                    <span class="text-zinc-500">→ estudiante {{ $submission->student_dni }}</span>
                                @endif
                            </div>
                            @if(is_array($submission->diff) && $submission->diff !== [])
                                <div class="mt-3 text-xs text-zinc-600 dark:text-zinc-300 space-y-1">
                                    @foreach($submission->diff as $field => $change)
                                        <div><span class="font-medium">{{ $field }}</span>: {{ is_scalar($change['from'] ?? null) ? ($change['from'] ?? '—') : json_encode($change['from'] ?? null) }} → {{ is_scalar($change['to'] ?? null) ? ($change['to'] ?? '—') : json_encode($change['to'] ?? null) }}</div>
                                    @endforeach
                                </div>
                            @endif
                            @if($submission->review_notes)
                                <div class="mt-2 text-xs text-zinc-500">Nota: {{ $submission->review_notes }}</div>
                            @endif
                        </div>
                        @if ($submission->status === 'pending')
                            <div class="flex gap-2 shrink-0">
                                <flux:button size="sm" variant="primary" wire:click="approve({{ $submission->id }})">Aprobar</flux:button>
                                <flux:button size="sm" variant="danger" wire:click="reject({{ $submission->id }})">Rechazar</flux:button>
                            </div>
                        @endif
                    </div>
                </div>
            @empty
                <flux:text>No hay fichas.</flux:text>
            @endforelse
        </div>

        <div class="mt-4">{{ $this->submissions->links() }}</div>
    </div>
</div>
