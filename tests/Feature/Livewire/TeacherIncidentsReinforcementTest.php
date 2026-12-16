<?php

use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Incidents\IncidentIntervention;
use App\Models\Incidents\IncidentReport;
use App\Models\Incidents\ReinforcementAlert;
use App\Models\Incidents\ReinforcementAlertStudent;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Area;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Nivel;
use App\Models\Setting\EducationalSettings\Shift;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use Livewire\Livewire;

function incidentsContext(): array
{
    $year = ScolarYear::factory()->active()->create();
    $trimester = AcademicPeriod::factory()->create(['year_id' => $year->id]);
    $shift = Shift::factory()->create();
    $nivel = Nivel::factory()->create(['shift_id' => $shift->id]);
    $grade = Grade::factory()->create(['nivel_id' => $nivel->id]);
    $area = Area::factory()->create();
    $subject = Subject::factory()->create(['area_id' => $area->id]);
    $teacher = Teacher::factory()->create();
    $student = Student::factory()->create();

    StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $grade->id,
        'year_id' => $year->id,
        'status' => 'active',
    ]);

    ClassSchedule::factory()->create([
        'year_id' => $year->id,
        'teacher_id' => $teacher->id,
        'subject_id' => $subject->id,
        'grade_id' => $grade->id,
    ]);

    return compact('year', 'trimester', 'grade', 'subject', 'teacher', 'student');
}

it('marks reinforcement student follow-up as completed', function (): void {
    $ctx = incidentsContext();

    $alert = ReinforcementAlert::create([
        'type' => 'individual',
        'status' => 'active',
        'grade_id' => $ctx['grade']->id,
        'subject_id' => $ctx['subject']->id,
        'year_id' => $ctx['year']->id,
        'trimester_id' => $ctx['trimester']->id,
        'teacher_id' => $ctx['teacher']->id,
    ]);

    $intervention = IncidentIntervention::create([
        'type' => 'academico',
        'action_type' => 'Refuerzo académico',
        'student_id' => $ctx['student']->id,
        'teacher_id' => $ctx['teacher']->id,
        'grade_id' => $ctx['grade']->id,
        'subject_id' => $ctx['subject']->id,
        'year_id' => $ctx['year']->id,
        'trimester_id' => $ctx['trimester']->id,
        'date' => now()->toDateString(),
        'status' => 'pending',
    ]);

    $report = IncidentReport::create([
        'code' => 'INF-TEST-0001',
        'sequential_number' => 1,
        'type' => 'academico',
        'student_id' => $ctx['student']->id,
        'grade_id' => $ctx['grade']->id,
        'subject_id' => $ctx['subject']->id,
        'teacher_id' => $ctx['teacher']->id,
        'year_id' => $ctx['year']->id,
        'trimester_id' => $ctx['trimester']->id,
        'date' => now()->toDateString(),
        'status' => 'draft',
    ]);

    $row = ReinforcementAlertStudent::create([
        'reinforcement_alert_id' => $alert->id,
        'student_id' => $ctx['student']->id,
        'detected_average' => 6.5,
        'status' => 'pending',
        'incident_intervention_id' => $intervention->id,
        'incident_report_id' => $report->id,
    ]);

    Livewire::actingAs($ctx['teacher']->user)
        ->test('pages::system.teachers-management.teachers.incidents.index')
        ->set('category', 'academicas')
        ->set('tab', 'intervenir')
        ->call('markReinforcementStudentDone', $row->id)
        ->assertHasNoErrors();

    expect($row->fresh()->status)->toBe('completed')
        ->and($intervention->fresh()->status)->toBe('completed')
        ->and($report->fresh()->status)->toBe('sent');
});
