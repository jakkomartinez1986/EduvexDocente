<?php

namespace App\Models\Identity\Intake;

use App\Models\Identity\Users\Representative;
use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Database\Factories\Identity\Intake\StudentIntakeSubmissionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $student_intake_link_id
 * @property int $grade_id
 * @property int $year_id
 * @property string $type
 * @property string $status
 * @property string $action
 * @property string|null $student_dni
 * @property Carbon|null $student_birth_date
 * @property int|null $matched_student_id
 * @property int|null $matched_student_user_id
 * @property string|null $representative_dni
 * @property int|null $matched_representative_id
 * @property int|null $matched_representative_user_id
 * @property string|null $teacher_dni
 * @property int|null $matched_teacher_id
 * @property int|null $matched_teacher_user_id
 * @property array<string, mixed> $payload
 * @property array<string, array{from:mixed,to:mixed}>|null $diff
 * @property bool $consent_accepted
 * @property string|null $consent_version
 * @property Carbon|null $consent_accepted_at
 * @property string|null $consent_ip
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_notes
 * @property string|null $applied_action
 *
 * @use HasFactory<StudentIntakeSubmissionFactory>
 */
#[Fillable([
    'student_intake_link_id', 'grade_id', 'year_id', 'type', 'status', 'action',
    'student_dni', 'student_birth_date', 'matched_student_id', 'matched_student_user_id',
    'representative_dni', 'matched_representative_id', 'matched_representative_user_id',
    'teacher_dni', 'matched_teacher_id', 'matched_teacher_user_id',
    'payload', 'diff', 'consent_accepted', 'consent_version', 'consent_accepted_at', 'consent_ip',
    'reviewed_by', 'reviewed_at', 'review_notes', 'applied_action',
])]
class StudentIntakeSubmission extends Model
{
    /** @use HasFactory<StudentIntakeSubmissionFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'student_intake_link_id' => 'integer',
            'grade_id' => 'integer',
            'year_id' => 'integer',
            'student_birth_date' => 'date',
            'matched_student_id' => 'integer',
            'matched_student_user_id' => 'integer',
            'matched_representative_id' => 'integer',
            'matched_representative_user_id' => 'integer',
            'matched_teacher_id' => 'integer',
            'matched_teacher_user_id' => 'integer',
            'payload' => 'array',
            'diff' => 'array',
            'consent_accepted' => 'boolean',
            'consent_accepted_at' => 'datetime',
            'reviewed_by' => 'integer',
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<StudentIntakeLink, $this>
     */
    public function link(): BelongsTo
    {
        return $this->belongsTo(StudentIntakeLink::class, 'student_intake_link_id');
    }

    /**
     * @return BelongsTo<Grade, $this>
     */
    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    /**
     * @return BelongsTo<ScolarYear, $this>
     */
    public function year(): BelongsTo
    {
        return $this->belongsTo(ScolarYear::class, 'year_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function matchedStudent(): BelongsTo
    {
        return $this->belongsTo(Student::class, 'matched_student_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function matchedStudentUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_student_user_id');
    }

    /**
     * @return BelongsTo<Representative, $this>
     */
    public function matchedRepresentative(): BelongsTo
    {
        return $this->belongsTo(Representative::class, 'matched_representative_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function matchedRepresentativeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_representative_user_id');
    }

    /**
     * @return BelongsTo<Teacher, $this>
     */
    public function matchedTeacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class, 'matched_teacher_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function matchedTeacherUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'matched_teacher_user_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}
