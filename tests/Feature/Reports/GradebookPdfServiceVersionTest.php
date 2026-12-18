<?php

use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Services\Academic\PdfReportCache;
use App\Services\Reports\GradebookPdfService;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;

beforeEach(function (): void {
    Cache::flush();
});

it('versiona el nombre del reporte formativo al invalidar el bucket de la asignatura', function (): void {
    $context = academicContext();

    $ctx = [
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
    ];

    $service = app(GradebookPdfService::class);

    $before = $service->filename(GradebookPdfService::FORMATIVE, $ctx);

    app(PdfReportCache::class)->invalidateForSubjectGrade((int) $context['subject']->id, (int) $context['grade']->id);

    $after = $service->filename(GradebookPdfService::FORMATIVE, $ctx);

    expect($before)->toEndWith('.pdf')
        ->and($after)->toEndWith('.pdf')
        ->and($before)->not->toBe($after);
});

it('versiona el reporte individual del estudiante al invalidar su bucket', function (): void {
    $context = academicContext();
    createTutorSchedule($context);

    $student = Student::factory()->create();
    StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $context['grade']->id,
        'year_id' => $context['year']->id,
        'academic_year' => $context['year']->year_name,
    ]);

    $ctx = [
        'teacher_id' => $context['teacher']->id,
        'student_id' => $student->id,
        'trimester_id' => $context['trimester']->id,
    ];

    $service = app(GradebookPdfService::class);

    $before = $service->filename(GradebookPdfService::TUTOR_STUDENT_TRI, $ctx);

    app(PdfReportCache::class)->invalidateForStudent((int) $student->id);

    $after = $service->filename(GradebookPdfService::TUTOR_STUDENT_TRI, $ctx);

    expect($before)->not->toBe($after);
});

it('versiona el reporte de todos los estudiantes al invalidar una asignatura del grado', function (): void {
    $context = academicContext();
    createTutorSchedule($context);

    $ctx = [
        'teacher_id' => $context['teacher']->id,
        'trimester_id' => $context['trimester']->id,
    ];

    $service = app(GradebookPdfService::class);

    $before = $service->filename(GradebookPdfService::TUTOR_ALL_TRI, $ctx);

    app(PdfReportCache::class)->invalidateForSubjectGrade((int) $context['subject']->id, (int) $context['grade']->id);

    $after = $service->filename(GradebookPdfService::TUTOR_ALL_TRI, $ctx);

    expect($before)->not->toBe($after);
});

it('genera nombres distintos para cada parcial en el reporte masivo formativo', function (): void {
    $context = academicContext();
    createTutorSchedule($context);

    $service = app(GradebookPdfService::class);
    $baseContext = [
        'teacher_id' => $context['teacher']->id,
        'trimester_id' => $context['trimester']->id,
    ];

    $partialOne = $service->filename(GradebookPdfService::TUTOR_FORMATIVE_PARTIAL_ALL, [
        ...$baseContext,
        'partial_number' => 1,
    ]);
    $partialTwo = $service->filename(GradebookPdfService::TUTOR_FORMATIVE_PARTIAL_ALL, [
        ...$baseContext,
        'partial_number' => 2,
    ]);

    expect($partialOne)->not->toBe($partialTwo)
        ->and($partialOne)->toContain('_Parcial1')
        ->and($partialTwo)->toContain('_Parcial2');
});

it('no repite asignaturas en el reporte formativo del tutor aunque haya varios horarios', function (): void {
    $context = academicContext();
    createTutorSchedule($context);
    ClassSchedule::factory()->create([
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'day' => 'MIERCOLES',
        'start_time' => '08:00',
        'end_time' => '09:00',
    ]);

    $student = Student::factory()->create();
    StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $context['grade']->id,
        'year_id' => $context['year']->id,
        'academic_year' => $context['year']->year_name,
    ]);

    $pdf = Mockery::mock(DomPdf::class);
    $pdf->shouldReceive('setPaper')->once()->with('a4', 'landscape')->andReturnSelf();
    $pdf->shouldReceive('setOption')->times(7)->andReturnSelf();
    $pdf->shouldReceive('output')->once()->andReturn('pdf-binary');

    Pdf::shouldReceive('loadView')
        ->once()
        ->with('pdf.tutor-student-formative-trimester', Mockery::on(
            fn (array $data): bool => count(array_filter(
                $data['subjectsData'],
                fn (array $subject): bool => $subject['name'] === $context['subject']->subject_name,
            )) === 1,
        ))
        ->andReturn($pdf);

    $result = app(GradebookPdfService::class)->tutorFormativeTri([
        'teacher_id' => $context['teacher']->id,
        'student_id' => $student->id,
        'trimester_id' => $context['trimester']->id,
        'teacher_name' => $context['teacher']->user->fullname,
    ]);

    expect($result['binary'])->toBe('pdf-binary');
});

/**
 * @param  array<string, mixed>  $context
 */
function createTutorSchedule(array $context): void
{
    $tutorSubject = Subject::factory()->create(['subject_name' => 'Acompañamiento integral en el aula']);
    ClassSchedule::factory()->create([
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'subject_id' => $tutorSubject->id,
        'grade_id' => $context['grade']->id,
        'day' => 'MARTES',
        'start_time' => '07:00',
        'end_time' => '08:00',
    ]);
}
