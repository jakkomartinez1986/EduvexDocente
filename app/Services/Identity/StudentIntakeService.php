<?php

namespace App\Services\Identity;

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Models\Identity\Intake\StudentIntakeSubmission;
use App\Models\Identity\Users\Representative;
use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Rules\EcuadorianPhone;
use App\Rules\FlexibleDni;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StudentIntakeService
{
    /**
     * @return array{link: StudentIntakeLink, token: string}
     */
    /**
     * @return array{link: StudentIntakeLink, token: string}
     */
    public function createLink(int $gradeId, int $yearId, string $type, ?int $createdBy = null, ?CarbonInterface $expiresAt = null, ?int $maxUses = null): array
    {
        $plainToken = Str::random(48);

        $link = StudentIntakeLink::create([
            'grade_id' => $gradeId,
            'year_id' => $yearId,
            'type' => $type,
            'token_hash' => hash('sha256', $plainToken),
            'expires_at' => $expiresAt,
            'max_uses' => $maxUses,
            'uses_count' => 0,
            'is_revoked' => false,
            'created_by' => $createdBy,
        ]);

        return ['link' => $link, 'token' => $plainToken];
    }

    public function findUsableLinkByPlainToken(string $token): ?StudentIntakeLink
    {
        $link = StudentIntakeLink::query()
            ->where('token_hash', hash('sha256', $token))
            ->first();

        if (! $link || ! $link->isUsable()) {
            return null;
        }

        return $link;
    }

    public function revokeLink(StudentIntakeLink $link): StudentIntakeLink
    {
        $link->forceFill(['is_revoked' => true])->save();

        return $link->fresh();
    }

    public function activateLink(StudentIntakeLink $link, ?CarbonInterface $expiresAt = null, ?int $maxUses = null): StudentIntakeLink
    {
        $link->forceFill([
            'is_revoked' => false,
            'expires_at' => $expiresAt,
            'max_uses' => $maxUses,
        ])->save();

        return $link->fresh();
    }

    /**
     * @return array{link: StudentIntakeLink, token: string}
     */
    public function regenerateLink(StudentIntakeLink $link): array
    {
        $plainToken = Str::random(48);

        $link->forceFill([
            'token_hash' => hash('sha256', $plainToken),
            'is_revoked' => false,
        ])->save();

        return ['link' => $link->fresh(), 'token' => $plainToken];
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function submitStudent(StudentIntakeLink $link, array $input, ?string $ip = null): StudentIntakeSubmission
    {
        $this->assertLinkUsable($link);
        $this->assertLinkType($link, 'student');

        $payload = $this->normalizeStudentPayload($input);
        $this->validateStudentPayload($payload, $link);

        $matchedStudent = $this->matchStudentInContext($payload['dni'], $payload['birth_date'], $link->grade_id, $link->year_id);
        $action = $matchedStudent ? 'update' : 'create';
        $diff = $matchedStudent ? $this->studentDiff($matchedStudent, $payload) : null;

        $submission = StudentIntakeSubmission::create([
            'student_intake_link_id' => $link->id,
            'grade_id' => $link->grade_id,
            'year_id' => $link->year_id,
            'type' => 'student',
            'status' => 'pending',
            'action' => $action,
            'student_dni' => $payload['dni'],
            'student_birth_date' => $payload['birth_date'],
            'matched_student_id' => $matchedStudent?->id,
            'matched_student_user_id' => $matchedStudent?->user_id,
            'payload' => $payload,
            'diff' => $diff,
            'consent_accepted' => true,
            'consent_version' => (string) ($input['consent_version'] ?? 'v1'),
            'consent_accepted_at' => now(),
            'consent_ip' => $ip,
        ]);

        $link->increment('uses_count');
        $link->forceFill(['last_used_at' => now()])->save();

        return $submission;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function submitRepresentative(StudentIntakeLink $link, array $input, ?string $ip = null): StudentIntakeSubmission
    {
        $this->assertLinkUsable($link);
        $this->assertLinkType($link, 'representative');

        $payload = $this->normalizeRepresentativePayload($input);
        $this->validateRepresentativePayload($payload, $link);

        $student = $this->matchStudentByDniInContext($payload['student_dni'], $link->grade_id, $link->year_id);
        if (! $student) {
            throw ValidationException::withMessages([
                'student_dni' => 'No se pudo confirmar al estudiante en este curso y año. Verifique la cédula.',
            ]);
        }

        $representativeUser = User::query()->where('dni', $payload['dni'])->first();
        $representative = $representativeUser
            ? Representative::query()->where('user_id', $representativeUser->id)->where('student_id', $student->id)->first()
            : null;

        $action = $representative ? 'update' : 'create';
        $diff = $representative ? $this->representativeDiff($representative, $payload) : null;

        $submission = StudentIntakeSubmission::create([
            'student_intake_link_id' => $link->id,
            'grade_id' => $link->grade_id,
            'year_id' => $link->year_id,
            'type' => 'representative',
            'status' => 'pending',
            'action' => $action,
            'student_dni' => $payload['student_dni'],
            'student_birth_date' => null,
            'matched_student_id' => $student->id,
            'matched_student_user_id' => $student->user_id,
            'representative_dni' => $payload['dni'],
            'matched_representative_id' => $representative?->id,
            'matched_representative_user_id' => $representativeUser?->id,
            'payload' => $payload,
            'diff' => $diff,
            'consent_accepted' => true,
            'consent_version' => (string) ($input['consent_version'] ?? 'v1'),
            'consent_accepted_at' => now(),
            'consent_ip' => $ip,
        ]);

        $link->increment('uses_count');
        $link->forceFill(['last_used_at' => now()])->save();

        return $submission;
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function submitTeacher(StudentIntakeLink $link, array $input, ?string $ip = null): StudentIntakeSubmission
    {
        $this->assertLinkUsable($link);
        $this->assertLinkType($link, 'teacher');

        $payload = $this->normalizeTeacherPayload($input);
        $this->validateTeacherPayload($payload, $link);

        $user = User::query()->where('dni', $payload['dni'])->first();
        $teacher = $user ? Teacher::query()->where('user_id', $user->id)->first() : null;
        $action = $teacher ? 'update' : 'create';
        $diff = $teacher ? $this->teacherDiff($teacher, $payload) : null;

        $submission = StudentIntakeSubmission::create([
            'student_intake_link_id' => $link->id,
            'grade_id' => $link->grade_id,
            'year_id' => $link->year_id,
            'type' => 'teacher',
            'status' => 'pending',
            'action' => $action,
            'teacher_dni' => $payload['dni'],
            'matched_teacher_id' => $teacher?->id,
            'matched_teacher_user_id' => $user?->id,
            'payload' => $payload,
            'diff' => $diff,
            'consent_accepted' => true,
            'consent_version' => (string) ($input['consent_version'] ?? 'v1'),
            'consent_accepted_at' => now(),
            'consent_ip' => $ip,
        ]);

        $link->increment('uses_count');
        $link->forceFill(['last_used_at' => now()])->save();

        return $submission;
    }

    public function approve(StudentIntakeSubmission $submission, int $reviewerId, ?string $notes = null): StudentIntakeSubmission
    {
        if (! $submission->isPending()) {
            return $submission;
        }

        return DB::transaction(function () use ($submission, $reviewerId, $notes): StudentIntakeSubmission {
            $locked = StudentIntakeSubmission::query()->whereKey($submission->id)->lockForUpdate()->firstOrFail();
            if (! $locked->isPending()) {
                return $locked;
            }

            $applied = match ($locked->type) {
                'student' => $this->applyStudentSubmission($locked),
                'representative' => $this->applyRepresentativeSubmission($locked),
                'teacher' => $this->applyTeacherSubmission($locked),
                default => throw ValidationException::withMessages(['type' => 'Tipo de ficha no soportado.']),
            };

            $locked->forceFill([
                'status' => 'approved',
                'reviewed_by' => $reviewerId,
                'reviewed_at' => now(),
                'review_notes' => $notes,
                'applied_action' => $applied,
                'matched_student_id' => $locked->matched_student_id,
                'matched_student_user_id' => $locked->matched_student_user_id,
                'matched_representative_id' => $locked->matched_representative_id,
                'matched_representative_user_id' => $locked->matched_representative_user_id,
                'matched_teacher_id' => $locked->matched_teacher_id,
                'matched_teacher_user_id' => $locked->matched_teacher_user_id,
            ])->save();

            return $locked->fresh();
        });
    }

    public function reject(StudentIntakeSubmission $submission, int $reviewerId, string $notes): StudentIntakeSubmission
    {
        if (! $submission->isPending()) {
            return $submission;
        }

        $submission->forceFill([
            'status' => 'rejected',
            'reviewed_by' => $reviewerId,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ])->save();

        return $submission->fresh();
    }

    private function applyStudentSubmission(StudentIntakeSubmission $submission): string
    {
        $payload = $submission->payload;
        $student = $submission->matched_student_id ? Student::query()->find($submission->matched_student_id) : null;
        $user = ($student !== null ? $student->user : null) ?? User::query()->where('dni', $payload['dni'])->first();
        if ($student !== null && $student->user === null && $user instanceof User) {
            // matched by dni fallback
        }

        if ($user) {
            $this->assertUserNotConflicting($user, $payload['dni']);
            $user->fill([
                'name' => $payload['name'],
                'lastname' => $payload['lastname'],
                'email' => $payload['email'] ?: $user->email,
                'phone' => $payload['phone'] ?: null,
                'cellphone' => $payload['cellphone'] ?: null,
                'address' => $payload['address'] ?: null,
            ]);
            if (! $user->dni) {
                $user->dni = $payload['dni'];
            }
            $user->save();
            $applied = 'updated';
        } else {
            $user = User::create([
                'name' => $payload['name'],
                'lastname' => $payload['lastname'],
                'dni' => $payload['dni'],
                'email' => $payload['email'] ?: $this->provisionalEmail($payload['name'], $payload['lastname'], $payload['dni'], 'estudiante'),
                'phone' => $payload['phone'] ?: null,
                'cellphone' => $payload['cellphone'] ?: null,
                'address' => $payload['address'] ?: null,
                'password' => UserPasswordResetService::defaultPasswordFor($payload['dni']),
                'status' => 1,
                'must_change_password' => true,
            ]);
            $user->assignRole('ESTUDIANTE');
            $applied = 'created';
        }

        if (! $student) {
            $student = Student::query()->where('user_id', $user->id)->first();
        }

        if ($student) {
            $student->update([
                'birth_date' => $payload['birth_date'],
                'blood_type' => $payload['blood_type'] ?: null,
                'emergency_contact' => $payload['emergency_contact'] ?: null,
                'medical_info' => $payload['medical_info'] ?: null,
            ]);
            $applied = 'updated';
        } else {
            $student = Student::create([
                'user_id' => $user->id,
                'student_code' => $this->nextStudentCode(),
                'birth_date' => $payload['birth_date'],
                'blood_type' => $payload['blood_type'] ?: null,
                'emergency_contact' => $payload['emergency_contact'] ?: null,
                'medical_info' => $payload['medical_info'] ?: null,
                'enrollment_date' => now()->toDateString(),
            ]);
            $applied = 'created';
        }

        $this->upsertEnrollment($student->id, $submission->grade_id, $submission->year_id);

        $submission->matched_student_id = $student->id;
        $submission->matched_student_user_id = $user->id;

        return $applied;
    }

    private function applyRepresentativeSubmission(StudentIntakeSubmission $submission): string
    {
        $payload = $submission->payload;
        $student = Student::query()->findOrFail($submission->matched_student_id);

        $user = $submission->matched_representative_user_id
            ? User::query()->find($submission->matched_representative_user_id)
            : User::query()->where('dni', $payload['dni'])->first();

        if ($user) {
            $user->fill([
                'name' => $payload['name'],
                'lastname' => $payload['lastname'],
                'email' => $payload['email'] ?: $user->email,
                'phone' => $payload['phone'] ?: null,
                'cellphone' => $payload['cellphone'] ?: null,
                'address' => $payload['address'] ?: null,
            ]);
            if (! $user->dni) {
                $user->dni = $payload['dni'];
            }
            $user->save();
            $applied = 'updated';
        } else {
            $user = User::create([
                'name' => $payload['name'],
                'lastname' => $payload['lastname'],
                'dni' => $payload['dni'],
                'email' => $payload['email'] ?: $this->provisionalEmail($payload['name'], $payload['lastname'], $payload['dni'], 'representante'),
                'phone' => $payload['phone'] ?: null,
                'cellphone' => $payload['cellphone'] ?: null,
                'address' => $payload['address'] ?: null,
                'password' => UserPasswordResetService::defaultPasswordFor($payload['dni']),
                'status' => 1,
                'must_change_password' => true,
            ]);
            $user->assignRole('REPRESENTANTE');
            $applied = 'created';
        }

        $representative = Representative::query()
            ->where('user_id', $user->id)
            ->where('student_id', $student->id)
            ->first();

        $data = [
            'relationship' => $payload['relationship'] ?: null,
            'occupation' => $payload['occupation'] ?: null,
            'work_phone' => $payload['work_phone'] ?: null,
        ];

        if ($representative) {
            $representative->update($data);
            $applied = 'updated';
        } else {
            $representative = Representative::create($data + [
                'user_id' => $user->id,
                'student_id' => $student->id,
            ]);
            if ($applied !== 'updated') {
                $applied = 'created';
            }
        }

        $submission->matched_representative_id = $representative->id;
        $submission->matched_representative_user_id = $user->id;

        return $applied;
    }

    private function applyTeacherSubmission(StudentIntakeSubmission $submission): string
    {
        $payload = $submission->payload;
        $user = $submission->matched_teacher_user_id
            ? User::query()->find($submission->matched_teacher_user_id)
            : User::query()->where('dni', $payload['dni'])->first();

        if ($user) {
            $this->assertUserNotConflicting($user, $payload['dni']);
            $user->fill([
                'name' => $payload['name'],
                'lastname' => $payload['lastname'],
                'email' => $payload['email'] ?: $user->email,
                'phone' => $payload['phone'] ?: null,
                'cellphone' => $payload['cellphone'] ?: null,
                'address' => $payload['address'] ?: null,
            ]);
            if (! $user->dni) {
                $user->dni = $payload['dni'];
            }
            $user->save();
            $applied = 'updated';
        } else {
            $user = User::create([
                'name' => $payload['name'],
                'lastname' => $payload['lastname'],
                'dni' => $payload['dni'],
                'email' => $payload['email'] ?: $this->provisionalEmail($payload['name'], $payload['lastname'], $payload['dni'], 'docente'),
                'phone' => $payload['phone'] ?: null,
                'cellphone' => $payload['cellphone'] ?: null,
                'address' => $payload['address'] ?: null,
                'password' => UserPasswordResetService::defaultPasswordFor($payload['dni']),
                'status' => 1,
                'must_change_password' => true,
            ]);
            $applied = 'created';
        }

        if (! $user->hasRole('DOCENTE')) {
            $user->assignRole('DOCENTE');
        }

        $teacher = Teacher::query()->where('user_id', $user->id)->first();
        $data = [
            'specialization' => $payload['specialization'] ?: null,
            'title' => $payload['title'] ?: null,
            'education_level' => $payload['education_level'] ?: null,
            'hire_date' => $payload['hire_date'] ?: null,
        ];

        if ($teacher) {
            $teacher->update($data);
            $applied = 'updated';
        } else {
            $teacher = Teacher::create($data + [
                'user_id' => $user->id,
                'teacher_code' => $this->nextTeacherCode(),
            ]);
            if ($applied !== 'updated') {
                $applied = 'created';
            }
        }

        $submission->matched_teacher_id = $teacher->id;
        $submission->matched_teacher_user_id = $user->id;

        return $applied;
    }

    private function nextTeacherCode(): string
    {
        $last = Teacher::query()->orderByDesc('id')->first();
        $number = $last ? $last->id + 1 : 1;

        do {
            $code = 'DOC-'.str_pad((string) $number, 4, '0', STR_PAD_LEFT);
            $number++;
        } while (Teacher::query()->where('teacher_code', $code)->exists());

        return $code;
    }

    private function upsertEnrollment(int $studentId, int $gradeId, int $yearId): void
    {
        $year = ScolarYear::query()->find($yearId);
        $academicYear = $year->year_name ?? (string) now()->year;

        StudentEnrollment::updateOrCreate(
            [
                'student_id' => $studentId,
                'grade_id' => $gradeId,
                'year_id' => $yearId,
            ],
            [
                'enrollment_date' => now()->toDateString(),
                'status' => 'active',
                'academic_year' => $academicYear,
            ]
        );
    }

    private function nextStudentCode(): string
    {
        $last = Student::query()->orderByDesc('id')->first();
        $number = $last ? $last->id + 1 : 1;

        do {
            $code = 'EST-'.str_pad((string) $number, 5, '0', STR_PAD_LEFT);
            $number++;
        } while (Student::query()->where('student_code', $code)->exists());

        return $code;
    }

    private function matchStudentInContext(string $dni, string $birthDate, int $gradeId, int $yearId): ?Student
    {
        return Student::query()
            ->whereHas('user', fn ($q) => $q->where('dni', $dni))
            ->whereDate('birth_date', $birthDate)
            ->whereHas('enrollments', fn ($q) => $q->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->first();
    }

    private function matchStudentByDniInContext(string $dni, int $gradeId, int $yearId): ?Student
    {
        return Student::query()
            ->whereHas('user', fn ($q) => $q->where('dni', $dni))
            ->whereHas('enrollments', fn ($q) => $q->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->first();
    }

    private function assertLinkType(StudentIntakeLink $link, string $type): void
    {
        if ($link->type !== $type) {
            throw ValidationException::withMessages(['link' => 'El enlace no corresponde a este formulario.']);
        }
    }

    private function assertLinkUsable(StudentIntakeLink $link): void
    {
        if (! $link->isUsable()) {
            throw ValidationException::withMessages(['link' => 'Este formulario ya no est? disponible.']);
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizeStudentPayload(array $input): array
    {
        return [
            'name' => trim((string) ($input['name'] ?? '')),
            'lastname' => trim((string) ($input['lastname'] ?? '')),
            'dni' => trim((string) ($input['dni'] ?? '')),
            'email' => trim((string) ($input['email'] ?? '')),
            'phone' => preg_replace('/[^0-9+]/', '', (string) ($input['phone'] ?? '')),
            'cellphone' => preg_replace('/[^0-9+]/', '', (string) ($input['cellphone'] ?? '')),
            'address' => trim((string) ($input['address'] ?? '')),
            'birth_date' => $this->normalizeDate((string) ($input['birth_date'] ?? '')),
            'blood_type' => trim((string) ($input['blood_type'] ?? '')),
            'emergency_contact' => trim((string) ($input['emergency_contact'] ?? '')),
            'medical_info' => trim((string) ($input['medical_info'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizeRepresentativePayload(array $input): array
    {
        return [
            'name' => trim((string) ($input['name'] ?? '')),
            'lastname' => trim((string) ($input['lastname'] ?? '')),
            'dni' => trim((string) ($input['dni'] ?? '')),
            'email' => trim((string) ($input['email'] ?? '')),
            'phone' => preg_replace('/[^0-9+]/', '', (string) ($input['phone'] ?? '')),
            'cellphone' => preg_replace('/[^0-9+]/', '', (string) ($input['cellphone'] ?? '')),
            'address' => trim((string) ($input['address'] ?? '')),
            'relationship' => trim((string) ($input['relationship'] ?? '')),
            'occupation' => trim((string) ($input['occupation'] ?? '')),
            'work_phone' => preg_replace('/[^0-9+]/', '', (string) ($input['work_phone'] ?? '')),
            'student_dni' => trim((string) ($input['student_dni'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    private function normalizeTeacherPayload(array $input): array
    {
        return [
            'name' => trim((string) ($input['name'] ?? '')),
            'lastname' => trim((string) ($input['lastname'] ?? '')),
            'dni' => trim((string) ($input['dni'] ?? '')),
            'email' => trim((string) ($input['email'] ?? '')),
            'phone' => preg_replace('/[^0-9+]/', '', (string) ($input['phone'] ?? '')),
            'cellphone' => preg_replace('/[^0-9+]/', '', (string) ($input['cellphone'] ?? '')),
            'address' => trim((string) ($input['address'] ?? '')),
            'specialization' => trim((string) ($input['specialization'] ?? '')),
            'title' => trim((string) ($input['title'] ?? '')),
            'education_level' => trim((string) ($input['education_level'] ?? '')),
            'hire_date' => $this->normalizeDate((string) ($input['hire_date'] ?? '')),
        ];
    }

    private function normalizeDate(string $value): string
    {
        $value = trim($value);
        if ($value === '') {
            return '';
        }

        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y'] as $format) {
            try {
                return Carbon::createFromFormat($format, $value)->format('Y-m-d');
            } catch (\Throwable) {
            }
        }

        try {
            return Carbon::parse($value)->format('Y-m-d');
        } catch (\Throwable) {
            return $value;
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateStudentPayload(array $payload, StudentIntakeLink $link): void
    {
        $existingUserId = $this->existingUserIdForDni($payload['dni']);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'string', 'max:20', new FlexibleDni, Rule::unique('users', 'dni')->ignore($existingUserId)],
            'email' => ['nullable', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existingUserId)],
            'phone' => ['nullable', 'string', 'max:20', new EcuadorianPhone],
            'cellphone' => ['required', 'string', 'max:20', new EcuadorianPhone(requireMobile: true)],
            'address' => ['nullable', 'string', 'max:500'],
            'birth_date' => ['required', 'date', 'before_or_equal:today'],
            'blood_type' => ['nullable', 'string', 'max:10', Rule::in(['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'])],
            'emergency_contact' => ['nullable', 'string', 'max:255'],
            'medical_info' => ['nullable', 'string', 'max:1000'],
            'consent_accepted' => ['accepted'],
        ];

        validator($payload + ['consent_accepted' => true], $rules, [
            'dni.required' => 'DNI es obligatorio',
            'cellphone.required' => 'Celular es obligatorio',
        ])->validate();

        $matched = $this->matchStudentInContext($payload['dni'], $payload['birth_date'], $link->grade_id, $link->year_id);
        $user = User::query()->where('dni', $payload['dni'])->first();
        if ($user && ! $matched) {
            $student = Student::query()->where('user_id', $user->id)->first();
            if ($student) {
                throw ValidationException::withMessages([
                    'birth_date' => 'No se pudo confirmar la identidad del estudiante. Verifique DNI y fecha de nacimiento.',
                ]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateRepresentativePayload(array $payload, StudentIntakeLink $link): void
    {
        $existingUserId = $this->existingUserIdForDni($payload['dni']);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'string', 'max:20', new FlexibleDni, Rule::unique('users', 'dni')->ignore($existingUserId)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existingUserId)],
            'phone' => ['nullable', 'string', 'max:20', new EcuadorianPhone],
            'cellphone' => ['required', 'string', 'max:20', new EcuadorianPhone(requireMobile: true)],
            'address' => ['nullable', 'string', 'max:500'],
            'relationship' => ['required', 'string', 'max:100'],
            'occupation' => ['nullable', 'string', 'max:255'],
            'work_phone' => ['nullable', 'string', 'max:20', new EcuadorianPhone],
            'student_dni' => ['required', 'string', 'max:20', new FlexibleDni],
            'consent_accepted' => ['accepted'],
        ];

        validator($payload + ['consent_accepted' => true], $rules, [
            'dni.required' => 'DNI es obligatorio',
            'cellphone.required' => 'Celular es obligatorio',
            'student_dni.required' => 'DNI del estudiante es obligatorio',
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function validateTeacherPayload(array $payload, StudentIntakeLink $link): void
    {
        $existingUserId = $this->existingUserIdForDni($payload['dni']);

        $rules = [
            'name' => ['required', 'string', 'max:255'],
            'lastname' => ['required', 'string', 'max:255'],
            'dni' => ['required', 'string', 'max:20', new FlexibleDni, Rule::unique('users', 'dni')->ignore($existingUserId)],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($existingUserId)],
            'phone' => ['nullable', 'string', 'max:20', new EcuadorianPhone],
            'cellphone' => ['required', 'string', 'max:20', new EcuadorianPhone(requireMobile: true)],
            'address' => ['nullable', 'string', 'max:500'],
            'specialization' => ['required', 'string', 'max:255'],
            'title' => ['required', 'string', 'max:255'],
            'education_level' => ['required', 'string', Rule::in(['SUPERIOR', 'POSGRADO', 'DOCTORADO'])],
            'hire_date' => ['nullable', 'date', 'before_or_equal:today'],
            'consent_accepted' => ['accepted'],
        ];

        validator($payload + ['consent_accepted' => true], $rules, [
            'dni.required' => 'DNI es obligatorio',
            'email.required' => 'Correo es obligatorio',
            'cellphone.required' => 'Celular es obligatorio',
            'specialization.required' => 'La especialización es obligatoria',
            'title.required' => 'El título profesional es obligatorio',
            'education_level.required' => 'El nivel de educación es obligatorio',
            'education_level.in' => 'El nivel de educación debe ser SUPERIOR, POSGRADO o DOCTORADO',
        ])->validate();
    }

    private function existingUserIdForDni(string $dni): ?int
    {
        if ($dni === '') {
            return null;
        }

        return User::query()->where('dni', $dni)->value('id');
    }

    private function assertUserNotConflicting(User $user, string $dni): void
    {
        if ($user->dni !== $dni) {
            throw ValidationException::withMessages(['dni' => 'Conflicto de identidad para el DNI proporcionado.']);
        }
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array{from:mixed,to:mixed}>
     */
    private function studentDiff(Student $student, array $payload): array
    {
        $student->loadMissing('user');
        $user = $student->user;
        $fields = [
            'name' => $user?->name,
            'lastname' => $user?->lastname,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'cellphone' => $user?->cellphone,
            'address' => $user?->address,
            'birth_date' => optional($student->birth_date)->format('Y-m-d'),
            'blood_type' => $student->blood_type,
            'emergency_contact' => $student->emergency_contact,
            'medical_info' => $student->medical_info,
        ];

        $diff = [];
        foreach ($fields as $key => $current) {
            $new = $payload[$key] ?? null;
            if ((string) ($current ?? '') !== (string) ($new ?? '')) {
                $diff[$key] = ['from' => $current, 'to' => $new];
            }
        }

        return $diff;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array{from:mixed,to:mixed}>
     */
    private function representativeDiff(Representative $representative, array $payload): array
    {
        $representative->loadMissing('user');
        $user = $representative->user;
        $fields = [
            'name' => $user instanceof User ? $user->name : null,
            'lastname' => $user instanceof User ? $user->lastname : null,
            'email' => $user instanceof User ? $user->email : null,
            'phone' => $user instanceof User ? $user->phone : null,
            'cellphone' => $user instanceof User ? $user->cellphone : null,
            'address' => $user instanceof User ? $user->address : null,
            'relationship' => $representative->relationship,
            'occupation' => $representative->occupation,
            'work_phone' => $representative->work_phone,
        ];

        $diff = [];
        foreach ($fields as $key => $current) {
            $new = $payload[$key] ?? null;
            if ((string) ($current ?? '') !== (string) ($new ?? '')) {
                $diff[$key] = ['from' => $current, 'to' => $new];
            }
        }

        return $diff;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, array{from:mixed,to:mixed}>
     */
    private function teacherDiff(Teacher $teacher, array $payload): array
    {
        $teacher->loadMissing('user');
        $user = $teacher->user;
        $fields = [
            'name' => $user?->name,
            'lastname' => $user?->lastname,
            'email' => $user?->email,
            'phone' => $user?->phone,
            'cellphone' => $user?->cellphone,
            'address' => $user?->address,
            'specialization' => $teacher->specialization,
            'title' => $teacher->title,
            'education_level' => $teacher->education_level,
            'hire_date' => optional($teacher->hire_date)->format('Y-m-d'),
        ];

        $diff = [];
        foreach ($fields as $key => $current) {
            $new = $payload[$key] ?? null;
            if ((string) ($current ?? '') !== (string) ($new ?? '')) {
                $diff[$key] = ['from' => $current, 'to' => $new];
            }
        }

        return $diff;
    }

    private function provisionalEmail(string $name, string $lastname, string $dni, string $role): string
    {
        $nameParts = preg_split('/\s+/', trim($name)) ?: [];
        $lastParts = preg_split('/\s+/', trim($lastname)) ?: [];
        $firstName = Str::slug(Str::lower((string) ($nameParts[0] ?? 'user')));
        $lastName = Str::slug(Str::lower((string) ($lastParts[0] ?? 'user')));
        $suffix = Str::lower($dni !== '' ? $dni : Str::random(6));

        return $firstName.'.'.$lastName.'.'.$suffix.'@educaplus'.$role.'.edu.ec';
    }
}
