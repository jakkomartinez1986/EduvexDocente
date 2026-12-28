<?php

declare(strict_types=1);

use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralConsolidation;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\BehavioralEvaluationSetting;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\GradeClosure;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupportIndicator;
use App\Models\Security\Authorizations\Role;
use App\Models\User;
use App\Services\Academic\BehavioralEvaluationService;
use App\Services\NavigationService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function (): void {
    Cache::flush();

    foreach (['ADMIN', 'SUPER-ADMIN', 'DOCENTE'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['description' => $name]);
    }
});

function behavioralAdmin(): User
{
    $user = User::factory()->create();
    $user->assignRole('ADMIN');

    return $user;
}

function behavioralSocialSkillIds(): array
{
    return IntegralClassroomSupportIndicator::query()
        ->where('eje', BehavioralEvaluationService::SOCIAL_EJE)
        ->orderBy('order')
        ->limit(3)
        ->pluck('id')
        ->map(fn (int|string $id): int => (int) $id)
        ->all();
}

it('allows only admin roles to access the behavioral evaluation settings page', function (): void {
    $admin = behavioralAdmin();
    $teacher = User::factory()->create();
    $teacher->assignRole('DOCENTE');

    $this->actingAs($admin)
        ->get(route('admin.settings.behavioral-evaluation.index'))
        ->assertOk()
        ->assertSee('Evaluación Comportamental');

    $this->actingAs($teacher)
        ->get(route('admin.settings.behavioral-evaluation.index'))
        ->assertForbidden();

    Livewire::actingAs($teacher)
        ->test('pages::system.settings.year.behavioral-evaluation.index')
        ->assertStatus(403);
});

it('shows the behavioral settings link in the admin navigation', function (): void {
    $admin = behavioralAdmin();

    $this->actingAs($admin);
    $links = app(NavigationService::class)->filteredGroups();

    expect(collect($links['Con. Año Esc']['links'] ?? [])
        ->contains(fn (array $link): bool => str_contains((string) $link['route'], '/system/settings/behavioral-evaluation')))
        ->toBeTrue();
});

it('saves the institutional selection and threshold matrix from the panel', function (): void {
    $context = syncContext();
    $admin = behavioralAdmin();
    $socialIds = behavioralSocialSkillIds();

    Livewire::actingAs($admin)
        ->test('pages::system.settings.year.behavioral-evaluation.index')
        ->assertSet('yearId', (int) $context['year']->id)
        ->set('selectedSocialSkillIds', $socialIds)
        ->set('thresholds', BehavioralEvaluationService::DEFAULT_THRESHOLDS)
        ->call('saveSetting')
        ->assertHasNoErrors()
        ->assertSee('Publicada · v1');

    $setting = BehavioralEvaluationSetting::query()->where('year_id', $context['year']->id)->firstOrFail();

    expect($setting->selected_social_skill_ids)->toBe($socialIds)
        ->and($setting->thresholds)->toBe(BehavioralEvaluationService::DEFAULT_THRESHOLDS)
        ->and($setting->created_by)->toBe($admin->id);
});

it('rejects invalid social selections and thresholds from the panel', function (): void {
    $context = syncContext();
    $admin = behavioralAdmin();

    Livewire::actingAs($admin)
        ->test('pages::system.settings.year.behavioral-evaluation.index')
        ->set('selectedSocialSkillIds', array_slice(behavioralSocialSkillIds(), 0, 2))
        ->call('saveSetting')
        ->assertHasErrors(['selectedSocialSkillIds']);

    expect(BehavioralEvaluationSetting::query()->where('year_id', $context['year']->id)->count())->toBe(0);
});

it('freezes settings and blocks later saves from the panel', function (): void {
    $context = syncContext();
    $admin = behavioralAdmin();
    $service = app(BehavioralEvaluationService::class);
    $service->saveSetting((int) $context['year']->id, behavioralSocialSkillIds(), BehavioralEvaluationService::DEFAULT_THRESHOLDS, $admin->id);

    $component = Livewire::actingAs($admin)
        ->test('pages::system.settings.year.behavioral-evaluation.index')
        ->call('freeze')
        ->assertHasNoErrors()
        ->assertSee('Congelada');

    expect($service->activeSetting((int) $context['year']->id)->status)->toBe(BehavioralEvaluationSetting::STATUS_FROZEN);

    $component->call('saveSetting')->assertHasErrors(['setting']);
});

it('registers a junta closure and allows an authorized recalculation from the panel', function (): void {
    $context = syncContext();
    $admin = behavioralAdmin();
    $service = app(BehavioralEvaluationService::class);
    $setting = $service->saveSetting((int) $context['year']->id, behavioralSocialSkillIds(), BehavioralEvaluationService::DEFAULT_THRESHOLDS, $admin->id);
    $consolidation = BehavioralConsolidation::create([
        'year_id' => $context['year']->id,
        'trimester_id' => null,
        'student_id' => 1,
        'setting_id' => $setting->id,
        'setting_version' => $setting->version,
        'support_letter' => 'A+',
        'behavior_description' => BehavioralEvaluationService::DESCRIPTIONS[0],
        'is_ambiguous' => false,
        'source_hash' => 'legacy-hash',
        'version' => 1,
        'reason' => 'initial',
        'closed_under_lock' => false,
    ]);

    Livewire::actingAs($admin)
        ->test('pages::system.settings.year.behavioral-evaluation.index')
        ->set('closureNotes', 'Acta 04/2026')
        ->call('closeGrades')
        ->assertHasNoErrors()
        ->call('recalculateStudent', $consolidation->id)
        ->assertHasNoErrors();

    $latest = BehavioralConsolidation::query()
        ->where('student_id', 1)
        ->where('year_id', $context['year']->id)
        ->whereNull('trimester_id')
        ->latest('version')
        ->firstOrFail();

    expect(GradeClosure::query()->where('year_id', $context['year']->id)->whereNull('trimester_id')->firstOrFail()->is_locked)->toBeTrue()
        ->and($service->activeSetting((int) $context['year']->id)->status)->toBe(BehavioralEvaluationSetting::STATUS_FROZEN)
        ->and($latest->version)->toBe(2)
        ->and($latest->triggered_by)->toBe($admin->id)
        ->and($latest->reason)->toBe('Recálculo autorizado desde panel');
});
it('recalculates pending divergences for the whole year from the panel', function (): void {
    $context = syncContext();
    $admin = behavioralAdmin();
    $service = app(BehavioralEvaluationService::class);
    $setting = $service->saveSetting((int) $context['year']->id, behavioralSocialSkillIds(), BehavioralEvaluationService::DEFAULT_THRESHOLDS, $admin->id);
    $service->closeGrades((int) $context['year']->id, null, $admin->id, 'Cierre');

    BehavioralConsolidation::create([
        'year_id' => $context['year']->id,
        'trimester_id' => null,
        'student_id' => 1,
        'setting_id' => $setting->id,
        'setting_version' => $setting->version,
        'support_letter' => 'A+',
        'behavior_description' => BehavioralEvaluationService::DESCRIPTIONS[0],
        'is_ambiguous' => false,
        'source_hash' => 'legacy-hash',
        'version' => 1,
        'reason' => 'initial',
        'closed_under_lock' => true,
    ]);

    Livewire::actingAs($admin)
        ->test('pages::system.settings.year.behavioral-evaluation.index')
        ->assertSee('Divergencias pendientes')
        ->call('recalculateDivergences')
        ->assertHasNoErrors();

    expect(BehavioralConsolidation::query()
        ->where('year_id', $context['year']->id)
        ->where('student_id', 1)
        ->max('version'))->toBe(2);
});
