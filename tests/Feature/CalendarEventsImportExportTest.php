<?php

declare(strict_types=1);

use App\Exports\CalendarEventsTemplateExport;
use App\Imports\CalendarEventsImport;
use App\Models\Security\Authorizations\Role;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarDay;
use App\Models\Setting\YearSettings\CalendarEvent;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\User;
use App\Services\AcademicYearService;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelWriter;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    Cache::flush();
    Storage::fake('local');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    foreach (['ADMIN', 'SUPER-ADMIN', 'DOCENTE'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web'], ['description' => $name]);
    }
});

function calendarImportAdmin(string $role = 'ADMIN'): User
{
    $user = User::factory()->create(['email_verified_at' => now(), 'must_change_password' => false]);
    $user->assignRole($role);

    return $user;
}

function calendarImportYear(): array
{
    $year = ScolarYear::factory()->active()->create([
        'year_name' => '2025-2026',
        'start_date' => '2025-09-01',
        'end_date' => '2026-07-15',
        'status' => 1,
    ]);

    $t1 = AcademicPeriod::factory()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Primer Trimestre',
        'start_date' => '2025-09-01',
        'end_date' => '2026-01-30',
        'is_supletorio' => false,
        'status' => 1,
    ]);

    $t2 = AcademicPeriod::factory()->create([
        'year_id' => $year->id,
        'trimester_name' => 'Segundo Trimestre',
        'start_date' => '2026-02-01',
        'end_date' => '2026-06-30',
        'is_supletorio' => false,
        'status' => 1,
    ]);

    Cache::forget(AcademicYearService::cacheKey());

    return ['year' => $year, 't1' => $t1, 't2' => $t2];
}

function calendarImportCsvFile(array $rows, string $name = 'eventos.csv'): UploadedFile
{
    $handle = fopen('php://temp', 'r+');
    fputcsv($handle, ['TITULO', 'CATEGORIA', 'FECHA INICIO', 'FECHA FIN', 'TRIMESTRE', 'DESCRIPCION', 'LUGAR', 'NO LABORABLE']);
    foreach ($rows as $row) {
        fputcsv($handle, $row);
    }
    rewind($handle);
    $contents = stream_get_contents($handle);
    fclose($handle);

    return UploadedFile::fake()->createWithContent($name, (string) $contents);
}

it('descarga la plantilla oficial de eventos con nombre y mime correctos', function (string $role): void {
    calendarImportYear();
    $admin = calendarImportAdmin($role);

    Livewire::actingAs($admin)->test('pages::calendar.index')
        ->call('downloadEventsTemplate')
        ->assertFileDownloaded(
            'plantilla_eventos_'.now()->format('Y-m-d').'.xlsx',
            null,
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        );
})->with(['ADMIN', 'SUPER-ADMIN']);

it('importa la plantilla oficial en preview y commit y hace upsert sin duplicar', function (): void {
    $ctx = calendarImportYear();
    $admin = calendarImportAdmin();

    $makeFile = fn () => UploadedFile::fake()->createWithContent(
        'plantilla_eventos.xlsx',
        Excel::raw(new CalendarEventsTemplateExport, ExcelWriter::XLSX),
    );

    $test = Livewire::actingAs($admin)->test('pages::calendar.index')
        ->call('openImportModal')
        ->assertSet('showImportModal', true)
        ->set('importYearId', $ctx['year']->id)
        ->set('file', $makeFile())
        ->assertHasNoErrors()
        ->assertSet('importErrorMessage', '')
        ->assertSet('showPreview', true)
        ->assertSet('totalRows', 6)
        ->assertSet('validRows', 6)
        ->assertSet('errorRows', 0);

    expect($test->get('storedPath'))->not->toBe('')
        ->and($test->get('previewData'))->toHaveCount(6)
        ->and(CalendarEvent::query()->count())->toBe(0);

    $test->call('confirmEventImport')
        ->assertSet('importErrorMessage', '')
        ->assertSet('showImportModal', false)
        ->assertSet('storedPath', '')
        ->assertSet('file', null);

    expect(CalendarEvent::query()->where('year_id', $ctx['year']->id)->count())->toBe(6);

    $feria = CalendarEvent::query()->where('title', 'Feria institucional de ciencias')->firstOrFail();
    expect($feria->category->value)->toBe('fair')
        ->and((bool) $feria->is_non_working)->toBeFalse()
        ->and($feria->trimester_id)->toBe($ctx['t2']->id)
        ->and($feria->location)->toBe('Cancha principal');

    $difuntos = CalendarEvent::query()->where('title', 'Dia de los Difuntos')->firstOrFail();
    expect($difuntos->category->value)->toBe('public_holiday')
        ->and((bool) $difuntos->is_non_working)->toBeTrue()
        ->and($difuntos->trimester_id)->toBe($ctx['t1']->id);

    $difuntosDay = CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', '2025-11-03')->firstOrFail();
    expect((bool) $difuntosDay->is_holiday)->toBeTrue()
        ->and((bool) $difuntosDay->synced_non_working)->toBeTrue();

    $segundoLunesTaller = CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', '2025-09-15')->first();
    expect($segundoLunesTaller === null || ! $segundoLunesTaller->is_holiday)->toBeTrue();

    Livewire::actingAs($admin)->test('pages::calendar.index')
        ->call('openImportModal')
        ->set('importYearId', $ctx['year']->id)
        ->set('file', $makeFile())
        ->assertHasNoErrors()
        ->assertSet('validRows', 6)
        ->assertSet('errorRows', 0)
        ->assertSee('actualizar')
        ->call('confirmEventImport')
        ->assertSet('importErrorMessage', '')
        ->assertSet('showImportModal', false);

    expect(CalendarEvent::query()->where('year_id', $ctx['year']->id)->count())->toBe(6)
        ->and(CalendarEvent::withTrashed()->count())->toBe(6);
});

it('acepta CSV con encabezados de plantilla, fechas dd/mm/YYYY y sinónimos y omite filas invalidas', function (): void {
    $ctx = calendarImportYear();
    $admin = calendarImportAdmin('SUPER-ADMIN');

    $file = calendarImportCsvFile([
        ['Feria Escolar de la Ciencia', 'Feria', '20/10/2025', '21/10/2025', 'Primer Trimestre', '', 'Patio', 'NO'],
        ['Prueba diagnóstica de matemática', 'examen', '2025-10-22', '', '', 'Refuerzo', '', ''],
        ['', 'examen', '2025-10-23', '2025-10-23', '', '', '', ''],
        ['Categoría mala', 'astronomia', '2025-10-23', '2025-10-23', '', '', '', ''],
        ['Rango invertido', 'academic', '2025-10-24', '2025-10-23', '', '', '', ''],
        ['Trimestre inexistente', 'academic', '2025-10-23', '2025-10-23', 'Trimestre Cero', '', '', ''],
    ]);

    Livewire::actingAs($admin)->test('pages::calendar.index')
        ->call('openImportModal')
        ->set('importYearId', $ctx['year']->id)
        ->set('file', $file)
        ->assertHasNoErrors()
        ->assertSet('showPreview', true)
        ->assertSet('totalRows', 6)
        ->assertSet('validRows', 2)
        ->assertSet('errorRows', 4)
        ->assertSee('Categoría no válida')
        ->call('confirmEventImport')
        ->assertSet('showImportModal', false);

    $events = CalendarEvent::query()->where('year_id', $ctx['year']->id)->orderBy('id')->get();
    expect($events)->toHaveCount(2)
        ->and($events->first()->title)->toBe('Feria Escolar de la Ciencia')
        ->and($events->first()->category->value)->toBe('fair')
        ->and($events->first()->start_date->toDateString())->toBe('2025-10-20')
        ->and($events->first()->end_date->toDateString())->toBe('2025-10-21')
        ->and($events->last()->category->value)->toBe('exam')
        ->and($events->last()->end_date->toDateString())->toBe('2025-10-22')
        ->and($events->last()->trimester_id)->toBe($ctx['t1']->id);
});

it('valida igual en preview y commit con celdas de fecha serial de Excel y respeta no laborables L-V', function (): void {
    $ctx = calendarImportYear();

    $monday = Carbon::parse('2025-10-20');
    $serialMonday = ExcelDate::dateTimeToExcel($monday->copy());
    $serialFriday = ExcelDate::dateTimeToExcel(Carbon::parse('2025-10-24'));

    $binary = Excel::raw(
        new class($serialMonday, $serialFriday) implements FromArray, WithHeadings
        {
            public function __construct(private float $serialMonday, private float $serialFriday) {}

            public function array(): array
            {
                return [
                    ['Semana de Liderazgo', 'Proyecto', $this->serialMonday, $this->serialFriday, '', 'Multi día', 'Biblioteca', 'SI'],
                    ['Fecha mala', 'examen', '2025-13-45', '2025-10-20', '', '', '', 'NO'],
                    ['No laborable invalido', 'academic', '2025-10-27', '2025-10-27', '', '', '', 'tal vez'],
                    [],
                ];
            }

            public function headings(): array
            {
                return ['TITULO', 'CATEGORIA', 'FECHA INICIO', 'FECHA FIN', 'TRIMESTRE', 'DESCRIPCION', 'LUGAR', 'NO LABORABLE'];
            }
        },
        ExcelWriter::XLSX,
    );

    Storage::disk('local')->put('direct-import.xlsx', $binary);

    $preview = new CalendarEventsImport(previewOnly: true, yearId: $ctx['year']->id);
    Excel::import($preview, 'direct-import.xlsx', 'local');

    expect($preview->getTotalRows())->toBe(3)
        ->and($preview->getValidRows())->toBe(1)
        ->and($preview->getErrorRows())->toBe(2)
        ->and($preview->getRows()[0]['start_date'])->toBe('2025-10-20')
        ->and($preview->getRows()[0]['end_date'])->toBe('2025-10-24')
        ->and($preview->getRows()[0]['trimester_name'])->toBe('Primer Trimestre')
        ->and(CalendarEvent::count())->toBe(0);

    $commit = new CalendarEventsImport(previewOnly: false, yearId: $ctx['year']->id);
    Excel::import($commit, 'direct-import.xlsx', 'local');

    expect($commit->getTotalRows())->toBe($preview->getTotalRows())
        ->and($commit->getValidRows())->toBe($preview->getValidRows())
        ->and($commit->getErrorRows())->toBe($preview->getErrorRows())
        ->and($commit->getCreatedRows())->toBe(1)
        ->and($commit->getUpdatedRows())->toBe(0)
        ->and(CalendarEvent::count())->toBe(1);

    foreach (['2025-10-20', '2025-10-21', '2025-10-22', '2025-10-23', '2025-10-24'] as $weekday) {
        $day = CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', $weekday)->first();
        expect($day)->not->toBeNull()
            ->and((bool) $day->is_holiday)->toBeTrue()
            ->and((bool) $day->synced_non_working)->toBeTrue();
    }

    foreach (['2025-10-25', '2025-10-26'] as $weekend) {
        $day = CalendarDay::query()->where('year_id', $ctx['year']->id)->whereDate('date', $weekend)->first();
        expect($day === null || ! $day->is_holiday)->toBeTrue();
    }
});
