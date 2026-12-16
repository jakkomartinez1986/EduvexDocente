<?php

namespace Database\Factories\Identity\Intake;

use App\Models\Identity\Intake\StudentIntakeLink;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StudentIntakeLink>
 */
class StudentIntakeLinkFactory extends Factory
{
    protected $model = StudentIntakeLink::class;

    public function definition(): array
    {
        $grade = Grade::factory()->create();
        $year = ScolarYear::factory()->create();

        return [
            'grade_id' => $grade->id,
            'year_id' => $year->id,
            'type' => 'student',
            'token_hash' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addDays(7),
            'max_uses' => null,
            'uses_count' => 0,
            'is_revoked' => false,
            'created_by' => User::factory(),
            'last_used_at' => null,
        ];
    }

    public function representative(): static
    {
        return $this->state(fn () => ['type' => 'representative']);
    }

    public function revoked(): static
    {
        return $this->state(fn () => ['is_revoked' => true]);
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }
}
