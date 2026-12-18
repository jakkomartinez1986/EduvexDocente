<?php

namespace Database\Factories\Incidents;

use App\Models\Identity\Users\Teacher;
use App\Models\Incidents\ReinforcementAlert;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReinforcementAlert>
 */
class ReinforcementAlertFactory extends Factory
{
    protected $model = ReinforcementAlert::class;

    public function definition(): array
    {
        return [
            'type' => 'individual',
            'grade_id' => Grade::factory(),
            'subject_id' => Subject::factory(),
            'year_id' => ScolarYear::factory(),
            'trimester_id' => AcademicPeriod::factory(),
            'teacher_id' => Teacher::factory(),
            'status' => 'active',
            'start_date' => now()->toDateString(),
        ];
    }
}
