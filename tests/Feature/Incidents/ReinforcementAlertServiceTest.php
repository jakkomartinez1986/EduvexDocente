<?php

use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotionIndicator;
use App\Models\Academic\GradeBook\Summaries\Subjects\Activity;
use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Incidents\IncidentIntervention;
use App\Models\Incidents\IncidentReport;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Area;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Nivel;
use App\Models\Setting\EducationalSettings\Shift;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\StudentManagement\Academics\AcademicNotification;
use App\Services\Incidents\ReinforcementAlertService;

it('detects students below formative threshold and creates per-student alert records', function (): void {
    $year = ScolarYear::factory()->create();
    $trimester = AcademicPeriod::factory()->create(['year_id' => $year->id]);
    $shift = Shift::factory()->create();
    $nivel = Nivel::factory()->create(['shift_id' => $shift->id]);
    $grade = Grade::factory()->create(['nivel_id' => $nivel->id]);
    $area = Area::factory()->create();
    $subject = Subject::factory()->create(['area_id' => $area->id]);
    $teacher = Teacher::factory()->create();

    $low = Student::factory()->create();
    $ok = Student::factory()->create();
    foreach ([$low, $ok] as $student) {
        StudentEnrollment::factory()->create([
            'student_id' => $student->id,
            'grade_id' => $grade->id,
            'year_id' => $year->id,
            'status' => 'active',
        ]);
    }

    $block = AssessmentBlock::factory()->create([
        'subject_id' => $subject->id,
        'grade_id' => $grade->id,
        'trimester_id' => $trimester->id,
        'year_id' => $year->id,
        'teacher_id' => $teacher->id,
    ]);
    $activity = Activity::factory()->create(['assessment_block_id' => $block->id, 'max_score' => 10]);
    ActivityGrade::factory()->create(['activity_id' => $activity->id, 'student_id' => $low->id, 'grade' => 5.5, 'recorded_by' => $teacher->user_id]);
    ActivityGrade::factory()->create(['activity_id' => $activity->id, 'student_id' => $ok->id, 'grade' => 8.5, 'recorded_by' => $teacher->user_id]);

    $service = app(ReinforcementAlertService::class);

    $atRisk = $service->detectLowPerformanceStudents($grade->id, $subject->id, $year->id, $trimester->id, 7.0);

    expect($atRisk)->toHaveCount(1)
        ->and($atRisk[0]['student_id'])->toBe($low->id)
        ->and($atRisk[0]['average'])->toBe(5.5);

    $alert = $service->createAlert([
        'grade_id' => $grade->id,
        'subject_id' => $subject->id,
        'year_id' => $year->id,
        'trimester_id' => $trimester->id,
        'teacher_id' => $teacher->id,
        'situations' => ['Bajo rendimiento académico'],
        'description' => 'Refuerzo por bajo rendimiento',
    ], array_map(fn (array $row): array => ['student_id' => $row['student_id'], 'detected_average' => $row['average']], $atRisk));

    expect($alert->type)->toBe('individual')
        ->and($alert->students)->toHaveCount(1);

    $row = $alert->students->first();
    expect($row->student_id)->toBe($low->id)
        ->and((float) $row->detected_average)->toBe(5.5)
        ->and($row->academic_notification_id)->not->toBeNull()
        ->and($row->incident_intervention_id)->not->toBeNull()
        ->and($row->incident_report_id)->not->toBeNull()
        ->and($row->incident_commitment_letter_id)->toBeNull();

    expect(AcademicNotification::query()->where('student_id', $low->id)->count())->toBe(1);
    expect(IncidentIntervention::query()->where('student_id', $low->id)->where('action_type', 'Refuerzo académico')->count())->toBe(1);
    expect(IncidentReport::query()->where('student_id', $low->id)->count())->toBe(1);
});

it('ignores NE qualitative students and can create commitment letter when B- is detected', function (): void {
    $year = ScolarYear::factory()->create();
    $trimester = AcademicPeriod::factory()->create(['year_id' => $year->id]);
    $shift = Shift::factory()->create();
    $nivel = Nivel::factory()->create(['shift_id' => $shift->id]);
    $grade = Grade::factory()->create(['nivel_id' => $nivel->id]);
    $area = Area::factory()->create();
    $teacher = Teacher::factory()->create();
    $readingSubject = Subject::factory()->create(['area_id' => $area->id, 'subject_name' => 'Animaci?n a la Lectura']);

    $ne = Student::factory()->create();
    StudentEnrollment::factory()->create([
        'student_id' => $ne->id,
        'grade_id' => $grade->id,
        'year_id' => $year->id,
        'status' => 'active',
    ]);
    ReadingPromotionIndicator::create(['name' => 'Comprende', 'order' => 1]);

    $service = app(ReinforcementAlertService::class);
    $atRisk = $service->detectLowPerformanceStudents($grade->id, $readingSubject->id, $year->id, $trimester->id, 7.0);
    expect($atRisk)->toHaveCount(0); // NE/no calificado no dispara

    $bMinus = Student::factory()->create();
    StudentEnrollment::factory()->create(['student_id' => $bMinus->id, 'grade_id' => $grade->id, 'year_id' => $year->id, 'status' => 'active']);
    $alert = $service->createAlert([
        'grade_id' => $grade->id,
        'subject_id' => $readingSubject->id,
        'year_id' => $year->id,
        'trimester_id' => $trimester->id,
        'teacher_id' => $teacher->id,
        'situations' => ['Bajo rendimiento acad?mico'],
    ], [['student_id' => $bMinus->id, 'detected_average' => null, 'detected_label' => 'B-']], true);

    $row = $alert->students->first();
    expect($row->detected_label)->toBe('B-')
        ->and($row->incident_commitment_letter_id)->not->toBeNull()
        ->and($row->incident_report_id)->not->toBeNull();
});
