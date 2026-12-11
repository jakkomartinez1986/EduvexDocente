<?php

use App\Models\Academic\GradeBook\Summaries\Subjects\Activity;
use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Area;
use App\Models\Setting\EducationalSettings\FormativeInputPolicy;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Nivel;
use App\Models\Setting\EducationalSettings\Shift;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\User;
use App\Services\Academic\FormativeInputComplianceService;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

function makeFormativeComplianceContext(int $weeklyHours = 5, string $gradeName = 'Octavo'): array
{
    $admin = User::factory()->create();
    $teacherUser = User::factory()->create();
    $teacher = Teacher::query()->create(['user_id' => $teacherUser->id, 'teacher_code' => 'T-'.$teacherUser->id]);

    $year = ScolarYear::query()->create([
        'year_name' => '2026-2027',
        'start_date' => '2026-04-01',
        'end_date' => '2027-02-28',
        'status' => 1,
    ]);
    $trimester = AcademicPeriod::query()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Primer Trimestre',
        'start_date' => '2026-04-01',
        'end_date' => '2026-07-31',
        'status' => 1,
    ]);

    $shift = Shift::query()->create(['shift_name' => 'Matutina', 'status' => 1]);
    $nivel = Nivel::query()->create(['shift_id' => $shift->id, 'nivel_name' => 'EGB', 'status' => 1]);
    $grade = Grade::query()->create(['nivel_id' => $nivel->id, 'grade_name' => $gradeName, 'section' => 'A', 'status' => 1]);
    $area = Area::query()->create(['area_name' => 'Matemática']);
    $subject = Subject::query()->create(['area_id' => $area->id, 'subject_name' => 'Matemática']);

    $days = ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'monday2', 'tuesday2', 'wednesday2'];
    for ($i = 0; $i < $weeklyHours; $i++) {
        $start = sprintf('%02d:00', 7 + $i);
        $end = sprintf('%02d:45', 7 + $i);
        ClassSchedule::query()->create([
            'year_id' => $year->id,
            'teacher_id' => $teacher->id,
            'subject_id' => $subject->id,
            'grade_id' => $grade->id,
            'trimester_id' => $trimester->id,
            'schedule_type' => 'OFFICIAL',
            'day' => $days[$i],
            'start_time' => $start,
            'end_time' => $end,
            'is_active' => true,
        ]);
    }

    $studentUser = User::factory()->create();
    $student = Student::query()->create(['user_id' => $studentUser->id, 'student_code' => 'S-'.$studentUser->id]);
    StudentEnrollment::query()->create([
        'student_id' => $student->id,
        'grade_id' => $grade->id,
        'year_id' => $year->id,
        'enrollment_date' => '2026-04-01',
        'status' => 'active',
        'academic_year' => $year->year_name,
    ]);

    $policy = FormativeInputPolicy::query()->create([
        'year_id' => $year->id,
        'name' => 'Política 2026-2027',
        'is_active' => true,
        'effective_from' => '2026-04-01',
        'created_by' => $admin->id,
    ]);
    foreach (FormativeInputComplianceService::DEFAULT_RANGES as $range) {
        $policy->ranges()->create($range);
    }

    return compact('admin', 'teacherUser', 'teacher', 'year', 'trimester', 'grade', 'subject', 'student');
}

function makeFormativeActivity(array $ctx, string $name, ?float $grade, bool $activityActive = true, bool $deletedActivity = false): Activity
{
    $block = AssessmentBlock::query()->firstOrCreate([
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
        'year_id' => $ctx['year']->id,
        'teacher_id' => $ctx['teacher']->id,
        'name' => 'Bloque 1',
    ], [
        'description' => null,
        'order' => 1,
        'is_active' => true,
    ]);

    $activity = Activity::query()->create([
        'assessment_block_id' => $block->id,
        'name' => $name,
        'topic' => 'Tema',
        'description' => null,
        'date' => '2026-05-01',
        'max_score' => 10,
        'status' => $activityActive,
    ]);

    if ($grade !== null) {
        ActivityGrade::query()->create([
            'activity_id' => $activity->id,
            'student_id' => $ctx['student']->id,
            'grade' => $grade,
            'recorded_by' => $ctx['teacherUser']->id,
        ]);
    }

    if ($deletedActivity) {
        $activity->delete();
    }

    return $activity;
}

it('determines minimum formative inputs by weekly pedagogical hours from schedule', function (int $hours, int $expected) {
    $ctx = makeFormativeComplianceContext($hours);
    $service = app(FormativeInputComplianceService::class);

    $evaluation = $service->evaluate(
        $ctx['subject']->id,
        $ctx['grade']->id,
        $ctx['trimester']->id,
        $ctx['year']->id,
        $ctx['teacher']->id,
    );

    expect($evaluation['weekly_hours'])->toBe($hours)
        ->and($evaluation['minimum_required'])->toBe($expected);
})->with([
    [3, 3],
    [4, 5],
    [5, 5],
    [6, 9],
]);

it('counts pedagogical blocks from session duration', function (string $gradeName, int $expected) {
    $ctx = makeFormativeComplianceContext(0, $gradeName);
    $service = app(FormativeInputComplianceService::class);

    ClassSchedule::query()->create([
        'year_id' => $ctx['year']->id,
        'teacher_id' => $ctx['teacher']->id,
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
        'schedule_type' => 'OFFICIAL',
        'day' => 'friday',
        'start_time' => '08:20',
        'end_time' => '09:40',
        'is_active' => true,
    ]);

    $evaluation = $service->evaluate(
        $ctx['subject']->id,
        $ctx['grade']->id,
        $ctx['trimester']->id,
        $ctx['year']->id,
        $ctx['teacher']->id,
    );

    expect($evaluation['weekly_hours'])->toBe($expected);
})->with([
    ['Octavo', 2],
    ['BT Técnico Desarrollo Software', 2],
]);

it('blocks summative report when formative inputs are below minimum and allows when compliant', function () {
    $ctx = makeFormativeComplianceContext(5);
    $service = app(FormativeInputComplianceService::class);

    makeFormativeActivity($ctx, 'A1', 8.5);
    makeFormativeActivity($ctx, 'A2', 9.0);
    makeFormativeActivity($ctx, 'A3', 7.0);

    expect(fn () => $service->ensureCanGenerateSummativeReport(
        $ctx['subject']->id,
        $ctx['grade']->id,
        $ctx['trimester']->id,
        $ctx['year']->id,
        $ctx['teacher']->id,
    ))->toThrow(ValidationException::class);

    makeFormativeActivity($ctx, 'A4', 10.0);
    makeFormativeActivity($ctx, 'A5', 9.5);

    $evaluation = $service->ensureCanGenerateSummativeReport(
        $ctx['subject']->id,
        $ctx['grade']->id,
        $ctx['trimester']->id,
        $ctx['year']->id,
        $ctx['teacher']->id,
    );

    expect($evaluation['compliant'])->toBeTrue()
        ->and($evaluation['registered'])->toBe(5);
});

it('does not count invalid formative inputs', function () {
    $ctx = makeFormativeComplianceContext(3);
    $service = app(FormativeInputComplianceService::class);

    makeFormativeActivity($ctx, 'Valid 1', 8.0);
    makeFormativeActivity($ctx, 'Valid 2', 7.5);
    makeFormativeActivity($ctx, 'No grade', null);
    makeFormativeActivity($ctx, 'Inactive', 9.0, activityActive: false);
    makeFormativeActivity($ctx, 'Deleted', 9.0, deletedActivity: true);

    $evaluation = $service->evaluate(
        $ctx['subject']->id,
        $ctx['grade']->id,
        $ctx['trimester']->id,
        $ctx['year']->id,
        $ctx['teacher']->id,
    );

    expect($evaluation['registered'])->toBe(2)
        ->and($evaluation['compliant'])->toBeFalse();
});

it('enforces compliance on the summative report endpoint', function () {
    $ctx = makeFormativeComplianceContext(3);
    $this->actingAs($ctx['teacherUser']);

    makeFormativeActivity($ctx, 'Only one', 8.0);

    $response = $this->get(route('admin.summaries.gradebook.pdf.print-summative', [
        'subject_id' => $ctx['subject']->id,
        'grade_id' => $ctx['grade']->id,
        'trimester_id' => $ctx['trimester']->id,
    ]));

    $response->assertSessionHasErrors('summative_report');
});

it('keeps historical policy per academic year and allows new period versions', function () {
    $ctx = makeFormativeComplianceContext(5);
    $service = app(FormativeInputComplianceService::class);

    $oldEvaluation = $service->evaluate($ctx['subject']->id, $ctx['grade']->id, $ctx['trimester']->id, $ctx['year']->id, $ctx['teacher']->id);
    expect($oldEvaluation['minimum_required'])->toBe(5);

    $year2 = ScolarYear::query()->create([
        'year_name' => '2027-2028',
        'start_date' => '2027-04-01',
        'end_date' => '2028-02-28',
        'status' => 0,
    ]);
    foreach (['monday', 'tuesday', 'wednesday', 'thursday', 'friday'] as $idx => $day) {
        ClassSchedule::query()->create([
            'year_id' => $year2->id,
            'teacher_id' => $ctx['teacher']->id,
            'subject_id' => $ctx['subject']->id,
            'grade_id' => $ctx['grade']->id,
            'trimester_id' => $ctx['trimester']->id,
            'schedule_type' => 'OFFICIAL',
            'day' => $day,
            'start_time' => sprintf('%02d:00', 7 + $idx),
            'end_time' => sprintf('%02d:45', 7 + $idx),
            'is_active' => true,
        ]);
    }
    $policy2 = FormativeInputPolicy::query()->create([
        'year_id' => $year2->id,
        'name' => 'Política 2027-2028',
        'is_active' => true,
        'effective_from' => '2027-04-01',
        'created_by' => $ctx['admin']->id,
    ]);
    $policy2->ranges()->create(['min_weekly_hours' => 1, 'max_weekly_hours' => 3, 'min_formative_inputs' => 3]);
    $policy2->ranges()->create(['min_weekly_hours' => 4, 'max_weekly_hours' => 5, 'min_formative_inputs' => 6]);
    $policy2->ranges()->create(['min_weekly_hours' => 6, 'max_weekly_hours' => null, 'min_formative_inputs' => 9]);

    $evaluationYear2 = $service->evaluate($ctx['subject']->id, $ctx['grade']->id, $ctx['trimester']->id, $year2->id, $ctx['teacher']->id);
    $evaluationYear1Again = $service->evaluate($ctx['subject']->id, $ctx['grade']->id, $ctx['trimester']->id, $ctx['year']->id, $ctx['teacher']->id);

    expect($evaluationYear2['minimum_required'])->toBe(6)
        ->and($evaluationYear1Again['minimum_required'])->toBe(5);
});

it('supports versioned policy changes by effective date without losing history', function () {
    $ctx = makeFormativeComplianceContext(5);
    $service = app(FormativeInputComplianceService::class);

    $currentPolicy = FormativeInputPolicy::query()->where('year_id', $ctx['year']->id)->firstOrFail();
    $currentPolicy->update(['effective_from' => '2026-04-01']);

    $newPolicy = FormativeInputPolicy::query()->create([
        'year_id' => $ctx['year']->id,
        'name' => 'Política 2026-2027 v2',
        'is_active' => true,
        'effective_from' => '2026-12-20',
        'created_by' => $ctx['admin']->id,
    ]);
    $newPolicy->ranges()->create(['min_weekly_hours' => 1, 'max_weekly_hours' => 3, 'min_formative_inputs' => 3]);
    $newPolicy->ranges()->create(['min_weekly_hours' => 4, 'max_weekly_hours' => 5, 'min_formative_inputs' => 6]);
    $newPolicy->ranges()->create(['min_weekly_hours' => 6, 'max_weekly_hours' => null, 'min_formative_inputs' => 9]);

    Carbon::setTestNow('2026-12-01');
    expect($service->minimumRequiredForHours(5, $service->resolvePolicyForYear($ctx['year']->id)))->toBe(5);

    Carbon::setTestNow('2026-12-25');
    expect($service->minimumRequiredForHours(5, $service->resolvePolicyForYear($ctx['year']->id)))->toBe(6);

    Carbon::setTestNow();
});
