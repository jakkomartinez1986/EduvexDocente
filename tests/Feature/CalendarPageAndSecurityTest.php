<?php

declare(strict_types=1);

use App\Livewire\Calendar\TrimesterSummary;
use App\Models\Security\Authorizations\Role;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Services\AcademicYearService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    Cache::flush();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach (['SUPER-ADMIN', 'ADMIN', 'RECTOR', 'VICERRECTOR', 'INSPECTOR', 'DIR-AREA', 'DECE', 'TUTOR', 'DOCENTE', 'ESTUDIANTE', 'REPRESENTANTE'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['description' => $name]);
    }
});

function calendarPageUser(string $role): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'must_change_password' => false]);
    $user->assignRole($role);

    return $user;
}

function calendarPageSeed(): array
{
    $year = ScolarYear::factory()->active()->create([
        'year_name' => '2026-2027',
        'start_date' => '2026-09-01',
        'end_date' => '2027-07-15',
        'status' => 1,
    ]);

    $t1 = AcademicPeriod::factory()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Primer Trimestre',
        'start_date' => '2026-10-01',
        'end_date' => '2027-01-30',
        'exam_start_date' => '2026-10-19',
        'exam_end_date' => '2026-10-23',
        'grading_open_date' => '2026-10-26',
        'grading_close_date' => '2026-10-30',
        'is_supletorio' => false,
        'status' => 1,
    ]);

    Cache::forget(AcademicYearService::cacheKey());

    return ['year' => $year, 't1' => $t1];
}

it('redirige a invitados y abre calendario y dashboard a todos los roles autenticados', function (string $role, bool $manages): void {
    calendarPageSeed();
    $user = calendarPageUser($role);

    $this->get('/calendario')->assertRedirect(route('login'));

    $this->actingAs($user)->get('/calendario')
        ->assertOk()
        ->assertSee('Calendario Escolar')
        ->assertSee(route('calendar.index'), false);

    $component = Livewire::actingAs($user)->test('pages::calendar.index')
        ->assertOk()
        ->assertSee('Calendario Escolar');

    expect($component->instance()->canManage())->toBe($manages);

    $html = $component->html();
    if ($manages) {
        expect($html)->toContain('openImportModal');
    } else {
        expect($html)->not->toContain('openImportModal');
    }
})->with([
    ['SUPER-ADMIN', true],
    ['ADMIN', true],
    ['RECTOR', false],
    ['VICERRECTOR', false],
    ['INSPECTOR', false],
    ['DIR-AREA', false],
    ['DECE', false],
    ['TUTOR', false],
    ['DOCENTE', false],
    ['REPRESENTANTE', false],
]);

it('mantiene la politica global que impide entrar al panel web a un ESTUDIANTE puro', function (): void {
    calendarPageSeed();
    $student = calendarPageUser('ESTUDIANTE');

    $this->actingAs($student)->get('/calendario')->assertRedirect(route('login'));
    $this->actingAs($student)->get(route('admin.settings.years.index'))->assertRedirect(route('login'));

    Livewire::actingAs($student)->test('pages::calendar.index')
        ->assertOk()
        ->assertSee('Calendario Escolar');
});

it('bloquea con 403 cada metodo de gestion de calendario para no administradores', function (string $role): void {
    $ctx = calendarPageSeed();
    $user = calendarPageUser($role);

    $event = CalendarEvent::factory()->create([
        'year_id' => $ctx['year']->id,
        'title' => 'Evento protegido',
    ]);

    $actions = [
        ['openCreateEventModal', ['2026-10-10']],
        ['openEditEventModal', [$event->id]],
        ['saveEvent', []],
        ['saveEventAndCreateAnother', []],
        ['confirmDeleteEvent', [$event->id]],
        ['deleteEvent', []],
        ['openImportModal', []],
        ['previewImport', []],
        ['confirmEventImport', []],
        ['cancelEventImport', []],
        ['downloadEventsTemplate', []],
    ];

    foreach ($actions as [$method, $params]) {
        Livewire::actingAs($user)
            ->test('pages::calendar.index')
            ->call($method, ...$params)
            ->assertForbidden();
    }

    $this->assertDatabaseHas('calendar_events', ['id' => $event->id, 'title' => 'Evento protegido']);
})->with(['RECTOR', 'DOCENTE', 'ESTUDIANTE', 'REPRESENTANTE']);

it('restringe rutas y acciones de gestion en settings a ADMIN y SUPER-ADMIN y deja lectura abierta', function (string $role): void {
    $ctx = calendarPageSeed();
    $user = calendarPageUser($role);

    $day = CalendarDay::factory()->create([
        'year_id' => $ctx['year']->id,
        'date' => '2026-10-05',
    ]);

    $manageRoutes = [
        ['admin.settings.years.create', []],
        ['admin.settings.years.edit', ['id' => $ctx['year']->id]],
        ['admin.settings.trimesters.create', []],
        ['admin.settings.trimesters.edit', ['id' => $ctx['t1']->id]],
        ['admin.settings.calendar-scolars.create', []],
        ['admin.settings.calendar-scolars.import', []],
        ['admin.settings.calendar-scolars.edit', ['id' => $day->id]],
    ];

    foreach ($manageRoutes as [$routeName, $params]) {
        $this->actingAs($user)->get(route($routeName, $params))->assertForbidden();
    }

    $readRoutes = [
        ['admin.settings.years.index', []],
        ['admin.settings.years.show', ['id' => $ctx['year']->id]],
        ['admin.settings.trimesters.index', []],
        ['admin.settings.trimesters.show', ['id' => $ctx['t1']->id]],
        ['admin.settings.calendar-scolars.index', []],
        ['admin.settings.calendar-scolars.show', ['id' => $day->id]],
    ];

    foreach ($readRoutes as [$routeName, $params]) {
        $this->actingAs($user)->get(route($routeName, $params))->assertOk();
    }

    Livewire::actingAs($user)->test('pages::system.settings.year.scolar-years.index')
        ->call('confirmToggle', $ctx['year']->id)
        ->assertForbidden();

    Livewire::actingAs($user)->test('pages::system.settings.year.academic-periods.index')
        ->call('confirmToggle', $ctx['t1']->id)
        ->assertForbidden();

    Livewire::actingAs($user)->test('pages::system.settings.year.academic-periods.index')
        ->call('toggleStatus', $ctx['t1']->id)
        ->assertForbidden();
})->with(['DOCENTE', 'RECTOR', 'TUTOR', 'REPRESENTANTE']);

it('permite a ADMIN y SUPER-ADMIN entrar a create y edit sin caer en show', function (string $role): void {
    $ctx = calendarPageSeed();
    $user = calendarPageUser($role);

    $day = CalendarDay::factory()->create([
        'year_id' => $ctx['year']->id,
        'date' => '2026-10-05',
    ]);

    $this->actingAs($user)
        ->get(route('admin.settings.years.create'))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.scolar-years.create');

    $this->actingAs($user)
        ->get(route('admin.settings.years.edit', ['id' => $ctx['year']->id]))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.scolar-years.edit');

    $this->actingAs($user)
        ->get(route('admin.settings.trimesters.create'))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.academic-periods.create');

    $this->actingAs($user)
        ->get(route('admin.settings.trimesters.edit', ['id' => $ctx['t1']->id]))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.academic-periods.edit')
        ->assertSee('Exámenes', false);

    $this->actingAs($user)
        ->get(route('admin.settings.calendar-scolars.create'))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.calendar-days.create');

    $this->actingAs($user)
        ->get(route('admin.settings.calendar-scolars.import'))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.calendar-days.import');

    $this->actingAs($user)
        ->get(route('admin.settings.calendar-scolars.edit', ['id' => $day->id]))
        ->assertOk()
        ->assertSeeLivewire('pages::system.settings.year.calendar-days.edit');
})->with(['ADMIN', 'SUPER-ADMIN']);

it('combina filtros de categoria, busqueda, vista mes/agenda, navegacion y modal de dia', function (): void {
    $ctx = calendarPageSeed();
    $teacher = calendarPageUser('DOCENTE');

    CalendarEvent::factory()->create([
        'year_id' => $ctx['year']->id,
        'trimester_id' => $ctx['t1']->id,
        'title' => 'Proyecto de Robótica Interescolar',
        'category' => 'project',
        'start_date' => '2026-10-14',
        'end_date' => '2026-10-16',
        'is_non_working' => false,
    ]);

    CalendarEvent::factory()->create([
        'year_id' => $ctx['year']->id,
        'trimester_id' => $ctx['t1']->id,
        'title' => 'Feriado de Independencia Local',
        'category' => 'public_holiday',
        'start_date' => '2026-10-20',
        'end_date' => '2026-10-20',
        'is_non_working' => true,
    ]);

    CalendarDay::factory()->create([
        'year_id' => $ctx['year']->id,
        'date' => '2026-10-09',
        'is_holiday' => true,
        'activity' => 'Descanso manual de octubre',
    ]);

    $test = Livewire::actingAs($teacher)->test('pages::calendar.index')
        ->set('yearId', $ctx['year']->id)
        ->set('month', '2026-10')
        ->assertSee('Proyecto de Robótica Interescolar')
        ->assertSee('Feriado de Independencia Local');

    $cellFor = function (array $weeks, string $date): array {
        foreach ($weeks as $week) {
            foreach ($week as $cell) {
                if ($cell['date'] === $date) {
                    return $cell;
                }
            }
        }

        throw new RuntimeException("No existe la celda {$date} en la grilla.");
    };

    $cell = $cellFor($test->instance()->calendarData['weeks'], '2026-10-14');
    expect($cell['in_month'])->toBeTrue()
        ->and(collect($cell['items'])->pluck('full_title'))->toContain('Proyecto de Robótica Interescolar');

    $holidayCell = $cellFor($test->instance()->calendarData['weeks'], '2026-10-09');
    expect($holidayCell['is_holiday'])->toBeTrue()
        ->and($holidayCell['holiday_activity'])->toBe('Descanso manual de octubre');

    $test->call('toggleCategory', 'project')
        ->assertSet('selectedCategories', fn (array $categories): bool => ! in_array('project', $categories, true));

    $test->call('openDay', '2026-10-15')
        ->assertSet('showDayModal', true)
        ->assertSet('selectedDate', '2026-10-15');
    expect(collect($test->instance()->calendarData['selectedDayItems'])->pluck('title'))
        ->not->toContain('Proyecto de Robótica Interescolar');

    $test->call('selectAllCategories');
    $test->call('openDay', '2026-10-15');
    expect(collect($test->instance()->calendarData['selectedDayItems'])->pluck('title'))
        ->toContain('Proyecto de Robótica Interescolar');

    $test->call('clearCategories')->assertSet('selectedCategories', []);
    expect($test->instance()->calendarData['selectedDayItems'])->toBeEmpty();
    $test->assertSee('No hay categorías seleccionadas.');

    $test->call('selectAllCategories')
        ->call('openDay', '2026-10-19');
    expect(collect($test->instance()->calendarData['selectedDayItems'])->pluck('full_title'))
        ->toContain('Inicio de exámenes · Primer Trimestre');

    $test->set('search', 'Robótica');
    expect(collect($test->instance()->calendarData['agenda'])->flatMap(fn (array $group) => array_column($group['items'], 'title')))
        ->toContain('Proyecto de Robótica Interescolar')
        ->not->toContain('Feriado de Independencia Local');

    $test->set('search', '')
        ->call('setViewMode', 'agenda')
        ->assertSet('viewMode', 'agenda')
        ->assertSee('Proyecto de Robótica Interescolar');

    $test->call('previousMonth')->assertSet('month', '2026-09')
        ->call('nextMonth')->assertSet('month', '2026-10')
        ->call('nextMonth')->assertSet('month', '2026-11')
        ->call('goToToday')->assertSet('month', now()->format('Y-m'));

    $test->set('month', '2026-10')
        ->set('selectedDate', null)
        ->call('openDay', 'fecha-invalida')
        ->assertSet('selectedDate', null);
});

it('permite al admin crear, validar, guardar y crear otro, editar y borrar eventos', function (): void {
    $ctx = calendarPageSeed();
    $admin = calendarPageUser('ADMIN');

    $otherYear = ScolarYear::factory()->create(['year_name' => '2027-2028', 'status' => 0]);
    $otherPeriod = AcademicPeriod::factory()->create([
        'year_id' => $otherYear->id,
        'trimester_name' => 'Periodo de otro año',
    ]);

    $test = Livewire::actingAs($admin)->test('pages::calendar.index')
        ->call('openCreateEventModal', '2026-10-12')
        ->assertSet('showEventModal', true)
        ->assertSet('is_non_working', false)
        ->assertSet('start_date', '2026-10-12')
        ->assertSet('end_date', '2026-10-12')
        ->assertSet('trimester_id', $ctx['t1']->id);

    $test->set('category', 'public_holiday')->assertSet('is_non_working', true);
    $test->set('category', 'exam')->assertSet('is_non_working', false);

    $test->set('title', '')
        ->call('saveEvent')
        ->assertHasErrors(['title' => 'required'])
        ->assertSee('El título del evento es obligatorio.');

    $test->set('title', 'Evento inválido')
        ->set('start_date', '2026-10-15')
        ->set('end_date', '2026-10-10')
        ->call('saveEvent')
        ->assertHasErrors(['end_date'])
        ->assertSee('La fecha de fin debe ser igual o posterior a la fecha de inicio.');

    $test->set('start_date', '2026-10-12')
        ->set('end_date', '2026-10-13')
        ->set('trimester_id', $otherPeriod->id)
        ->call('saveEvent')
        ->assertHasErrors(['trimester_id'])
        ->assertSee('El trimestre seleccionado no pertenece al año lectivo elegido.');

    $test->set('trimester_id', $ctx['t1']->id)
        ->set('category', 'institutional_holiday')
        ->set('is_non_working', true)
        ->set('location', 'Auditorio')
        ->call('saveEvent')
        ->assertHasNoErrors()
        ->assertSet('showEventModal', false);

    $created = CalendarEvent::query()->where('title', 'Evento inválido')->firstOrFail();
    expect($created->is_non_working)->toBeTrue()
        ->and($created->location)->toBe('Auditorio')
        ->and($created->trimester_id)->toBe($ctx['t1']->id)
        ->and((bool) CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', '2026-10-12')->firstOrFail()->is_holiday)->toBeTrue()
        ->and((bool) CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', '2026-10-12')->firstOrFail()->synced_non_working)->toBeTrue();

    $test->call('openCreateEventModal', '2026-10-21')
        ->set('title', 'Reunión de Padres')
        ->set('category', 'academic')
        ->call('saveEventAndCreateAnother')
        ->assertHasNoErrors()
        ->assertSet('showEventModal', true)
        ->assertSet('title', '')
        ->assertSet('location', '')
        ->assertSet('start_date', '2026-10-21')
        ->assertSet('end_date', '2026-10-21')
        ->assertSet('category', 'academic');

    expect(CalendarEvent::query()->where('title', 'Reunión de Padres')->count())->toBe(1);

    $test->call('openEditEventModal', $created->id)
        ->assertSet('editingEventId', $created->id)
        ->assertSet('title', 'Evento inválido')
        ->set('title', 'Feriado Institucional Renombrado')
        ->call('saveEvent')
        ->assertHasNoErrors()
        ->assertSet('showEventModal', false);

    $this->assertDatabaseHas('calendar_events', [
        'id' => $created->id,
        'title' => 'Feriado Institucional Renombrado',
    ]);

    $test->call('confirmDeleteEvent', $created->id)
        ->assertSet('showDeleteModal', true)
        ->assertSet('deletingEventId', $created->id)
        ->assertSet('deletingEventTitle', 'Feriado Institucional Renombrado')
        ->call('deleteEvent')
        ->assertSet('showDeleteModal', false)
        ->assertSet('deletingEventId', null);

    $this->assertSoftDeleted('calendar_events', ['id' => $created->id]);

    $reverted = CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', '2026-10-12')->firstOrFail();
    expect((bool) $reverted->is_holiday)->toBeFalse()
        ->and((bool) $reverted->synced_non_working)->toBeFalse();
});

it('muestra TrimesterSummary con rango siempre visible y Ver más expandible fuera de docentes', function (): void {
    $ctx = calendarPageSeed();
    $student = calendarPageUser('REPRESENTANTE');

    AcademicPeriod::factory()->create([
        'year_id' => $ctx['year']->id,
        'trimester_name' => 'Periodo Supletorio',
        'start_date' => '2027-07-01',
        'end_date' => '2027-07-30',
        'is_supletorio' => true,
        'status' => 1,
    ]);

    $this->actingAs($student)
        ->get('/dashboard')
        ->assertOk()
        ->assertSee('Calendario académico')
        ->assertSee(route('calendar.index'), false);

    Livewire::actingAs($student)->test(TrimesterSummary::class, ['yearId' => $ctx['year']->id])
        ->assertSee('Calendario académico')
        ->assertSee('Primer Trimestre')
        ->assertSee('Ver más')
        ->assertDontSee('Periodo de exámenes')
        ->assertDontSee('Ventana de calificaciones')
        ->assertSee('Supletorio')
        ->assertSee('Periodo Supletorio')
        ->call('toggleExpanded')
        ->assertSet('expanded', true)
        ->assertSee('Ver menos')
        ->assertSee('Periodo de exámenes')
        ->assertSee('Ventana de calificaciones')
        ->call('toggleExpanded')
        ->assertSet('expanded', false);
});

it('muestra estado amable en TrimesterSummary cuando no hay año lectivo activo', function (): void {
    ScolarYear::factory()->create(['year_name' => '2025-2026', 'status' => 0]);
    Cache::forget(AcademicYearService::cacheKey());
    $user = calendarPageUser('REPRESENTANTE');

    Livewire::actingAs($user)->test(TrimesterSummary::class, ['yearId' => null])
        ->assertSee('Sin año lectivo activo')
        ->assertSee('Aún no hay un año lectivo activo configurado.')
        ->assertDontSee('Ver más');
});
