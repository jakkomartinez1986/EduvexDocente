<?php

declare(strict_types=1);

use App\Models\Setting\YearSettings\ScolarYear;
use App\Services\AcademicYearService;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

it('descarga la plantilla de calendario en memoria con nombre y tipo correctos', function (): void {
    ScolarYear::factory()->active()->create();
    Cache::forget(AcademicYearService::cacheKey());

    $fileName = 'plantilla_calendario_'.date('Y-m-d').'.xlsx';

    Livewire::test('pages::system.settings.year.calendar-days.import')
        ->call('downloadTemplate')
        ->assertFileDownloaded(
            $fileName,
            null,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
});
