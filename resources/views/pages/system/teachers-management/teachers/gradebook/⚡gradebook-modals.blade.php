<div>
    <flux:modal wire:model.live="showBlockModal" class="w-full max-w-lg">
        <div class="p-6">
            <flux:heading size="lg">{{ $this->editingBlockId ? __('Editar Bloque') : __('Nuevo Bloque') }}</flux:heading>

            <div class="mt-6 space-y-4">
                <flux:input wire:model="blockForm.name" label="{{ __('Nombre') }}" />
                @error('blockForm.name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror

                <flux:textarea wire:model="blockForm.description" label="{{ __('Descripcion') }}" rows="3" />

                <div class="grid grid-cols-2 gap-4">
                    <flux:input wire:model="blockForm.internal_percentage"
                               type="number" min="0" max="100" step="0.01"
                               label="{{ __('Porcentaje interno (opcional)') }} (%)"
                               placeholder="{{ __('Sin porcentaje') }}" />
                    <flux:select wire:model="blockForm.numero_parcial" label="{{ __('Parcial') }}">
                        <option value="1">I</option>
                        <option value="2">II</option>
                        <option value="3">III</option>
                    </flux:select>
                </div>
                @error('blockForm.numero_parcial') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                <flux:input wire:model="blockForm.order"
                            type="number" min="1"
                            label="{{ __('Orden') }}" />
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <flux:button variant="subtle" wire:click="$set('showBlockModal', false)">{{ __('Cancelar') }}</flux:button>
                <flux:button variant="primary" wire:click="saveBlock()">{{ __('Guardar') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model.live="showActivityModal" class="w-full max-w-lg">
        <div class="p-6">
            <flux:heading size="lg">{{ $this->editingActivityId ? __('Editar Actividad') : __('Nueva Actividad') }}</flux:heading>

            <div class="mt-6 space-y-4">
                <flux:input wire:model="activityForm.name" label="{{ __('Nombre') }}" />
                @error('activityForm.name') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror

                <flux:input wire:model="activityForm.topic" label="{{ __('Tema') }}" />
                @error('activityForm.topic') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror

                <flux:textarea wire:model="activityForm.description" label="{{ __('Descripcion') }}" rows="3" />

                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <flux:input wire:model="activityForm.date" type="date" label="{{ __('Fecha') }}" :min="$this->editingActivityId ? null : \Carbon\Carbon::today()->format('Y-m-d')" />
                        @error('activityForm.date') <span class="text-red-500 text-xs">{{ $message }}</span> @enderror
                    </div>
                    <flux:input wire:model="activityForm.max_score" type="number" min="0" step="0.1" label="{{ __('Nota Maxima') }}" />
                </div>
            </div>

            <div class="mt-6 flex justify-end gap-2">
                <flux:button variant="subtle" wire:click="$set('showActivityModal', false)">{{ __('Cancelar') }}</flux:button>
                <flux:button variant="primary" wire:click="saveActivity()">{{ __('Guardar') }}</flux:button>
            </div>
        </div>
    </flux:modal>

    <flux:modal wire:model.live="showReinforcementAlertModal" class="w-full max-w-2xl">
        <div class="p-6 space-y-4">
            <flux:heading size="lg">Alerta temprana / Refuerzo académico</flux:heading>
            <flux:text class="text-sm">Estudiantes con promedio formativo menor al umbral (por trimestre/asignatura/curso actual).</flux:text>
            <div class="grid grid-cols-2 gap-3">
                <flux:input wire:model="reinforcementForm.reinforcement_type" label="Tipo" />
                <flux:input type="number" step="0.01" min="0" max="10" wire:model="reinforcementForm.threshold" label="Umbral" />
            </div>
            <flux:textarea wire:model="reinforcementForm.description" rows="3" label="Descripción/plan" />
            <div class="border border-zinc-200 dark:border-zinc-700 rounded-lg overflow-hidden max-h-56 overflow-y-auto divide-y divide-zinc-100 dark:divide-zinc-800">
                @forelse($reinforcementCandidates as $candidate)
                    <label class="flex items-center justify-between gap-3 px-3 py-2 text-sm">
                        <div class="flex items-center gap-2">
                            <input type="checkbox" value="{{ $candidate['student_id'] }}" wire:model="reinforcementSelected" class="rounded border-zinc-300">
                            <span>{{ $candidate['name'] }}</span>
                        </div>
                        <span class="text-zinc-500">{{ $candidate['average'] !== null ? number_format((float) $candidate['average'], 2) : 'sin promedio' }}</span>
                    </label>
                @empty
                    <div class="px-3 py-4 text-sm text-zinc-500">Sin candidatos.</div>
                @endforelse
            </div>
            <div class="flex justify-end gap-2">
                <flux:button variant="subtle" wire:click="$set('showReinforcementAlertModal', false)">Cancelar</flux:button>
                <flux:button variant="primary" wire:click="saveReinforcementAlert">Crear alerta</flux:button>
            </div>
        </div>
    </flux:modal>
</div>
