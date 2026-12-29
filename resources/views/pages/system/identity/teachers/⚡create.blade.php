<?php

declare(strict_types=1);

use App\Models\Identity\Users\Teacher;
use App\Models\Security\Authorizations\Role;
use App\Models\User;
use Flux\Flux;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Title('Crear Docente')] class extends Component {
    public string $name = '';
    public string $lastname = '';
    public string $dni = '';
    public string $phone = '';
    public string $cellphone = '';
    public string $address = '';
    public string $email = '';
    public string $password = '';
    public string $password_confirmation = '';
    public int $status = 0;

    public ?string $specialization = null;
    public ?string $title = null;
    public ?string $education_level = null;
    public ?string $hire_date = null;

    public ?array $savedCredentials = null;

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

    protected function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'string', 'max:10', 'unique:users,dni'],
            'phone' => ['nullable', 'string', 'max:20'],
            'cellphone' => ['nullable', 'string', 'max:20'],
            'address' => ['nullable', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'status' => ['required', 'integer', 'in:0,1'],
            'specialization' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'education_level' => ['required', 'string', 'in:SUPERIOR,POSGRADO,DOCTORADO'],
            'hire_date' => ['nullable', 'date'],
        ];
    }

    protected function validationAttributes(): array
    {
        return [
            'name' => 'nombre',
            'lastname' => 'apellido',
            'dni' => 'DNI',
            'email' => 'email',
            'password' => 'contrasena',
            'specialization' => 'especialización',
            'title' => 'título profesional',
            'education_level' => 'nivel de educación',
        ];
    }

    protected function generateTeacherCode(): string
    {
        $lastTeacher = Teacher::orderBy('id', 'desc')->first();
        $nextNumber = $lastTeacher ? $lastTeacher->id + 1 : 1;
        return 'DOC-' . str_pad((string) $nextNumber, 4, '0', STR_PAD_LEFT);
    }

    public function save(): void
    {
        $this->validate();

        DB::transaction(function (): void {
            $user = User::create([
                'name' => $this->name,
                'lastname' => $this->lastname,
                'dni' => $this->dni,
                'phone' => $this->phone,
                'cellphone' => $this->cellphone,
                'address' => $this->address,
                'email' => $this->email,
                'password' => $this->password,
                'status' => $this->status,
                'must_change_password' => true,
            ]);

            Teacher::create([
                'user_id' => $user->id,
                'teacher_code' => $this->generateTeacherCode(),
                'specialization' => mb_strtoupper(trim((string) $this->specialization)),
                'title' => mb_strtoupper(trim((string) $this->title)),
                'education_level' => mb_strtoupper(trim((string) $this->education_level)),
                'hire_date' => $this->hire_date ?: null,
            ]);

            $teacherRole = Role::firstOrCreate(
                ['name' => 'DOCENTE', 'guard_name' => 'web'],
                ['description' => 'Docente']
            );
            $user->assignRole($teacherRole);
        });

        $this->savedCredentials = [
            'dni' => $this->dni,
            'password' => $this->password,
        ];

        Flux::toast(variant: 'success', text: __('Docente creado correctamente. Use las credenciales mostradas para ingresar y cambiar la contraseña.'));
    }
}; ?>

<div>
    <div class="flex items-center justify-between mb-6">
        <div>
            <flux:heading size="xl">{{ __('Crear Docente') }}</flux:heading>
            <flux:text variant="subtle" class="mt-1">{{ __('Registrar un nuevo docente en el sistema') }}</flux:text>
        </div>
        <flux:button href="{{ route('system.identity.teachers.index') }}" wire:navigate variant="ghost">
            <flux:icon.arrow-left /> {{ __('Volver') }}
        </flux:button>
    </div>

    <nav class="mb-6 flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:text-zinc-700 dark:hover:text-zinc-300 transition">{{ __('Dashboard') }}</a>
        <span>/</span>
        <a href="{{ route('system.identity.teachers.index') }}" wire:navigate class="hover:text-zinc-700 dark:hover:text-zinc-300 transition">{{ __('Docentes') }}</a>
        <span>/</span>
        <span class="text-zinc-900 dark:text-zinc-100 font-medium">{{ __('Crear') }}</span>
    </nav>

    @if ($savedCredentials)
        <flux:callout variant="success" icon="check-circle" class="mb-6 max-w-3xl">
            <flux:callout.heading>{{ __('Docente registrado correctamente') }}</flux:callout.heading>
            <flux:callout.text>
                <div class="space-y-2">
                    <p>{{ __('Entregue estas credenciales al docente. Al iniciar sesión deberá cambiar la contraseña:') }}</p>
                    <div class="rounded-lg bg-white dark:bg-zinc-900 p-3 font-mono text-sm space-y-1">
                        <div><strong>{{ __('Usuario (número de cédula):') }}</strong> {{ $savedCredentials['dni'] }}</div>
                        <div><strong>{{ __('Contraseña temporal:') }}</strong> {{ $savedCredentials['password'] }}</div>
                    </div>
                    <p class="text-xs">{{ __('Formato por defecto: número de cédula + passsword (ej.: 1721583092passsword).') }}</p>
                    <flux:button href="{{ route('system.identity.teachers.index') }}" wire:navigate variant="primary" size="sm" class="mt-2">
                        {{ __('Ir al listado de docentes') }}
                    </flux:button>
                </div>
            </flux:callout.text>
        </flux:callout>
    @endif

    <form wire:submit="save" class="space-y-6 max-w-3xl">
        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-6">
            <flux:heading size="md" class="mb-4">{{ __('Informacion Personal') }}</flux:heading>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:field>
                    <flux:label>{{ __('Nombre') }} *</flux:label>
                    <flux:input wire:model="name" placeholder="NOMBRE" />
                    @error('name') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Apellido') }} *</flux:label>
                    <flux:input wire:model="lastname" placeholder="APELLIDO" />
                    @error('lastname') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('DNI') }} *</flux:label>
                    <flux:input wire:model="dni" placeholder="1721583092" maxlength="10" />
                    @error('dni') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Email') }} *</flux:label>
                    <flux:input wire:model="email" type="email" placeholder="correo@ejemplo.com" />
                    @error('email') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Telefono') }}</flux:label>
                    <flux:input wire:model="phone" placeholder="022345678" />
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Celular') }}</flux:label>
                    <flux:input wire:model="cellphone" placeholder="0991234567" />
                </flux:field>
            </div>
            <flux:field>
                <flux:label>{{ __('Direccion') }}</flux:label>
                <flux:input wire:model="address" placeholder="{{ __('Direccion completa') }}" />
            </flux:field>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:field>
                    <flux:label>{{ __('Contrasena') }} *</flux:label>
                    <flux:input wire:model="password" type="password" placeholder="{{ __('Minimo 8 caracteres') }}" />
                    @error('password') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Confirmar Contrasena') }} *</flux:label>
                    <flux:input wire:model="password_confirmation" type="password" placeholder="{{ __('Repetir contrasena') }}" />
                </flux:field>
            </div>
            <flux:field>
                <flux:label>{{ __('Estado') }}</flux:label>
                <flux:radio.group wire:model="status" layout="row">
                    <flux:radio value="1">{{ __('Activo') }}</flux:radio>
                    <flux:radio value="0">{{ __('Inactivo') }}</flux:radio>
                </flux:radio.group>
            </flux:field>
        </div>

        <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-6">
            <flux:heading size="md" class="mb-4">{{ __('Informacion Docente') }}</flux:heading>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <flux:field>
                    <flux:label>{{ __('Especialización') }} *</flux:label>
                    <flux:input
                        wire:model="specialization"
                        placeholder="Ej.: MATEMÁTICA, FÍSICA, QUÍMICA..."
                        description="Ejemplos: MATEMÁTICA, FÍSICA, QUÍMICA, BIOLOGÍA, INFORMÁTICA"
                        list="teacher-specializations"
                    />
                    @error('specialization') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Título Profesional') }} *</flux:label>
                    <flux:input
                        wire:model="title"
                        placeholder="Ej.: LICENCIADO EN CIENCIAS DE LA EDUCACIÓN"
                        description="LICENCIADO (Licenciado en Ciencias de la Educación), MÁSTER (Máster en Educación y Ciencias), DOCTOR (Doctor en Ciencias de la Educación)"
                        list="teacher-professional-titles"
                    />
                    @error('title') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Nivel de Educación') }} *</flux:label>
                    <flux:select wire:model="education_level" placeholder="Seleccione...">
                        @foreach ($educationLevels as $level)
                            <flux:select.option value="{{ $level }}">{{ $level }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    @error('education_level') <flux:description class="text-red-500">{{ $message }}</flux:description> @enderror
                </flux:field>
                <flux:field>
                    <flux:label>{{ __('Fecha de Ingreso') }}</flux:label>
                    <flux:input wire:model="hire_date" type="date" />
                </flux:field>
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

        <div class="flex gap-3">
            <flux:button type="submit" variant="primary" wire:loading.attr="disabled">{{ __('Guardar Docente') }}</flux:button>
            <flux:button href="{{ route('system.identity.teachers.index') }}" wire:navigate variant="ghost">{{ __('Cancelar') }}</flux:button>
        </div>
    </form>
</div>
