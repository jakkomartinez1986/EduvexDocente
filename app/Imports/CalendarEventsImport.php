<?php

declare(strict_types=1);

namespace App\Imports;

use App\Enums\CalendarEventCategory;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarEvent;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\ToCollection;
use Maatwebsite\Excel\Concerns\WithHeadingRow;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

/**
 * Importación de eventos del calendario escolar.
 *
 * La validación es idéntica en preview (previewOnly=true) y en commit
 * (previewOnly=false); solo los datos primitivos de cada fila se guardan en
 * $rows y las escrituras se ejecutan FUERA del try/catch de validación.
 *
 * Upsert por (year_id, title, start_date, category). El observer de
 * CalendarEvent sincroniza automáticamente calendar_days.is_holiday.
 */
class CalendarEventsImport implements ToCollection, WithHeadingRow
{
    /** @var array<int, array<string, mixed>> */
    protected array $rows = [];

    protected int $totalRows = 0;

    protected int $validRows = 0;

    protected int $errorRows = 0;

    protected int $createdRows = 0;

    protected int $updatedRows = 0;

    public function __construct(
        protected bool $previewOnly,
        protected int $yearId,
    ) {}

    public function collection(Collection $rows): void
    {
        $rows = $rows->filter(function ($row): bool {
            foreach ($row as $value) {
                if ($value !== null && trim((string) $value) !== '') {
                    return true;
                }
            }

            return false;
        })->values();

        $this->totalRows = $rows->count();

        $trimesters = AcademicPeriod::query()
            ->where('year_id', $this->yearId)
            ->orderBy('is_supletorio')
            ->orderBy('start_date')
            ->get();

        $validPayloads = [];

        foreach ($rows as $row) {
            $clean = [];
            foreach ($row as $key => $value) {
                $normKey = str_replace(['-', ' '], '_', Str::ascii(mb_strtolower((string) $key)));
                $clean[$normKey] = $value;
            }

            $title = trim((string) ($clean['titulo'] ?? $clean['title'] ?? ''));
            $categoryRaw = trim((string) ($clean['categoria'] ?? $clean['category'] ?? ''));
            $startRaw = $clean['fecha_inicio'] ?? $clean['start_date'] ?? $clean['inicio'] ?? null;
            $endRaw = $clean['fecha_fin'] ?? $clean['end_date'] ?? $clean['fin'] ?? null;
            $trimesterRaw = trim((string) ($clean['trimestre'] ?? $clean['trimester'] ?? ''));
            $description = trim((string) ($clean['descripcion'] ?? $clean['description'] ?? ''));
            $location = trim((string) ($clean['lugar'] ?? $clean['ubicacion'] ?? $clean['location'] ?? ''));
            $nonWorkingRaw = strtolower(trim((string) ($clean['no_laborable'] ?? $clean['is_non_working'] ?? '')));

            $rowData = [
                'title' => $title,
                'category' => $categoryRaw,
                'category_label' => '',
                'start_date' => is_scalar($startRaw) ? (string) $startRaw : '',
                'end_date' => is_scalar($endRaw) ? (string) $endRaw : '',
                'trimester_name' => $trimesterRaw,
                'is_non_working' => $nonWorkingRaw,
                'status' => '',
                'errors' => '',
            ];

            try {
                if ($title === '') {
                    throw new \InvalidArgumentException('El título es obligatorio.');
                }

                if (mb_strlen($title) > 150) {
                    throw new \InvalidArgumentException('El título supera los 150 caracteres.');
                }

                if ($categoryRaw === '') {
                    throw new \InvalidArgumentException('La categoría es obligatoria.');
                }

                $category = CalendarEventCategory::fromInput($categoryRaw);

                if ($category === null) {
                    throw new \InvalidArgumentException('Categoría no válida "'.$categoryRaw.'". Usa: '.implode(', ', array_values(CalendarEventCategory::options())).'.');
                }

                $start = $this->parseDate($startRaw);

                if ($start === null) {
                    throw new \InvalidArgumentException('La fecha de inicio es obligatoria y debe tener un formato válido (Y-m-d o dd/mm/YYYY).');
                }

                $end = ($endRaw === null || trim((string) $endRaw) === '')
                    ? $start
                    : $this->parseDate($endRaw);

                if ($end === null) {
                    throw new \InvalidArgumentException('La fecha de fin no tiene un formato válido.');
                }

                if ($end->lt($start)) {
                    throw new \InvalidArgumentException('La fecha de fin debe ser igual o posterior a la fecha de inicio.');
                }

                if (mb_strlen($location) > 120) {
                    throw new \InvalidArgumentException('El lugar supera los 120 caracteres.');
                }

                if ($nonWorkingRaw === '') {
                    $isNonWorking = $category === CalendarEventCategory::PublicHoliday;
                } elseif (in_array($nonWorkingRaw, ['si', 'sí', '1', 'true', 'yes', 'x'], true)) {
                    $isNonWorking = true;
                } elseif (in_array($nonWorkingRaw, ['no', '0', 'false'], true)) {
                    $isNonWorking = false;
                } else {
                    throw new \InvalidArgumentException('El campo NO LABORABLE debe ser SI o NO.');
                }

                if ($trimesterRaw !== '') {
                    $foldedTrimester = Str::ascii(mb_strtolower($trimesterRaw));
                    $trimester = $trimesters->first(
                        fn (AcademicPeriod $t): bool => Str::ascii(mb_strtolower($t->trimester_name)) === $foldedTrimester
                    );

                    if ($trimester === null) {
                        throw new \InvalidArgumentException('El trimestre "'.$trimesterRaw.'" no existe en el año lectivo seleccionado.');
                    }
                } else {
                    $startStr = $start->format('Y-m-d');
                    $trimester = $trimesters->first(
                        fn (AcademicPeriod $t): bool => $startStr >= $t->start_date->toDateString() && $startStr <= $t->end_date->toDateString()
                    );
                }

                $startStr = $start->format('Y-m-d');
                $endStr = $end->format('Y-m-d');

                $exists = CalendarEvent::query()
                    ->where('year_id', $this->yearId)
                    ->where('title', $title)
                    ->whereDate('start_date', $startStr)
                    ->where('category', $category->value)
                    ->exists();

                $rowData['start_date'] = $startStr;
                $rowData['end_date'] = $endStr;
                $rowData['category_label'] = $category->label();
                $rowData['trimester_name'] = $trimester instanceof AcademicPeriod ? $trimester->trimester_name : '';
                $rowData['is_non_working'] = $isNonWorking ? 'SI' : 'NO';
                $rowData['status'] = $exists ? 'actualizar' : 'nuevo';

                $this->validRows++;

                if (! $this->previewOnly) {
                    $validPayloads[] = [
                        'attributes' => [
                            'year_id' => $this->yearId,
                            'trimester_id' => $trimester?->id,
                            'title' => $title,
                            'category' => $category->value,
                            'start_date' => $startStr,
                            'end_date' => $endStr,
                            'description' => $description !== '' ? $description : null,
                            'location' => $location !== '' ? $location : null,
                            'is_non_working' => $isNonWorking,
                        ],
                    ];
                }
            } catch (\InvalidArgumentException $e) {
                $rowData['errors'] = $e->getMessage();
                $this->errorRows++;
            }

            $this->rows[] = $rowData;
        }

        if ($this->previewOnly || $validPayloads === []) {
            return;
        }

        DB::transaction(function () use ($validPayloads): void {
            foreach ($validPayloads as $payload) {
                $attributes = $payload['attributes'];

                $existing = CalendarEvent::query()
                    ->where('year_id', $attributes['year_id'])
                    ->where('title', $attributes['title'])
                    ->whereDate('start_date', $attributes['start_date'])
                    ->where('category', $attributes['category'])
                    ->first();

                if ($existing !== null) {
                    $existing->fill($attributes);
                    $existing->save();
                    $this->updatedRows++;
                } else {
                    CalendarEvent::create($attributes);
                    $this->createdRows++;
                }
            }
        });
    }

    /** @return array<int, array<string, mixed>> */
    public function getRows(): array
    {
        return $this->rows;
    }

    public function getTotalRows(): int
    {
        return $this->totalRows;
    }

    public function getValidRows(): int
    {
        return $this->validRows;
    }

    public function getErrorRows(): int
    {
        return $this->errorRows;
    }

    public function getCreatedRows(): int
    {
        return $this->createdRows;
    }

    public function getUpdatedRows(): int
    {
        return $this->updatedRows;
    }

    private function parseDate(mixed $value): ?CarbonImmutable
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            try {
                return CarbonImmutable::instance(
                    ExcelDate::excelToDateTimeObject((float) $value)
                )->startOfDay();
            } catch (\Throwable) {
                return null;
            }
        }

        if ($value instanceof \DateTimeInterface) {
            return CarbonImmutable::instance($value)->startOfDay();
        }

        $str = trim((string) $value);

        if ($str === '') {
            return null;
        }

        foreach (['Y-m-d', 'd/m/Y', 'j/n/Y', 'd/m/y', 'j/n/y', 'd-m-Y', 'j-n-Y', 'd-m-y'] as $format) {
            try {
                $parsed = Carbon::createFromFormat('!'.$format, $str);
            } catch (\Throwable) {
                continue;
            }

            $errors = Carbon::getLastErrors();

            if ($parsed instanceof Carbon && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return CarbonImmutable::instance($parsed)->startOfDay();
            }
        }

        return null;
    }
}
