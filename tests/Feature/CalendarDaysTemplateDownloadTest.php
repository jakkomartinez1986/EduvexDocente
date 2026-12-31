<?php

declare(strict_types=1);

use App\Models\Security\Authorizations\Role;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Services\AcademicYearService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('descarga la plantilla de calendario en memoria con nombre y tipo correctos', function (): void {
    Role::firstOrCreate(['name' => 'ADMIN', 'guard_name' => 'web'], ['description' => 'ADMIN']);
    $admin = User::factory()->create();
    $admin->assignRole('ADMIN');

    ScolarYear::factory()->active()->create();
    Cache::forget(AcademicYearService::cacheKey());

    $fileName = 'plantilla_calendario_'.date('Y-m-d').'.xlsx';

    Livewire::actingAs($admin)->test('pages::system.settings.year.calendar-days.import')
        ->call('downloadTemplate')
        ->assertFileDownloaded(
            $fileName,
            null,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
});
