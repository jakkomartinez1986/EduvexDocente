
<?php

declare(strict_types=1);

use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Services\AcademicYearService;
use Flux\Flux;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Mis Estudiantes')] class extends Component
{
    use WithPagination;

    public string $search = '';

    public int $perPage = 15;

    public string $gradeName = '';

    public string $shiftName = '';

    public bool $found = false;

    public int $gradeId = 0;

    public int $toggleId = 0;

    public function mount(): void
    {
        $this->findTutorGrade();
    }

    protected function findTutorGrade(): void
    {
        $teacherId = auth()->user()->teacher?->id;
        $yearId = app(AcademicYearService::class)->getActiveYearId();

        $tutorSchedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->whereHas('subject', fn ($q) => $q->where('subject_name', 'like', '%Acompañamiento integral en el aula%'))
            ->with('grade.nivel.shift')
            ->first();

        if (! $tutorSchedule) {
            $this->found = false;

            return;
        }

        $this->gradeId = $tutorSchedule->grade_id;
        $this->gradeName = trim(($tutorSchedule->grade->grade_name ?? '').' / '.($tutorSchedule->grade->section ?? ''));
        $this->shiftName = $tutorSchedule->grade->nivel->shift->shift_name ?? '';
        $this->found = true;
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    public function confirmToggle(int $id): void
    {
        $this->toggleId = $id;
        $this->dispatch('showConfirm',
            message: 'Esta seguro de cambiar el estado de este estudiante?',
            eventName: 'execute-toggle-tutor-student',
            eventParams: []
        )->to('confirm-action');
    }

    #[On('execute-toggle-tutor-student')]
    public function executeToggleStudent(): void
    {
        $student = Student::find($this->toggleId);
        if ($student) {
            $this->toggleStatus($student);
        }
    }

    public function toggleStatus(Student $student): void
    {
        $user = $student->user;
        if ($user) {
            $user->status = $user->status === 1 ? 0 : 1;
            $user->save();

            Flux::toast(
                variant: 'success',
                text: "Estudiante {$user->fullname} ".($user->status === 1 ? 'activado' : 'desactivado').' correctamente.'
            );
        }
    }

    public function confirmActivateAll(): void
    {
        $this->dispatch('showConfirm',
            message: 'Esta seguro de activar a todos los estudiantes de este grado?',
            eventName: 'execute-activate-all',
            eventParams: []
        )->to('confirm-action');
    }

    #[On('execute-activate-all')]
    public function executeActivateAll(): void
    {
        $teacherId = auth()->user()->teacher?->id;
        $yearId = app(AcademicYearService::class)->getActiveYearId();

        $tutorSchedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->whereHas('subject', fn ($q) => $q->where('subject_name', 'like', '%Acompañamiento integral en el aula%'))
            ->first();

        if (! $tutorSchedule) {
            return;
        }

        $studentIds = StudentEnrollment::where('year_id', $yearId)
            ->where('grade_id', $tutorSchedule->grade_id)
            ->where('status', 'active')
            ->pluck('student_id');

        $count = Student::whereIn('id', $studentIds)
            ->whereHas('user', fn ($q) => $q->where('status', '!=', 1))
            ->count();

        Student::whereIn('id', $studentIds)
            ->whereHas('user', fn ($q) => $q->where('status', '!=', 1))
            ->each(fn ($student) => $student->user?->update(['status' => 1]));

        Flux::toast(
            variant: 'success',
            text: "{$count} estudiante(s) activado(s) correctamente."
        );
    }

    public function getRecordsProperty()
    {
        if (! $this->found) {
            return collect();
        }

        $teacherId = auth()->user()->teacher?->id;
        $yearId = app(AcademicYearService::class)->getActiveYearId();

        $tutorSchedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->whereHas('subject', fn ($q) => $q->where('subject_name', 'like', '%Acompañamiento integral en el aula%'))
            ->first();

        if (! $tutorSchedule) {
            return collect();
        }

        $gradeId = $tutorSchedule->grade_id;

        $studentIds = StudentEnrollment::where('year_id', $yearId)
            ->where('grade_id', $gradeId)
            ->where('status', 'active')
            ->pluck('student_id');

        $query = Student::query()
            ->with(['user', 'representatives.user'])
            ->whereIn('students.id', $studentIds);

        return $query
            ->when($this->search, fn ($q) => $q->where('student_code', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->search}%")
                    ->orWhere('lastname', 'like', "%{$this->search}%")
                    ->orWhere('dni', 'like', "%{$this->search}%")
                )
            )
            ->orderByRaw("COALESCE(NULLIF((SELECT u.lastname FROM users u WHERE u.id = students.user_id), ''), 'zzz')")
            ->paginate($this->perPage);
    }

    public function getStudentCount(): int
    {
        if (! $this->found) {
            return 0;
        }

        $teacherId = auth()->user()->teacher?->id;
        $yearId = app(AcademicYearService::class)->getActiveYearId();

        $tutorSchedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->whereHas('subject', fn ($q) => $q->where('subject_name', 'like', '%Acompañamiento integral en el aula%'))
            ->first();

        if (! $tutorSchedule) {
            return 0;
        }

        return StudentEnrollment::where('year_id', $yearId)
            ->where('grade_id', $tutorSchedule->grade_id)
            ->where('status', 'active')
            ->count();
    }
}; ?>

<div>
    <div class="flex items-center justify-between mb-6">
        <div>
            <flux:heading size="xl">{{ __('Mis Estudiantes') }}</flux:heading>
            <flux:text variant="subtle" class="mt-1">{{ __('Estudiantes del grado tutorado') }}</flux:text>
        </div>
        @if($found)
            <div class="flex gap-2">
                <flux:button href="{{ route('system.identity.students.import', $gradeId) }}" wire:navigate variant="outline" icon="arrow-up-tray">
                    {{ __('Importar') }}
                </flux:button>
                <flux:button wire:click="confirmActivateAll" icon="check-badge" variant="primary">
                    {{ __('Activar todos') }}
                </flux:button>
            </div>
        @endif
    </div>

    <nav class="mb-6 flex items-center gap-2 text-sm text-zinc-500 dark:text-zinc-400" aria-label="Breadcrumb">
        <a href="{{ route('dashboard') }}" wire:navigate class="hover:text-zinc-700 dark:hover:text-zinc-300 transition">{{ __('Dashboard') }}</a>
        <span>/</span>
        <span class="text-zinc-900 dark:text-zinc-100 font-medium">{{ __('Mis Estudiantes') }}</span>
    </nav>

    @if($found)
        {{-- Grade Info --}}
        <div class="flex items-center gap-4 mb-6 px-5 py-4 bg-fuchsia-50 dark:bg-fuchsia-900/20 border border-fuchsia-200 dark:border-fuchsia-800 rounded-xl">
            <div class="flex items-center gap-3">
                <div class="flex items-center justify-center w-10 h-10 rounded-xl bg-fuchsia-100 dark:bg-fuchsia-900/40">
                    <flux:icon.academic-cap class="size-5 text-fuchsia-600 dark:text-fuchsia-400" />
                </div>
                <div>
                    <h2 class="text-lg font-bold text-zinc-900 dark:text-zinc-100">{{ $gradeName }}</h2>
                    <div class="flex items-center gap-3 text-sm text-zinc-600 dark:text-zinc-400">
                        @if($shiftName)
                            <span>{{ $shiftName }}</span>
                        @endif
                        <span>{{ $this->getStudentCount() }} {{ __('estudiantes matriculados') }}</span>
                    </div>
                </div>
            </div>
        </div>

        {{-- Search --}}
        <div class="flex flex-col sm:flex-row items-start sm:items-center gap-3 mb-6">
            <div class="w-full sm:w-96">
                <flux:input wire:model.live.debounce="search" :placeholder="__('Buscar por codigo, nombre, apellido o DNI...')" icon="magnifying-glass" />
            </div>
        </div>

        {{-- Table --}}
        <div>
            <div class="overflow-x-auto rounded-xl border border-zinc-200 dark:border-zinc-700">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-zinc-200 dark:border-zinc-700 bg-zinc-50 dark:bg-zinc-800/50">
                            <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-400">{{ __('Codigo') }}</th>
                            <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-400">{{ __('Nombre') }}</th>
                            <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-400">{{ __('Representantes') }}</th>
                            <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-400">{{ __('DNI') }}</th>
                            <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-400">{{ __('Email') }}</th>
                            <th class="px-4 py-3 text-left font-medium text-zinc-600 dark:text-zinc-400">{{ __('Fecha Nac.') }}</th>
                            <th class="px-4 py-3 text-center font-medium text-zinc-600 dark:text-zinc-400">{{ __('Estado') }}</th>
                            <th class="px-4 py-3 text-right font-medium text-zinc-600 dark:text-zinc-400">{{ __('Acciones') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-zinc-200 dark:divide-zinc-700">
                        @forelse ($this->records as $student)
                            <tr class="hover:bg-zinc-50 dark:hover:bg-zinc-800/50 transition">
                                <td class="px-4 py-3"><flux:badge color="blue">{{ $student->student_code }}</flux:badge></td>
                                <td class="px-4 py-3 font-medium text-zinc-900 dark:text-zinc-100">{{ $student->user?->fullname ?? '-' }}</td>
                                <td class="px-4 py-3">
                                    <div class="space-y-1">
                                        @forelse ($student->representatives as $representative)
                                            <div>
                                                <span class="block text-xs font-medium text-zinc-900 dark:text-zinc-100">{{ $representative->user?->fullname ?? '-' }}</span>
                                                @if ($representative->user?->cellphone)
                                                    <span class="block text-[11px] text-zinc-500 dark:text-zinc-400">{{ $representative->user->cellphone }}</span>
                                                @endif
                                            </div>
                                        @empty
                                            <span class="inline-flex rounded-full bg-red-50 px-2 py-1 text-xs font-medium text-red-700 dark:bg-red-900/30 dark:text-red-400">{{ __('rep / no registrado') }}</span>
                                        @endforelse
                                    </div>
                                </td>
                                <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">{{ $student->user?->dni }}</td>
                                <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">{{ $student->user?->email }}</td>
                                <td class="px-4 py-3 text-zinc-700 dark:text-zinc-300">{{ $student->birth_date?->format('d/m/Y') ?? '-' }}</td>
                                <td class="px-4 py-3 text-center">
                                    <button wire:click="confirmToggle({{ $student->id }})"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium cursor-pointer transition
                                                {{ $student->user?->status === 1
                                                    ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400 hover:bg-emerald-100'
                                                    : 'bg-red-50 text-red-700 dark:bg-red-900/30 dark:text-red-400 hover:bg-red-100' }}">
                                        <span class="w-1.5 h-1.5 rounded-full {{ $student->user?->status === 1 ? 'bg-emerald-500' : 'bg-red-500' }}"></span>
                                        {{ $student->user?->status === 1 ? __('Activo') : __('Inactivo') }}
                                    </button>
                                </td>
                                <td class="px-4 py-3 text-right">
                                    <flux:button href="{{ route('system.identity.students.show', $student->id) }}" wire:navigate size="sm" variant="ghost" icon="eye">
                                        {{ __('Ver') }}
                                    </flux:button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-4 py-16 text-center">
                                    <flux:icon.academic-cap class="mx-auto mb-3 size-10 text-zinc-300 dark:text-zinc-600" />
                                    <flux:text variant="subtle" class="text-sm">{{ __('No se encontraron estudiantes en este grado.') }}</flux:text>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="mt-4">{{ $this->records->links() }}</div>
        </div>
    @else
        <div class="text-center py-16 text-zinc-400 rounded-xl border border-zinc-200 dark:border-zinc-700">
            <flux:icon.academic-cap class="mx-auto mb-4 size-12 text-zinc-300 dark:text-zinc-600" />
            <p class="text-base font-semibold">{{ __('No se encontró asignación de tutoría') }}</p>
            <p class="text-sm text-zinc-400 mt-1">{{ __('No se encontró una asignatura de Acompañamiento integral en el aula asociada a su usuario.') }}</p>
        </div>
    @endif

    <livewire:confirm-action />
</div>
