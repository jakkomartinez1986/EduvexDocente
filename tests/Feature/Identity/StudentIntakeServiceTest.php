<?php

use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Services\Identity\StudentIntakeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Role::firstOrCreate(['name' => 'ESTUDIANTE', 'guard_name' => 'web'], ['description' => 'Estudiante']);
    Role::firstOrCreate(['name' => 'REPRESENTANTE', 'guard_name' => 'web'], ['description' => 'Representante']);
    Role::firstOrCreate(['name' => 'DOCENTE', 'guard_name' => 'web'], ['description' => 'Docente']);
});

function validEcuadorDni(string $seed = '171003406'): string
{
    $digits = array_map('intval', str_split($seed));
    $weights = [2, 1, 2, 1, 2, 1, 2, 1, 2];
    $sum = 0;
    foreach ($digits as $i => $digit) {
        $product = $digit * $weights[$i];
        $sum += $product >= 10 ? $product - 9 : $product;
    }
    $check = (10 - ($sum % 10)) % 10;

    return $seed.$check;
}

it('creates a pending student submission and approves it creating user student and enrollment', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $service = app(StudentIntakeService::class);

    ['link' => $link] = $service->createLink($grade->id, $year->id, 'student', $reviewer->id);

    $dni = validEcuadorDni();
    $submission = $service->submitStudent($link, [
        'name' => 'Juan',
        'lastname' => 'Perez',
        'dni' => $dni,
        'email' => '',
        'phone' => '',
        'cellphone' => '0991234567',
        'address' => 'Quito',
        'birth_date' => '2012-01-15',
        'blood_type' => 'O+',
        'emergency_contact' => 'Mama',
        'medical_info' => '',
        'consent_version' => 'v1',
    ], '127.0.0.1');

    expect($submission->status)->toBe('pending')
        ->and($submission->action)->toBe('create');

    $approved = $service->approve($submission, $reviewer->id, 'ok');

    expect($approved->status)->toBe('approved')
        ->and($approved->applied_action)->toBe('created');

    $user = User::query()->where('dni', $dni)->first();
    expect($user)->not->toBeNull();
    expect($user->hasRole('ESTUDIANTE'))->toBeTrue();
    expect($user->must_change_password)->toBeTrue();

    $student = Student::query()->where('user_id', $user->id)->first();
    expect($student)->not->toBeNull();

    $enrollment = StudentEnrollment::query()
        ->where('student_id', $student->id)
        ->where('grade_id', $grade->id)
        ->where('year_id', $year->id)
        ->first();

    expect($enrollment)->not->toBeNull()
        ->and($enrollment->status)->toBe('active');
});

it('keeps dni immutable on student update approval', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $service = app(StudentIntakeService::class);

    $dni = validEcuadorDni('171003405');
    $user = User::factory()->create([
        'name' => 'OLD',
        'lastname' => 'NAME',
        'dni' => $dni,
        'email' => 'old@example.com',
        'cellphone' => '0991111111',
    ]);
    $user->assignRole('ESTUDIANTE');

    $student = Student::factory()->create([
        'user_id' => $user->id,
        'birth_date' => '2012-01-15',
    ]);
    StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $grade->id,
        'year_id' => $year->id,
        'status' => 'active',
    ]);

    ['link' => $link] = $service->createLink($grade->id, $year->id, 'student', $reviewer->id);

    $submission = $service->submitStudent($link, [
        'name' => 'Nuevo',
        'lastname' => 'Nombre',
        'dni' => $dni,
        'email' => 'nuevo@example.com',
        'phone' => '',
        'cellphone' => '0992222222',
        'address' => 'Nueva direccion',
        'birth_date' => '2012-01-15',
        'blood_type' => 'A+',
        'emergency_contact' => 'Papa',
        'medical_info' => 'Ninguna',
        'consent_version' => 'v1',
    ], '127.0.0.1');

    expect($submission->action)->toBe('update');

    $service->approve($submission, $reviewer->id);

    $user->refresh();
    $student->refresh();

    expect($user->dni)->toBe($dni)
        ->and($user->name)->toBe('NUEVO')
        ->and($user->email)->toBe('nuevo@example.com')
        ->and($student->blood_type)->toBe('A+');
});

it('rejects invalid ecuadorian dni but allows foreign dni format', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $service = app(StudentIntakeService::class);
    ['link' => $link] = $service->createLink($grade->id, $year->id, 'student', $reviewer->id);

    expect(fn () => $service->submitStudent($link, [
        'name' => 'Bad',
        'lastname' => 'Dni',
        'dni' => '0123456789',
        'email' => '',
        'phone' => '',
        'cellphone' => '0991234567',
        'address' => '',
        'birth_date' => '2012-01-15',
        'blood_type' => '',
        'emergency_contact' => '',
        'medical_info' => '',
        'consent_version' => 'v1',
    ], '127.0.0.1'))->toThrow(ValidationException::class);

    $submission = $service->submitStudent($link, [
        'name' => 'Fore',
        'lastname' => 'Ign',
        'dni' => 'E1234567',
        'email' => '',
        'phone' => '',
        'cellphone' => '0991234567',
        'address' => '',
        'birth_date' => '2012-01-15',
        'blood_type' => '',
        'emergency_contact' => '',
        'medical_info' => '',
        'consent_version' => 'v1',
    ], '127.0.0.1');

    expect($submission->student_dni)->toBe('E1234567');
});

it('matches representative forms to enrolled students by dni and requires an email', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $studentDni = validEcuadorDni('171003407');
    $studentUser = User::factory()->create(['dni' => $studentDni]);
    $studentUser->assignRole('ESTUDIANTE');
    $student = Student::factory()->create([
        'user_id' => $studentUser->id,
        'birth_date' => '2012-01-15',
    ]);

    StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $grade->id,
        'year_id' => $year->id,
        'status' => 'active',
    ]);

    $service = app(StudentIntakeService::class);
    ['link' => $link] = $service->createLink($grade->id, $year->id, 'representative', $reviewer->id);
    $input = [
        'name' => 'Maria',
        'lastname' => 'Perez',
        'dni' => validEcuadorDni('171003408'),
        'email' => '',
        'phone' => '',
        'cellphone' => '0991234567',
        'address' => '',
        'relationship' => 'Madre',
        'occupation' => '',
        'work_phone' => '',
        'student_dni' => $studentDni,
        'consent_version' => 'v1',
    ];

    expect(fn () => $service->submitRepresentative($link, $input, '127.0.0.1'))
        ->toThrow(ValidationException::class);

    $input['email'] = 'maria.perez@example.com';
    $submission = $service->submitRepresentative($link, $input, '127.0.0.1');

    expect($submission->matched_student_id)->toBe($student->id)
        ->and($submission->student_birth_date)->toBeNull();
});

it('blocks submissions when link is expired or revoked', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $service = app(StudentIntakeService::class);

    ['link' => $expired] = $service->createLink($grade->id, $year->id, 'student', $reviewer->id, now()->subMinute());
    ['link' => $revoked] = $service->createLink($grade->id, $year->id, 'student', $reviewer->id, now()->addDay());
    $service->revokeLink($revoked);

    $payload = [
        'name' => 'Juan', 'lastname' => 'Perez', 'dni' => validEcuadorDni('171003404'), 'email' => '', 'phone' => '', 'cellphone' => '0991234567',
        'address' => '', 'birth_date' => '2012-01-15', 'blood_type' => '', 'emergency_contact' => '', 'medical_info' => '', 'consent_version' => 'v1',
    ];

    expect(fn () => $service->submitStudent($expired, $payload, '127.0.0.1'))->toThrow(ValidationException::class);
    expect(fn () => $service->submitStudent($revoked, $payload, '127.0.0.1'))->toThrow(ValidationException::class);
});

it('creates a pending teacher submission and approves it creating user teacher with docente role', function (): void {
    $grade = Grade::factory()->create();
    $year = ScolarYear::factory()->create();
    $reviewer = User::factory()->create();
    $service = app(StudentIntakeService::class);

    ['link' => $link] = $service->createLink($grade->id, $year->id, 'teacher', $reviewer->id);
    $dni = validEcuadorDni('171003409');

    $submission = $service->submitTeacher($link, [
        'name' => 'Ana',
        'lastname' => 'Torres',
        'dni' => $dni,
        'email' => 'ana.torres@example.com',
        'phone' => '',
        'cellphone' => '0991234567',
        'address' => 'Quito',
        'specialization' => 'Informática',
        'title' => 'Ingeniera',
        'education_level' => 'Tercer nivel',
        'hire_date' => '2026-01-15',
        'consent_version' => 'v1',
    ], '127.0.0.1');

    expect($submission->status)->toBe('pending')
        ->and($submission->action)->toBe('create')
        ->and($submission->teacher_dni)->toBe($dni);

    $approved = $service->approve($submission, $reviewer->id, 'ok');

    expect($approved->status)->toBe('approved')
        ->and($approved->applied_action)->toBe('created')
        ->and($approved->matched_teacher_id)->not->toBeNull();

    $user = User::query()->where('dni', $dni)->firstOrFail();
    expect($user->hasRole('DOCENTE'))->toBeTrue()
        ->and($user->must_change_password)->toBeTrue();

    $teacher = Teacher::query()->where('user_id', $user->id)->firstOrFail();
    expect($teacher->specialization)->toBe('Informática')
        ->and($teacher->title)->toBe('Ingeniera')
        ->and($teacher->education_level)->toBe('Tercer nivel')
        ->and($teacher->hire_date?->format('Y-m-d'))->toBe('2026-01-15')
        ->and($teacher->teacher_code)->toStartWith('DOC-');
});
