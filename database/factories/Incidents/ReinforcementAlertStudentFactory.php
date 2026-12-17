<?php

namespace Database\Factories\Incidents;

use App\Models\Identity\Users\Student;
use App\Models\Incidents\ReinforcementAlert;
use App\Models\Incidents\ReinforcementAlertStudent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ReinforcementAlertStudent>
 */
class ReinforcementAlertStudentFactory extends Factory
{
    protected $model = ReinforcementAlertStudent::class;

    public function definition(): array
    {
        return [
            'reinforcement_alert_id' => ReinforcementAlert::factory(),
            'student_id' => Student::factory(),
            'status' => 'pending',
        ];
    }
}
