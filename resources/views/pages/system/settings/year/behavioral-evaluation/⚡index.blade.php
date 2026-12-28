<?php

declare(strict_types=1);

use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralConsolidation;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralEvaluationSetting;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\GradeClosure;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupportIndicator;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Services\Academic\BehavioralEvaluationService;
use App\Services\AcademicYearService;
use App\Services\Identity\SuperAdminService;
use Flux\Flux;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Evaluación Comportamental')] class extends Component
{
    public int $yearId = 0;

    /** @var array<int, int|string> */
    public array $selectedSocialSkillIds = [];

    /** @var array<int, array<string, mixed>> */
    public array $thresholds = [];

    public int|string $closureTrimesterId = 0;

    public string $closureNotes = '';

    public bool $confirmingFreeze = false;

    public bool $confirmingClose = false;

    public function mount(AcademicYearService $years): void
    {
        $this->authorizeAdmin();
        $this->yearId = (int) ($years->getActiveYearId() ?? ScolarYear::query()->max('id') ?? 0);
        $this->loadForm();
    }

    public function updatedYearId(): void
    {
        $this->loadForm();
    }

    #[Computed]
    public function years()
    {
        return ScolarYear::query()->orderByDesc('id')->get();
    }

    #[Computed]
    public function activeSetting(): ?BehavioralEvaluationSetting
    {
        return app(BehavioralEvaluationService::class)->activeSetting($this->yearId);
    }

    #[Computed]
    public function socialIndicators()
    {
        return IntegralClassroomSupportIndicator::query()
            ->where('eje', BehavioralEvaluationService::SOCIAL_EJE)
            ->orderBy('order')
            ->get();
    }

    #[Computed]
    public function emotionalIndicator(): ?IntegralClassroomSupportIndicator
    {
        return IntegralClassroomSupportIndicator::query()
            ->where('eje', BehavioralEvaluationService::EMOTIONAL_EJE)
            ->first();
    }

    #[Computed]
    public function periods()
    {
        return AcademicPeriod::query()
            ->where('year_id', $this->yearId)
            ->where('is_supletorio', false)
            ->orderBy('id')
            ->get();
    }

    #[Computed]
    public function closures()
    {
        return GradeClosure::query()
            ->where('year_id', $this->yearId)
            ->with(['closedBy', 'trimester'])
            ->latest('closed_at')
            ->get();
    }

    #[Computed]
    public function consolidations()
    {
        return BehavioralConsolidation::query()
            ->where('year_id', $this->yearId)
            ->with(['student.user', 'triggeredBy', 'trimester'])
            ->latest('updated_at')
            ->limit(50)
            ->get();
    }

    public function saveSetting(): void
    {
        $this->authorizeAdmin();
        $service = app(BehavioralEvaluationService::class);

        try {
            $service->saveSetting(
                $this->yearId,
                $this->selectedSocialSkillIds,
                $this->thresholds,
                (int) auth()->id(),
            );
        } catch (InvalidArgumentException $exception) {
            $key = str_contains($exception->getMessage(), 'matriz') || str_contains($exception->getMessage(), 'umbral') || str_contains($exception->getMessage(), 'descripción')
                ? 'thresholds'
                : 'selectedSocialSkillIds';
            $this->addError($key, $exception->getMessage());

            return;
        } catch (RuntimeException $exception) {
            $this->addError('setting', $exception->getMessage());

            return;
        }

        $this->loadForm();
        Flux::toast(variant: 'success', text: __('Configuración comportamental guardada.'));
    }

    public function freeze(): void
    {
        $this->authorizeAdmin();

        try {
            app(BehavioralEvaluationService::class)->freezeSetting($this->yearId);
        } catch (RuntimeException $exception) {
            $this->addError('setting', $exception->getMessage());

            return;
        }

        $this->confirmingFreeze = false;
        $this->loadForm();
        Flux::toast(variant: 'success', text: __('Configuración comportamental congelada.'));
    }

    public function closeGrades(): void
    {
        $this->authorizeAdmin();

        $trimesterId = (int) $this->closureTrimesterId > 0 ? (int) $this->closureTrimesterId : null;

        app(BehavioralEvaluationService::class)->closeGrades(
            $this->yearId,
            $trimesterId,
            (int) auth()->id(),
            $this->closureNotes !== '' ? $this->closureNotes : null,
        );

        $this->confirmingClose = false;
        $this->closureNotes = '';
        unset($this->activeSetting, $this->closures);
        Flux::toast(variant: 'success', text: __('Cierre de calificaciones registrado y configuración congelada.'));
    }

    public function recalculateStudent(int $consolidationId): void
    {
        $this->authorizeAdmin();

        $consolidation = BehavioralConsolidation::findOrFail($consolidationId);

        app(BehavioralEvaluationService::class)->recalculateAuthorized(
            $consolidation->year_id,
            $consolidation->student_id,
            $consolidation->trimester_id,
            auth()->user(),
            'Recálculo autorizado desde panel',
        );

        unset($this->consolidations);
        Flux::toast(variant: 'success', text: __('Consolidación recalculada con trazabilidad.'));
    }

    public function recalculateDivergences(): void
    {
        $this->authorizeAdmin();

        $count = app(BehavioralEvaluationService::class)->recalculateDivergences(
            $this->yearId,
            auth()->user(),
            'Recálculo autorizado masivo desde panel',
        );

        unset($this->consolidations);
        Flux::toast(
            variant: 'success',
            text: $count > 0
                ? __('Se recalcularon :count consolidación(es) con divergencia.', ['count' => $count])
                : __('No se detectaron consolidaciones divergentes.'),
        );
    }

    #[Computed]
    public function pendingDivergences(): int
    {
        return app(BehavioralEvaluationService::class)->pendingDivergenceCount($this->yearId);
    }

    private function loadForm(): void
    {
        $setting = app(BehavioralEvaluationService::class)->activeSetting($this->yearId);
        $this->selectedSocialSkillIds = $setting?->selected_social_skill_ids ?? [];
        $this->thresholds = $setting?->thresholds ?? BehavioralEvaluationService::DEFAULT_THRESHOLDS;
        unset($this->activeSetting, $this->periods, $this->closures, $this->consolidations);
    }

    private function authorizeAdmin(): void
    {
        abort_unless(auth()->user()?->hasAnyRole(['ADMIN', SuperAdminService::ROLE_NAME]), 403);
    }
}; ?>

<div>
    <div class="flex items-center justify-between mb-6">
        <div>
            <flux:heading size="xl">{{ __('Evaluación Comportamental') }}</flux:heading>
            <flux:text variant="subtle" class="mt-1">{{ __('Configuración institucional, matriz de umbrales y cierre de Junta') }}</flux:text>
        </div>
    </div>

    <nav class="mb-6 flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:text-zinc-700 dark:hover:text-zinc-300 transition">{{ __('Dashboard') }}</a>
        <span>/</span>
        <span>{{ __('Con. Año Esc') }}</span>
        <span>/</span>
        <span class="text-zinc-900 dark:text-zinc-100 font-medium">{{ __('Evaluación Comportamental') }}</span>
    </nav>

    <div class="mb-6 max-w-sm">
        <flux:field>
            <flux:label>{{ __('Año lectivo') }}</flux:label>
            <flux:select wire:model.live="yearId">
                @foreach ($this->years as $year)
                    <option value="{{ $year->id }}">{{ $year->year_name }}</option>
                @endforeach
            </flux:select>
        </flux:field>
    </div>

    @error('setting')
        <div class="mb-4"><flux:callout variant="danger">{{ $message }}</flux:callout></div>
    @enderror

    <flux:card class="mb-6">
        <div class="flex items-center justify-between gap-3 mb-4">
            <flux:heading size="lg">{{ __('Configuración vigente') }}</flux:heading>
            @if ($this->activeSetting)
                <flux:badge :color="$this->activeSetting->status === 'frozen' ? 'amber' : 'green'">
                    {{ $this->activeSetting->status === 'frozen' ? __('Congelada') : __('Publicada') }} · v{{ $this->activeSetting->version }}
                </flux:badge>
            @else
                <flux:badge color="zinc">{{ __('Sin configuración') }}</flux:badge>
            @endif
        </div>

        @if ($this->activeSetting)
            <flux:text class="mb-3">
                {{ __('Habilidad emocional') }}: <strong>{{ $this->emotionalIndicator?->name }}</strong> ·
                {{ __('Habilidades sociales') }}:
                <strong>{{ $this->socialIndicators->whereIn('id', $this->activeSetting->selected_social_skill_ids)->pluck('name')->implode(', ') }}</strong>
            </flux:text>
            @if ($this->activeSetting->frozen_at)
                <flux:text variant="subtle">{{ __('Congelada el') }} {{ $this->activeSetting->frozen_at->format('d/m/Y H:i') }}</flux:text>
            @endif
        @else
            <flux:callout variant="warning">{{ __('Sin configuración institucional no se emite descripción comportamental en los informes anuales.') }}</flux:callout>
        @endif
    </flux:card>

    <flux:card class="mb-6">
        <flux:heading size="lg" class="mb-1">{{ __('Selección de habilidades y matriz') }}</flux:heading>
        <flux:text variant="subtle" class="mb-4">
            {{ __('Seleccione exactamente tres habilidades sociales; la habilidad emocional se incluye siempre. Los cinco indicadores restantes consolidan el promedio de Acompañamiento Integral.') }}
        </flux:text>

        <div class="mb-5">
            <flux:label>{{ __('Tres habilidades sociales') }}</flux:label>
            <div class="grid gap-2 sm:grid-cols-2 mt-2">
                @foreach ($this->socialIndicators as $indicator)
                    <label wire:key="social-{{ $indicator->id }}" class="flex items-center gap-2">
                        <flux:checkbox wire:model="selectedSocialSkillIds" value="{{ $indicator->id }}" />
                        <span>{{ $indicator->name }}</span>
                    </label>
                @endforeach
            </div>
            @error('selectedSocialSkillIds')
                <flux:text class="text-red-600 mt-2">{{ $message }}</flux:text>
            @enderror
        </div>

        <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700 mb-4">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                        <th class="px-3 py-2 text-left">{{ __('Descripción oficial') }}</th>
                        <th class="px-3 py-2 text-center w-24">{{ __('Mín') }}</th>
                        <th class="px-3 py-2 text-center w-24">{{ __('Máx') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                    @foreach ($thresholds as $index => $range)
                        <tr wire:key="threshold-{{ $index }}">
                            <td class="px-3 py-2">
                                <flux:input wire:model="thresholds.{{ $index }}.description" />
                            </td>
                            <td class="px-3 py-2">
                                <flux:input type="number" min="4" max="16" wire:model="thresholds.{{ $index }}.min" />
                            </td>
                            <td class="px-3 py-2">
                                <flux:input type="number" min="4" max="16" wire:model="thresholds.{{ $index }}.max" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <flux:text variant="subtle" class="mb-4">{{ __('Puntaje de comportamiento: 4 a 16 (cuatro indicadores S=4, F=3, O=2, N=1). La matriz debe cubrir todos los valores sin vacíos ni solapamientos.') }}</flux:text>

        @error('thresholds')
            <div class="mb-4"><flux:callout variant="danger">{{ $message }}</flux:callout></div>
        @enderror

        <div class="flex flex-wrap gap-3">
            <flux:button variant="primary" wire:click="saveSetting" :disabled="$this->activeSetting?->status === 'frozen'">
                {{ __('Guardar configuración') }}
            </flux:button>
            @if ($this->activeSetting && $this->activeSetting->status !== 'frozen')
                <flux:button variant="danger" wire:click="$set('confirmingFreeze', true)">
                    {{ __('Congelar configuración') }}
                </flux:button>
            @endif
        </div>
    </flux:card>

    <flux:card class="mb-6">
        <flux:heading size="lg" class="mb-1">{{ __('Cierre de Junta') }}</flux:heading>
        <flux:text variant="subtle" class="mb-4">{{ __('Al cerrar se bloquea la reescritura automática de consolidaciones y se congela la configuración vigente. Los cambios posteriores requieren recálculo autorizado.') }}</flux:text>

        <div class="grid gap-4 sm:grid-cols-2 mb-4">
            <flux:field>
                <flux:label>{{ __('Alcance') }}</flux:label>
                <flux:select wire:model="closureTrimesterId">
                    <option value="0">{{ __('Cierre anual') }}</option>
                    @foreach ($this->periods as $period)
                        <option value="{{ $period->id }}">{{ $period->trimester_name }}</option>
                    @endforeach
                </flux:select>
            </flux:field>
            <flux:field>
                <flux:label>{{ __('Observaciones') }}</flux:label>
                <flux:input wire:model="closureNotes" :placeholder="__('Acta o referencia de Junta')" />
            </flux:field>
        </div>

        <flux:button variant="primary" wire:click="$set('confirmingClose', true)">{{ __('Registrar cierre') }}</flux:button>

        @if ($this->closures->isNotEmpty())
            <div class="mt-5 overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                            <th class="px-3 py-2 text-left">{{ __('Alcance') }}</th>
                            <th class="px-3 py-2 text-left">{{ __('Fecha') }}</th>
                            <th class="px-3 py-2 text-left">{{ __('Responsable') }}</th>
                            <th class="px-3 py-2 text-left">{{ __('Observaciones') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->closures as $closure)
                            <tr wire:key="closure-{{ $closure->id }}">
                                <td class="px-3 py-2">{{ $closure->trimester?->trimester_name ?? __('Anual') }}</td>
                                <td class="px-3 py-2">{{ $closure->closed_at->format('d/m/Y H:i') }}</td>
                                <td class="px-3 py-2">{{ $closure->closedBy?->name ?? '-' }}</td>
                                <td class="px-3 py-2">{{ $closure->notes ?? '-' }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </flux:card>

    <flux:card>
        <div class="flex flex-wrap items-start justify-between gap-3 mb-4">
            <div>
                <flux:heading size="lg" class="mb-1">{{ __('Consolidaciones registradas') }}</flux:heading>
                <flux:text variant="subtle">{{ __('Trazabilidad de versiones; el recálculo manual solo está disponible para ADMIN / SUPER-ADMIN tras cierre.') }}</flux:text>
            </div>
            <div class="flex items-center gap-3">
                <flux:badge :color="$this->pendingDivergences > 0 ? 'amber' : 'zinc'">
                    {{ __('Divergencias pendientes') }}: {{ $this->pendingDivergences }}
                </flux:badge>
                <flux:button size="sm" wire:click="recalculateDivergences" :disabled="$this->pendingDivergences === 0">
                    {{ __('Recalcular divergencias del año') }}
                </flux:button>
            </div>
        </div>

        @if ($this->consolidations->isEmpty())
            <flux:text variant="subtle">{{ __('Aún no hay consolidaciones generadas para este año lectivo.') }}</flux:text>
        @else
            <div class="overflow-x-auto rounded-lg border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                            <th class="px-3 py-2 text-left">{{ __('Estudiante') }}</th>
                            <th class="px-3 py-2 text-left">{{ __('Periodo') }}</th>
                            <th class="px-3 py-2 text-center">{{ __('Versión') }}</th>
                            <th class="px-3 py-2 text-left">{{ __('Descripción') }}</th>
                            <th class="px-3 py-2 text-left">{{ __('Motivo') }}</th>
                            <th class="px-3 py-2 text-right">{{ __('Acción') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @foreach ($this->consolidations as $consolidation)
                            <tr wire:key="consolidation-{{ $consolidation->id }}">
                                <td class="px-3 py-2">{{ trim(($consolidation->student?->user->lastname ?? '').' '.($consolidation->student?->user->name ?? '')) ?: '-' }}</td>
                                <td class="px-3 py-2">{{ $consolidation->trimester?->trimester_name ?? __('Anual') }}</td>
                                <td class="px-3 py-2 text-center">{{ $consolidation->version }}</td>
                                <td class="px-3 py-2">{{ $consolidation->behavior_description ?? ($consolidation->is_ambiguous ? __('Ambigua') : '-') }}</td>
                                <td class="px-3 py-2">{{ $consolidation->reason ?? '-' }}</td>
                                <td class="px-3 py-2 text-right">
                                    <flux:button size="xs" wire:click="recalculateStudent({{ $consolidation->id }})">
                                        {{ __('Recalcular') }}
                                    </flux:button>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </flux:card>

    <flux:modal wire:model="confirmingFreeze">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Congelar configuración') }}</flux:heading>
            <flux:text>{{ __('La configuración quedará bloqueada para este año lectivo. ¿Desea continuar?') }}</flux:text>
            <div class="flex gap-2">
                <flux:button wire:click="$set('confirmingFreeze', false)">{{ __('Cancelar') }}</flux:button>
                <flux:button variant="danger" wire:click="freeze">{{ __('Congelar') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model="confirmingClose">
        <div class="space-y-4">
            <flux:heading size="lg">{{ __('Registrar cierre de Junta') }}</flux:heading>
            <flux:text>{{ __('Se bloqueará la reescritura automática de consolidaciones y se congelará la configuración. ¿Desea continuar?') }}</flux:text>
            <div class="flex gap-2">
                <flux:button wire:click="$set('confirmingClose', false)">{{ __('Cancelar') }}</flux:button>
                <flux:button variant="danger" wire:click="closeGrades">{{ __('Cerrar') }}</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
