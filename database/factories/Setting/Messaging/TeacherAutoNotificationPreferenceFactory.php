<?php

namespace Database\Factories\Setting\Messaging;

use App\Models\Identity\Users\Teacher;
use App\Models\Setting\Messaging\TeacherAutoNotificationPreference;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TeacherAutoNotificationPreference>
 */
class TeacherAutoNotificationPreferenceFactory extends Factory
{
    public function definition(): array
    {
        return [
            'teacher_id' => Teacher::factory(),
            'is_active' => true,
            'frequency' => TeacherAutoNotificationPreference::DEFAULT_FREQUENCY,
            'channels' => ['email', 'whatsapp', 'telegram'],
            'last_sent_at' => null,
            'last_low_performance_digest' => null,
        ];
    }
}
