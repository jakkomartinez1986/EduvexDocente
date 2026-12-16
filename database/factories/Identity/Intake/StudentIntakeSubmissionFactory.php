<?php

namespace Database\Factories\Identity\Intake;

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Models\Identity\Intake\StudentIntakeSubmission;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StudentIntakeSubmission>
 */
class StudentIntakeSubmissionFactory extends Factory
{
    protected $model = StudentIntakeSubmission::class;

    public function definition(): array
    {
        $link = StudentIntakeLink::factory()->create();

        return [
            'student_intake_link_id' => $link->id,
            'grade_id' => $link->grade_id,
            'year_id' => $link->year_id,
            'type' => $link->type,
            'status' => 'pending',
            'action' => 'create',
            'student_dni' => '1710034065',
            'student_birth_date' => '2012-01-15',
            'matched_student_id' => null,
            'matched_student_user_id' => null,
            'representative_dni' => null,
            'matched_representative_id' => null,
            'matched_representative_user_id' => null,
            'payload' => [],
            'diff' => null,
            'consent_accepted' => true,
            'consent_version' => 'v1',
            'consent_accepted_at' => now(),
            'consent_ip' => '127.0.0.1',
            'reviewed_by' => null,
            'reviewed_at' => null,
            'review_notes' => null,
            'applied_action' => null,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => ['status' => 'approved', 'reviewed_at' => now()]);
    }

    public function rejected(): static
    {
        return $this->state(fn () => ['status' => 'rejected', 'reviewed_at' => now(), 'review_notes' => 'Datos incompletos']);
    }
}
