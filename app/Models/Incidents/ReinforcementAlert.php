<?php

namespace App\Models\Incidents;

use App\Models\Identity\Users\Teacher;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

#[Fillable([
    'type', 'grade_id', 'subject_id', 'year_id', 'trimester_id', 'teacher_id',
    'status', 'situations', 'reinforcement_type', 'start_date', 'end_date',
    'inputs', 'reviewer_name', 'reviewer_role', 'description',
])]
class ReinforcementAlert extends Model
{
    use HasFactory;

    protected function casts(): array
    {
        return [
            'grade_id' => 'integer',
            'subject_id' => 'integer',
            'year_id' => 'integer',
            'trimester_id' => 'integer',
            'teacher_id' => 'integer',
            'situations' => 'array',
            'inputs' => 'array',
            'start_date' => 'date',
            'end_date' => 'date',
        ];
    }

    public function grade(): BelongsTo
    {
        return $this->belongsTo(Grade::class);
    }

    public function subject(): BelongsTo
    {
        return $this->belongsTo(Subject::class);
    }

    public function year(): BelongsTo
    {
        return $this->belongsTo(ScolarYear::class, 'year_id');
    }

    public function trimester(): BelongsTo
    {
        return $this->belongsTo(AcademicPeriod::class, 'trimester_id');
    }

    public function teacher(): BelongsTo
    {
        return $this->belongsTo(Teacher::class);
    }

    public function students(): HasMany
    {
        return $this->hasMany(ReinforcementAlertStudent::class);
    }

    public function interventions(): HasManyThrough
    {
        return $this->hasManyThrough(
            IncidentIntervention::class,
            ReinforcementAlertStudent::class,
            'reinforcement_alert_id',
            'id',
            'id',
            'incident_intervention_id',
        );
    }
}
