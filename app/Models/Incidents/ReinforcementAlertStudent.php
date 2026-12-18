<?php

namespace App\Models\Incidents;

use App\Models\Identity\Users\Student;
use App\Models\StudentManagement\Academics\AcademicNotification;
use Database\Factories\Incidents\ReinforcementAlertStudentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @use HasFactory<ReinforcementAlertStudentFactory>
 */
#[Fillable([
    'reinforcement_alert_id', 'student_id', 'detected_average', 'detected_label', 'status',
    'individual_plan', 'academic_notification_id', 'incident_report_id',
    'incident_commitment_letter_id', 'incident_intervention_id', 'communicated_at',
])]
class ReinforcementAlertStudent extends Model
{
    /** @use HasFactory<ReinforcementAlertStudentFactory> */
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

    /**
     * @return BelongsTo<ReinforcementAlert, $this>
     */
    public function alert(): BelongsTo
    {
        return $this->belongsTo(ReinforcementAlert::class, 'reinforcement_alert_id');
    }

    /**
     * @return BelongsTo<Student, $this>
     */
    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    /**
     * @return BelongsTo<AcademicNotification, $this>
     */
    public function notification(): BelongsTo
    {
        return $this->belongsTo(AcademicNotification::class, 'academic_notification_id');
    }

    /**
     * @return BelongsTo<IncidentReport, $this>
     */
    public function report(): BelongsTo
    {
        return $this->belongsTo(IncidentReport::class, 'incident_report_id');
    }

    /**
     * @return BelongsTo<IncidentCommitmentLetter, $this>
     */
    public function commitmentLetter(): BelongsTo
    {
        return $this->belongsTo(IncidentCommitmentLetter::class, 'incident_commitment_letter_id');
    }

    /**
     * @return BelongsTo<IncidentIntervention, $this>
     */
    public function intervention(): BelongsTo
    {
        return $this->belongsTo(IncidentIntervention::class, 'incident_intervention_id');
    }
}
