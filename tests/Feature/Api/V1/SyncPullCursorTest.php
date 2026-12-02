<?php

use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\TeacherManagement\Attendances\Attendance;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * Regresiones del cursor de GET /sync/pull (offline-contract.md §8):
 * watermark por colección + keyset `(updated_at, id)` para que la
 * paginación converja sin repetir la misma página indefinidamente.
 */

/**
 * @return array<string, mixed>
 */
function pullCursorDecode(string $cursor): array
{
    return json_decode((string) base64_decode($cursor, true), true, flags: JSON_THROW_ON_ERROR);
}

/**
 * Crea N asistencias del horario del docente con el MISMO `updated_at`
 * (frontera con timestamps iguales: el desempate debe ser por `id`).
 *
 * @param  array<string, mixed>  $context
 * @return Collection<int, Attendance>
 */
function pullCursorAttendanceRows(array $context, int $count, CarbonInterface $updatedAt): Collection
{
    return collect(range(1, $count))->map(fn (): Attendance => Attendance::factory()->create([
        'class_schedule_id' => $context['schedule']->id,
        'teacher_id' => $context['teacher']->id,
        'year_id' => $context['year']->id,
        'updated_at' => $updatedAt,
    ]));
}

/**
 * @param  array<int, int|string>  $ids
 */
function pullCursorAssertUnique(Collection $ids, int $expected): void
{
    expect($ids->unique()->count())->toBe($expected)
        ->and($ids->count())->toBe($expected);
}

it('pagina attendance con has_more y avanza el watermark en cada página', function (): void {
    $context = syncContext();
    $headers = bearerTokenFor($context['teacher']->user);
    $rows = pullCursorAttendanceRows($context, 5, now()->subMinute());

    $url = fn (?string $cursor = null): string => '/api/v1/sync/pull?'.http_build_query(array_filter([
        'collections' => 'attendance',
        'limit' => 2,
        'cursor' => $cursor,
    ]));

    $first = $this->getJson($url(), $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data.changes.attendance.upserts')
        ->assertJsonPath('data.has_more.attendance', true);

    $decoded = pullCursorDecode($first->json('data.cursor'));
    expect($decoded)->toHaveKey('attendance')->toHaveKey('attendance_id');

    $ids = collect($first->json('data.changes.attendance.upserts'))->pluck('id');
    $cursor = $first->json('data.cursor');

    $second = $this->getJson($url($cursor), $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data.changes.attendance.upserts')
        ->assertJsonPath('data.has_more.attendance', true);

    $secondIds = collect($second->json('data.changes.attendance.upserts'))->pluck('id');
    expect($ids->intersect($secondIds))->toBeEmpty();
    $ids = $ids->merge($secondIds);

    $third = $this->getJson($url($second->json('data.cursor')), $headers)
        ->assertOk()
        ->assertJsonCount(1, 'data.changes.attendance.upserts')
        ->assertJsonPath('data.has_more.attendance', false);

    $ids = $ids->merge(collect($third->json('data.changes.attendance.upserts'))->pluck('id'));

    pullCursorAssertUnique($ids, 5);
    expect($ids->sort()->values()->all())->toBe($rows->pluck('id')->sort()->values()->all());
    expect($third->json('data.cursor'))->not->toBe($second->json('data.cursor'));
});

it('mezcla gradebook y attendance conservando el estado de ambas colecciones', function (): void {
    $context = syncGradebookContext();
    $headers = bearerTokenFor($context['teacher']->user);

    ActivityGrade::factory()->create([
        'activity_id' => $context['activity']->id,
        'student_id' => $context['students'][0]->id,
        'grade' => 8.5,
        'recorded_by' => $context['teacher']->user_id,
        'updated_at' => now()->subMinute(),
    ]);

    pullCursorAttendanceRows($context, 5, now()->subMinute());

    $url = fn (?string $cursor = null): string => '/api/v1/sync/pull?'.http_build_query(array_filter([
        'collections' => 'gradebook,attendance',
        'limit' => 2,
        'cursor' => $cursor,
    ]));

    $first = $this->getJson($url(), $headers)
        ->assertOk()
        ->assertJsonCount(1, 'data.changes.gradebook.upserts')
        ->assertJsonCount(2, 'data.changes.attendance.upserts')
        ->assertJsonPath('data.has_more.gradebook', false)
        ->assertJsonPath('data.has_more.attendance', true);

    $decoded = pullCursorDecode($first->json('data.cursor'));
    expect($decoded)->toHaveKey('gradebook')->toHaveKey('gradebook_id')
        ->toHaveKey('attendance')->toHaveKey('attendance_id');

    $ids = collect($first->json('data.changes.attendance.upserts'))->pluck('id');
    $cursor = $first->json('data.cursor');
    $converged = false;

    for ($page = 0; $page < 5 && ! $converged; $page++) {
        $response = $this->getJson($url($cursor), $headers)->assertOk();

        // El progreso de attendance nunca se pierde en el cursor.
        expect(pullCursorDecode($response->json('data.cursor')))
            ->toHaveKey('attendance')->toHaveKey('gradebook');

        // gradebook ya convergió: no debe re-entrega filas.
        expect($response->json('data.changes.gradebook.upserts'))->toBeEmpty()
            ->and($response->json('data.has_more.gradebook'))->toBeFalse();

        $ids = $ids->merge(collect($response->json('data.changes.attendance.upserts'))->pluck('id'));
        $converged = $response->json('data.has_more.attendance') === false;
        $cursor = $response->json('data.cursor');
    }

    expect($converged)->toBeTrue();
    pullCursorAssertUnique($ids, 5);
});

it('sin cambios devuelve has_more false y un cursor con ambas colecciones', function (): void {
    $context = syncContext();
    $headers = bearerTokenFor($context['teacher']->user);

    $first = $this->getJson(pullUrl(), $headers)
        ->assertOk()
        ->assertJsonPath('data.has_more.attendance', false)
        ->assertJsonPath('data.has_more.gradebook', false);

    $decoded = pullCursorDecode($first->json('data.cursor'));
    expect($decoded)->toHaveKey('attendance')->toHaveKey('gradebook');

    $this->getJson(pullUrl('attendance,gradebook', $first->json('data.cursor')), $headers)
        ->assertOk()
        ->assertJsonCount(0, 'data.changes.attendance.upserts')
        ->assertJsonCount(0, 'data.changes.gradebook.upserts')
        ->assertJsonPath('data.has_more.attendance', false)
        ->assertJsonPath('data.has_more.gradebook', false);
});

it('desempata por id cuando varias filas comparten updated_at', function (): void {
    $context = syncContext();
    $headers = bearerTokenFor($context['teacher']->user);
    $rows = pullCursorAttendanceRows($context, 5, now()->subMinute()->startOfSecond());

    $url = fn (?string $cursor = null): string => '/api/v1/sync/pull?'.http_build_query(array_filter([
        'collections' => 'attendance',
        'limit' => 2,
        'cursor' => $cursor,
    ]));

    $ids = collect();
    $cursor = null;
    $converged = false;

    for ($page = 0; $page < 5 && ! $converged; $page++) {
        $response = $this->getJson($url($cursor), $headers)->assertOk();
        $ids = $ids->merge(collect($response->json('data.changes.attendance.upserts'))->pluck('id'));
        $converged = $response->json('data.has_more.attendance') === false;
        $cursor = $response->json('data.cursor');
    }

    expect($converged)->toBeTrue();
    pullCursorAssertUnique($ids, 5);
    expect($ids->sort()->values()->all())->toBe($rows->pluck('id')->sort()->values()->all());
});

it('garantiza progreso real cuando has_more es true (anti-bucle)', function (): void {
    $context = syncContext();
    $headers = bearerTokenFor($context['teacher']->user);
    pullCursorAttendanceRows($context, 3, now()->subMinute());

    $url = fn (?string $cursor = null): string => '/api/v1/sync/pull?'.http_build_query(array_filter([
        'collections' => 'attendance',
        'limit' => 1,
        'cursor' => $cursor,
    ]));

    $first = $this->getJson($url(), $headers)
        ->assertOk()
        ->assertJsonPath('data.has_more.attendance', true);

    $second = $this->getJson($url($first->json('data.cursor')), $headers)
        ->assertOk()
        ->assertJsonPath('data.has_more.attendance', true);

    $firstIds = collect($first->json('data.changes.attendance.upserts'))->pluck('id');
    $secondIds = collect($second->json('data.changes.attendance.upserts'))->pluck('id');

    expect($secondIds)->not->toBeEmpty()
        ->and($firstIds->intersect($secondIds))->toBeEmpty()
        ->and($second->json('data.cursor'))->not->toBe($first->json('data.cursor'));
});

it('migra cursores viejos sin la clave attendance sin entrar en bucle', function (): void {
    $context = syncContext();
    $headers = bearerTokenFor($context['teacher']->user);
    pullCursorAttendanceRows($context, 5, now()->subMinute());

    // Cursor observado en producción: solo gradebook, sin attendance.
    $legacyCursor = base64_encode((string) json_encode([
        'v' => 1,
        'gradebook' => '1970-01-01 00:00:00',
    ]));

    $url = fn (?string $cursor): string => '/api/v1/sync/pull?'.http_build_query([
        'collections' => 'gradebook,attendance',
        'limit' => 2,
        'cursor' => $cursor,
    ]);

    $first = $this->getJson($url($legacyCursor), $headers)
        ->assertOk()
        ->assertJsonCount(2, 'data.changes.attendance.upserts')
        ->assertJsonPath('data.has_more.attendance', true)
        ->assertJsonPath('data.has_more.gradebook', false);

    // El nuevo cursor recupera la clave faltante con default seguro.
    $decoded = pullCursorDecode($first->json('data.cursor'));
    expect($decoded)->toHaveKey('attendance')->toHaveKey('attendance_id');

    $ids = collect($first->json('data.changes.attendance.upserts'))->pluck('id');
    $cursor = $first->json('data.cursor');
    $converged = false;

    for ($page = 0; $page < 5 && ! $converged; $page++) {
        $response = $this->getJson($url($cursor), $headers)->assertOk();
        $ids = $ids->merge(collect($response->json('data.changes.attendance.upserts'))->pluck('id'));
        $converged = $response->json('data.has_more.attendance') === false;
        $cursor = $response->json('data.cursor');
    }

    expect($converged)->toBeTrue();
    pullCursorAssertUnique($ids, 5);
});
