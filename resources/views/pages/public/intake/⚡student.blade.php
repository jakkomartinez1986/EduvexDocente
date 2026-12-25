<?php

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Services\Identity\StudentIntakeService;
use Flux\Flux;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.auth', ['wide' => true])] #[Title('Ficha de estudiante')] class extends Component {
    public string $token = '';
    public ?StudentIntakeLink $link = null;
    public bool $available = false;
    public bool $submitted = false;

    public string $name = '';
    public string $lastname = '';
    public string $dni = '';
    public string $email = '';
    public string $phone = '';
    public string $cellphone = '';
    public string $address = '';
    public string $birth_date = '';
    public string $blood_type = '';
    public string $emergency_contact = '';
    public string $medical_info = '';
    public bool $consent_accepted = false;

    public function mount(string $token, StudentIntakeService $service): void
    {
        $this->token = $token;
        $this->link = $service->findUsableLinkByPlainToken($token);
        $this->available = $this->link !== null && $this->link->type === 'student';
    }

    public function submit(StudentIntakeService $service): void
    {
        if (! $this->available || ! $this->link) {
            $this->addError('form', 'Este formulario ya no está disponible.');

            return;
        }

        $this->validate([
            'consent_accepted' => ['accepted'],
        ], ['consent_accepted.accepted' => 'Debe aceptar el consentimiento para continuar.']);

        try {
            $service->submitStudent($this->link->fresh(), [
                'name' => $this->name,
                'lastname' => $this->lastname,
                'dni' => $this->dni,
                'email' => $this->email,
                'phone' => $this->phone,
                'cellphone' => $this->cellphone,
                'address' => $this->address,
                'birth_date' => $this->birth_date,
                'blood_type' => $this->blood_type,
                'emergency_contact' => $this->emergency_contact,
                'medical_info' => $this->medical_info,
                'consent_version' => 'v1',
            ], request()->ip());
        } catch (\Illuminate\Validation\ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->addError($field, $messages[0] ?? 'Dato inválido.');
            }

            return;
        }

        $this->submitted = true;
    }
}; ?>

<div class="w-full max-w-6xl">
    <div class="mb-6 text-center">
        <flux:heading size="xl">Ficha del estudiante</flux:heading>
        <flux:text class="mt-2">Complete sus datos. La información será revisada antes de registrarse.</flux:text>
        @if ($link)
            <flux:text class="mt-2">
                Curso: {{ trim(($link->grade?->grade_name ?? '').' '.($link->grade?->section ?? '')) }}
                @if ($link->grade?->nivel?->shift?->shift_name)
                    · Jornada: {{ $link->grade->nivel->shift->shift_name }}
                @endif
                · Año lectivo: {{ $link->year?->year_name }}
            </flux:text>
        @endif
    </div>

    @if (! $available)
        <flux:callout variant="warning" icon="exclamation-triangle">
            <flux:callout.heading>Formulario no disponible</flux:callout.heading>
            <flux:callout.text>Este enlace expiró, fue desactivado o no es válido.</flux:callout.text>
        </flux:callout>
    @elseif ($submitted)
        <flux:callout variant="success" icon="check-circle">
            <flux:callout.heading>Ficha enviada</flux:callout.heading>
            <flux:callout.text>Su información fue recibida y quedará pendiente de revisión.</flux:callout.text>
        </flux:callout>
    @else
        <form wire:submit="submit" class="space-y-6">
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 space-y-4">
                <flux:heading size="lg">Datos del estudiante</flux:heading>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <flux:input wire:model="lastname" label="Apellidos" required />
                    <flux:input wire:model="name" label="Nombres" required />
                    <flux:input wire:model="dni" label="Cédula / Pasaporte" required />
                    <flux:input wire:model="birth_date" type="date" label="Fecha de nacimiento" required />
                    <flux:input wire:model="cellphone" label="Celular (WhatsApp)" required />
                    <flux:input wire:model="phone" label="Teléfono (opcional)" />
                    <flux:input wire:model="email" type="email" label="Correo (opcional)" />
                    <flux:select wire:model="blood_type" label="Tipo de sangre" placeholder="Seleccione...">
                        <option value="">No especifica</option>
                        @foreach (['O+','O-','A+','A-','B+','B-','AB+','AB-'] as $type)
                            <option value="{{ $type }}">{{ $type }}</option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:input wire:model="address" label="Dirección" />
                <flux:input wire:model="emergency_contact" label="Contacto de emergencia" />
                <flux:textarea wire:model="medical_info" label="Información médica (opcional)" rows="3" />
            </div>

            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 space-y-3">
                <flux:checkbox wire:model="consent_accepted" label="Autorizo el registro de estos datos para la gestión académica y comunicación institucional." />
                @error('consent_accepted') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('form') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('link') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('birth_date') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('dni') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                <flux:button type="submit" variant="primary" class="w-full">Enviar ficha</flux:button>
            </div>
        </form>
    @endif
</div>
