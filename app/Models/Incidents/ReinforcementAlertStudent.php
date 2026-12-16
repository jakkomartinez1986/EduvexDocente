<?php

namespace App\Models\Incidents;

use App\Models\Identity\Users\Student;
use App\Models\StudentManagement\Academics\AcademicNotification;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'reinforcement_alert_id', 'student_id', 'detected_average', 'detected_label', 'status',
    'individual_plan', 'academic_notification_id', 'incident_report_id',
    'incident_commitment_letter_id', 'incident_intervention_id', 'communicated_at',
])]
class ReinforcementAlertStudent extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'reinforcement_alert_id' => 'integer',
            'student_id' => 'integer',
            'detected_average' => 'float',
            'individual_plan' => 'array',
            'academic_notification_id' => 'integer',
            'incident_report_id' => 'integer',
            'incident_commitment_letter_id' => 'integer',
            'incident_intervention_id' => 'integer',
            'communicated_at' => 'datetime',
        ];
    }

    public function alert(): BelongsTo
    {
        return $this->belongsTo(ReinforcementAlert::class, 'reinforcement_alert_id');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function notification(): BelongsTo
    {
        return $this->belongsTo(AcademicNotification::class, 'academic_notification_id');
    }

    public function report(): BelongsTo
    {
        return $this->belongsTo(IncidentReport::class, 'incident_report_id');
    }

    public function commitmentLetter(): BelongsTo
    {
        return $this->belongsTo(IncidentCommitmentLetter::class, 'incident_commitment_letter_id');
    }

    public function intervention(): BelongsTo
    {
        return $this->belongsTo(IncidentIntervention::class, 'incident_intervention_id');
    }
}
