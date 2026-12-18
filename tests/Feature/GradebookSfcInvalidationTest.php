<?php

declare(strict_types=1);

use App\Jobs\RecalculateCourseAverages;
use App\Models\Academic\GradeBook\Summaries\Subjects\Activity;
use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\StudentManagement\Academics\HomeworkPending;
use App\Services\TeacherManagement\CourseAveragesComputer;
use App\Services\TeacherManagement\GradebookCache;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

/**
 * Contexto del SFC del libro de calificaciones: docente con horario, período
 * con ventana abierta, dos estudiantes matriculados y un bloque con una
 * actividad (con nota opcional del primer estudiante).
 *
 * @return array<string, mixed>
 */
function gradebookSfcContext(bool $withGrade = false): array
{
    $context = academicContext();

    $students = Student::factory()->count(2)->create();
    $students->each(fn (Student $student) => StudentEnrollment::factory()->create([
        'student_id' => $student->id,
        'grade_id' => $context['grade']->id,
        'year_id' => $context['year']->id,
        'academic_year' => $context['year']->year_name,
    ]));

    $block = AssessmentBlock::factory()->create([
        'subject_id' => $context['subject']->id,
        'grade_id' => $context['grade']->id,
        'trimester_id' => $context['trimester']->id,
        'year_id' => $context['year']->id,
        'teacher_id' => $context['teacher']->id,
        'name' => 'Bloque 1',
    ]);

    $activity = Activity::factory()->create([
        'assessment_block_id' => $block->id,
        'max_score' => 10,
    ]);

    if ($withGrade) {
        ActivityGrade::create([
            'activity_id' => $activity->id,
            'student_id' => $students[0]->id,
            'grade' => 9.0,
            'recorded_by' => $context['teacher']->user->id,
        ]);
    }

    return [...$context, 'students' => $students, 'block' => $block, 'activity' => $activity];
}

function gradebookSfcKey(array $context): string
{
    return app(GradebookCache::class)->key(
        $context['year']->id,
        $context['subject']->id,
        $context['grade']->id,
        $context['teacher']->id,
        $context['trimester']->id,
    );
}

function staleAggregates(int $studentId): array
{
    return ['formative' => [$studentId => 5.5], 'total' => [$studentId => 4.4], 'hasData' => true];
}

/**
 * La validación del SFC exige fechas en días laborables; hoy (fin de semana)
 * rompería el test, así que la fecha de actividad se ancla al próximo lunes.
 */
function nextWeekdayDate(): string
{
    $date = Carbon::today();

    while ($date->isWeekend()) {
        $date = $date->addDay();
    }

    return $date->toDateString();
}

function assertRecalcDispatchedFor(array $context): void
{
    Bus::assertDispatched(RecalculateCourseAverages::class, fn (RecalculateCourseAverages $job) => $job->yearId === $context['year']->id
        && $job->subjectId === $context['subject']->id
        && $job->gradeId === $context['grade']->id
        && $job->teacherId === $context['teacher']->id
        && $job->trimesterId === $context['trimester']->id);
}

/**
 * Ejecuta el job real (como lo haría el worker) para verificar que, tras la
 * invalidación de la escritura, recalienta la clase con datos frescos.
 */
function rearmRecalc(array $context): void
{
    (new RecalculateCourseAverages(
        $context['year']->id,
        $context['subject']->id,
        $context['grade']->id,
        $context['teacher']->id,
        $context['trimester']->id,
    ))->handle(app(CourseAveragesComputer::class), app(GradebookCache::class));
}

it('saveGrade invalida los agregados de la clase y despacha el recálculo', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext();
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveGrade', $context['activity']->id, $studentId, '9');

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    $aggregates = Cache::get($key);
    expect($aggregates['total'][$studentId])->toBe(7.2);
});

it('saveExamGrade invalida los agregados de la clase y despacha el recálculo', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext();
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveExamGrade', $studentId, '8');

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    $aggregates = Cache::get($key);
    expect($aggregates['total'][$studentId])->toBe(1.12);
});

it('saveProjectGrade invalida los agregados de la clase y despacha el recálculo', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext();
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveProjectGrade', $studentId, '5');

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    $aggregates = Cache::get($key);
    expect($aggregates['total'][$studentId])->toBe(0.3);
});

it('saveActivity invalida los agregados de la clase y despacha el recálculo', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext(withGrade: true);
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->set('activityBlockId', (int) $context['block']->id)
        ->set('activityForm', [
            'name' => 'Actividad 2',
            'topic' => 'Tema 2',
            'description' => '',
            'date' => nextWeekdayDate(),
            'max_score' => 10,
        ])
        ->call('saveActivity');

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    $aggregates = Cache::get($key);
    expect($aggregates['formative'][$studentId])->toBe(4.5);
});

it('permite actualizar una actividad con una fecha pasada', function (): void {
    $context = gradebookSfcContext();
    $pastDate = '2020-01-06';
    Activity::query()->findOrFail($context['activity']->id)->update(['date' => $pastDate]);

    $component = Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('openEditActivity', (int) $context['block']->id, (int) $context['activity']->id)
        ->assertSet('editingActivityId', (int) $context['activity']->id)
        ->assertSet('activityForm.date', $pastDate);

    expect($component->html())->not->toContain('min="'.Carbon::today()->format('Y-m-d').'"');

    $component->set('activityForm', [
        'name' => 'Actividad editada',
        'topic' => 'Tema editado',
        'description' => '',
        'date' => $pastDate,
        'max_score' => 10,
    ])
        ->call('saveActivity')
        ->assertHasNoErrors();

    expect($context['activity']->fresh()->name)->toBe('Actividad editada')
        ->and($context['activity']->fresh()->date->toDateString())->toBe($pastDate);
});

it('sigue exigiendo fecha actual o futura al crear una actividad', function (): void {
    $context = gradebookSfcContext();

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('openCreateActivity', (int) $context['block']->id)
        ->set('activityForm', [
            'name' => 'Actividad pasada',
            'topic' => 'Tema',
            'description' => '',
            'date' => '2020-01-06',
            'max_score' => 10,
        ])
        ->call('saveActivity')
        ->assertHasErrors('activityForm.date');

    expect(Activity::query()->where('name', 'Actividad pasada')->exists())->toBeFalse();
});

it('saveBlock invalida los agregados de la clase y despacha el recálculo', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext();
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->set('editingBlockId', (int) $context['block']->id)
        ->set('blockForm', [
            'name' => 'Bloque renovado',
            'description' => '',
            'internal_percentage' => null,
            'order' => 1,
            'numero_parcial' => 1,
        ])
        ->call('saveBlock');

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    expect(Cache::has($key))->toBeTrue();
});

it('permite crear un bloque sin porcentaje interno', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext();

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('openCreateBlock')
        ->set('blockForm', [
            'name' => 'Bloque sin peso',
            'description' => '',
            'internal_percentage' => null,
            'order' => 1,
            'numero_parcial' => 1,
        ])
        ->call('saveBlock')
        ->assertSet('showBlockModal', false)
        ->assertHasNoErrors();

    $block = AssessmentBlock::query()
        ->where('name', 'Bloque sin peso')
        ->where('year_id', $context['year']->id)
        ->where('subject_id', $context['subject']->id)
        ->where('grade_id', $context['grade']->id)
        ->first();

    expect($block)->not->toBeNull()
        ->and($block->internal_percentage)->toBeNull();
});

it('deleteActivity invalida los agregados y el recálculo los computa sin la actividad', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext(withGrade: true);
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('deleteActivity', $context['activity']->id);

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    $aggregates = Cache::get($key);
    expect($aggregates['formative'])->toBe([])
        ->and($aggregates['total'][$studentId])->toBeNull();
});

it('deleteBlock invalida los agregados y el recálculo los computa sin el bloque', function (): void {
    Bus::fake();
    Cache::flush();
    $context = gradebookSfcContext(withGrade: true);
    $key = gradebookSfcKey($context);
    $studentId = (int) $context['students'][0]->id;

    Cache::put($key, staleAggregates($studentId), now()->addMinutes(5));

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('deleteBlock', $context['block']->id);

    expect(Cache::get($key))->toBeNull();
    assertRecalcDispatchedFor($context);

    rearmRecalc($context);

    $aggregates = Cache::get($key);
    expect($aggregates['hasData'])->toBeFalse()
        ->and($aggregates['formative'])->toBe([]);
});

it('no genera tareas pendientes para actividades que aun no vencen', function (): void {
    Bus::fake([RecalculateCourseAverages::class]);
    $context = gradebookSfcContext();

    Activity::query()->findOrFail($context['activity']->id)->update([
        'date' => Carbon::tomorrow()->toDateString(),
    ]);

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveGrade', $context['activity']->id, (int) $context['students'][0]->id, '9');

    expect(HomeworkPending::where('activity_id', $context['activity']->id)->count())->toBe(0);
});

it('genera tareas pendientes para actividades vencidas', function (): void {
    Bus::fake([RecalculateCourseAverages::class]);
    $context = gradebookSfcContext();

    Activity::query()->findOrFail($context['activity']->id)->update([
        'date' => Carbon::yesterday()->toDateString(),
    ]);

    Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveGrade', $context['activity']->id, (int) $context['students'][0]->id, '9');

    $pending = HomeworkPending::where('activity_id', $context['activity']->id)
        ->where('status', 'not_submitted')
        ->pluck('student_id')
        ->toArray();

    expect($pending)->toContain((int) $context['students'][1]->id)
        ->and($pending)->not->toContain((int) $context['students'][0]->id);
});

it('marca el examen como guardado al calificarlo', function (): void {
    Bus::fake([RecalculateCourseAverages::class]);
    $context = gradebookSfcContext();
    $studentId = (int) $context['students'][0]->id;

    $component = Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveExamGrade', $studentId, '8');

    expect($component->get('savedGradeKeys'))->toHaveKey('exam_'.$studentId);
});

it('marca el proyecto como guardado al calificarlo', function (): void {
    Bus::fake([RecalculateCourseAverages::class]);
    $context = gradebookSfcContext();
    $studentId = (int) $context['students'][0]->id;

    $component = Livewire::actingAs($context['teacher']->user)
        ->test('pages::system.teachers-management.teachers.gradebook.index')
        ->assertOk()
        ->call('saveProjectGrade', $studentId, '7');

    expect($component->get('savedGradeKeys'))->toHaveKey('project_'.$studentId);
});
