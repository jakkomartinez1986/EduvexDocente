<?php

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Services\Identity\StudentIntakeService;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('layouts.auth', ['wide' => true])] #[Title('Ficha de docente')] class extends Component {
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
    public string $specialization = '';
    public string $title = '';
    public string $education_level = '';
    public string $hire_date = '';
    public bool $consent_accepted = false;

    public array $educationLevels = ['SUPERIOR', 'POSGRADO', 'DOCTORADO'];
    public array $specializationSuggestions = [
        'MATEMÁTICA',
        'FÍSICA',
        'QUÍMICA',
        'BIOLOGÍA',
        'LENGUA Y LITERATURA',
        'HISTORIA Y GEOGRAFÍA',
        'INFORMÁTICA',
        'INGLÉS',
        'EDUCACIÓN FÍSICA',
        'ACOMPAÑAMIENTO INTEGRAL EN EL AULA',
    ];
    public array $professionalTitleSuggestions = [
        'LICENCIADO EN CIENCIAS DE LA EDUCACIÓN',
        'LICENCIADO EN MATEMÁTICA',
        'LICENCIADO EN FÍSICA',
        'LICENCIADO EN QUÍMICA',
        'LICENCIADO EN LENGUA Y LITERATURA',
        'MÁSTER EN EDUCACIÓN Y CIENCIAS',
        'MÁSTER EN GESTIÓN EDUCATIVA',
        'DOCTOR EN CIENCIAS DE LA EDUCACIÓN',
        'DOCTOR EN CIENCIAS',
    ];

    public function mount(string $token, StudentIntakeService $service): void
    {
        $this->token = $token;
        $this->link = $service->findUsableLinkByPlainToken($token);
        $this->available = $this->link !== null && $this->link->type === 'teacher';
    }

    public function submit(StudentIntakeService $service): void
    {
        if (! $this->available || ! $this->link) {
            $this->addError('form', 'Este formulario ya no está disponible.');

            return;
        }

        $this->validate([
            'specialization' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'education_level' => ['required', 'string', 'in:SUPERIOR,POSGRADO,DOCTORADO'],
            'consent_accepted' => ['accepted'],
        ], [
            'specialization.required' => 'La especialización es obligatoria.',
            'title.required' => 'El título profesional es obligatorio.',
            'education_level.required' => 'El nivel de educación es obligatorio.',
            'education_level.in' => 'El nivel de educación debe ser SUPERIOR, POSGRADO o DOCTORADO.',
            'consent_accepted.accepted' => 'Debe aceptar el consentimiento para continuar.',
        ]);

        try {
            $service->submitTeacher($this->link->fresh(), [
                'name' => $this->name,
                'lastname' => $this->lastname,
                'dni' => $this->dni,
                'email' => $this->email,
                'phone' => $this->phone,
                'cellphone' => $this->cellphone,
                'address' => $this->address,
                'specialization' => $this->specialization,
                'title' => $this->title,
                'education_level' => $this->education_level,
                'hire_date' => $this->hire_date,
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
        <flux:heading size="xl">Ficha del docente</flux:heading>
        <flux:text class="mt-2">Complete sus datos. La información será revisada antes de registrarse.</flux:text>
        @if ($link)
            <flux:text class="mt-2">
                Año lectivo: {{ $link->year?->year_name }}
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
            <flux:callout.text>
                Su información fue recibida y quedará pendiente de revisión. Una vez aprobada, podrá ingresar con su número de cédula como usuario y la contraseña temporal formada por su cédula + passsword; al iniciar sesión deberá cambiarla.
            </flux:callout.text>
        </flux:callout>
    @else
        <form wire:submit="submit" class="space-y-6">
            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 space-y-4">
                <flux:heading size="lg">Datos personales</flux:heading>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <flux:input wire:model="lastname" label="Apellidos" required />
                    <flux:input wire:model="name" label="Nombres" required />
                    <flux:input wire:model="dni" label="Cédula / Pasaporte" required />
                    <flux:input wire:model="email" type="email" label="Correo" required />
                    <flux:input wire:model="cellphone" label="Celular (WhatsApp)" required />
                    <flux:input wire:model="phone" label="Teléfono (opcional)" />
                </div>
                <flux:input wire:model="address" label="Dirección" />
            </div>

            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 space-y-4">
                <flux:heading size="lg">Datos profesionales</flux:heading>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <flux:input
                        wire:model="specialization"
                        label="Especialización"
                        placeholder="Ej.: MATEMÁTICA, FÍSICA, QUÍMICA..."
                        description="Ejemplos: MATEMÁTICA, FÍSICA, QUÍMICA, BIOLOGÍA, INFORMÁTICA"
                        list="teacher-specializations"
                        required
                    />
                    <flux:input
                        wire:model="title"
                        label="Título profesional"
                        placeholder="Ej.: LICENCIADO EN CIENCIAS DE LA EDUCACIÓN"
                        description="Ejemplos: LICENCIADO EN CIENCIAS DE LA EDUCACIÓN, MÁSTER EN EDUCACIÓN Y CIENCIAS, DOCTOR EN CIENCIAS DE LA EDUCACIÓN"
                        list="teacher-professional-titles"
                        required
                    />
                    <flux:select wire:model="education_level" label="Nivel de educación" placeholder="Seleccione..." required>
                        @foreach ($educationLevels as $level)
                            <flux:select.option value="{{ $level }}">{{ $level }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="hire_date" type="date" label="Fecha de contratación (opcional)" />
                </div>
                <datalist id="teacher-specializations">
                    @foreach ($specializationSuggestions as $suggestion)
                        <option value="{{ $suggestion }}"></option>
                    @endforeach
                </datalist>
                <datalist id="teacher-professional-titles">
                    @foreach ($professionalTitleSuggestions as $suggestion)
                        <option value="{{ $suggestion }}"></option>
                    @endforeach
                </datalist>
            </div>

            <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 bg-white dark:bg-zinc-900 p-6 space-y-3">
                <flux:checkbox wire:model="consent_accepted" label="Autorizo el registro de estos datos para la gestión académica y comunicación institucional." />
                @error('consent_accepted') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('form') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('link') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('dni') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('email') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                @error('cellphone') <flux:text class="text-red-600 text-sm">{{ $message }}</flux:text> @enderror
                <flux:button type="submit" variant="primary" class="w-full">Enviar ficha</flux:button>
            </div>
        </form>
    @endif
</div>
