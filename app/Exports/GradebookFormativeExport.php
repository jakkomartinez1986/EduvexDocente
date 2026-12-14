<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Identity\Users\Student;
use App\Models\Setting\EducationalSettings\School;
use App\Support\MediaStorage;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Exportación a Excel del reporte de notas formativas. Reutiliza el mismo
 * contexto que el PDF (colegio, asignatura, grado, trimestre, estudiantes y
 * bloques con sus actividades) para que ambos reportes coincidan.
 */
class GradebookFormativeExport implements FromArray, WithColumnWidths, WithDrawings, WithEvents, WithStrictNullComparison
{
    private const GROUP_HEADER_ROW = 8;

    private const SUBHEADER_ROW = 9;

    private const DATA_START_ROW = 10;

    /** @var array<string, mixed> */
    private array $data;

    /** @var Collection<int, Student> */
    private Collection $students;

    /** @var Collection<int, AssessmentBlock> */
    private Collection $blocks;

    private ?School $school = null;

    private int $signatureRow = 0;

    private int $signatureRoleRow = 0;

    private int $footerRow = 0;

    /** @var list<string> */
    private array $temporaryLogos = [];

    private bool $cleanupRegistered = false;

    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(array $data)
    {
        $this->data = $data;

        /** @var Collection<int, Student> $students */
        $students = $data['students'] instanceof Collection ? $data['students'] : new Collection;
        $this->students = $students;

        /** @var Collection<int, AssessmentBlock> $blocks */
        $blocks = $data['blocks'] instanceof Collection ? $data['blocks'] : new Collection;
        $this->blocks = $blocks;

        /** @var School|null $school */
        $school = $data['school'] ?? null;
        $this->school = $school instanceof School ? $school : null;
    }

    public function array(): array
    {
        $lastColumn = $this->layout()['last_column'];

        $rows = [
            [$this->schoolName()],
            [$this->schoolLocation()],
            [$this->schoolDistrict()],
            [$this->trans('REPORTE DE CALIFICACIONES')],
            [$this->infoLineOne()],
            [$this->infoLineTwo()],
            [null],
            $this->groupHeaderRow(),
            $this->subHeaderRow(),
        ];

        foreach ($this->matrixRows() as $matrixRow) {
            $rows[] = $matrixRow;
        }

        $rows[] = array_fill(0, $lastColumn, null);

        $this->signatureRow = count($rows) + 1;
        $signature = array_fill(0, $lastColumn, null);
        $signature[1] = $this->teacherName();
        $rows[] = $signature;

        $this->signatureRoleRow = count($rows) + 1;
        $role = array_fill(0, $lastColumn, null);
        $role[1] = $this->trans('Docente');
        $rows[] = $role;

        $rows[] = array_fill(0, $lastColumn, null);

        $this->footerRow = count($rows) + 1;
        $footer = array_fill(0, $lastColumn, null);
        $footer[0] = $this->footerText();
        $rows[] = $footer;

        return $rows;
    }

    public function columnWidths(): array
    {
        $layout = $this->layout();
        $widths = ['A' => 6, 'B' => 38];

        foreach (array_keys($layout['activity_headers']) as $column) {
            $widths[Coordinate::stringFromColumnIndex($column)] = in_array($column, $layout['block_average_columns'], true) ? 8 : 9;
        }

        $widths[Coordinate::stringFromColumnIndex($layout['last_column'])] = 9;

        return $widths;
    }

    /**
     * @return list<Drawing>
     */
    public function drawings(): array
    {
        $drawings = [];
        $lastColumn = Coordinate::stringFromColumnIndex($this->layout()['last_column']);

        $reportLogo = $this->localImagePath($this->school?->report_logo_path);

        if ($reportLogo !== null) {
            $drawings[] = $this->drawing($reportLogo, 'A1');
        }

        $logo = $this->localImagePath($this->school?->logo_path);

        if ($logo !== null) {
            $drawings[] = $this->drawing($logo, $lastColumn.'1');
        }

        if ($this->temporaryLogos !== []) {
            $this->registerTemporaryLogoCleanup();
        }

        return $drawings;
    }

    /**
     * @return array<string, callable>
     */
    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $this->styleSheet($event->sheet->getDelegate());
            },
        ];
    }

    private function drawing(string $path, string $coordinates): Drawing
    {
        $drawing = new Drawing;
        $drawing->setPath($path);
        $drawing->setResizeProportional(true);
        $drawing->setHeight(48);
        $drawing->setCoordinates($coordinates);
        $drawing->setOffsetX(8);
        $drawing->setOffsetY(6);

        return $drawing;
    }

    private function styleSheet(Worksheet $sheet): void
    {
        $layout = $this->layout();
        $lastColumn = Coordinate::stringFromColumnIndex($layout['last_column']);
        $lastDataRow = self::DATA_START_ROW + $this->students->count() - 1;

        $this->mergeRanges($sheet, $layout, $lastColumn);

        foreach ([1, 2, 3, 4, 5, 6] as $row) {
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->getAlignment()
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setWrapText(true);
        }

        $sheet->getStyle("A1:{$lastColumn}1")->getFont()->setBold(true)->setSize(14);
        $sheet->getStyle("A2:{$lastColumn}2")->getFont()->setSize(10);
        $sheet->getStyle("A3:{$lastColumn}3")->getFont()->setSize(9)->getColor()->setRGB('555555');
        $sheet->getStyle("A4:{$lastColumn}4")->getFont()->setBold(true)->setSize(12);
        $sheet->getStyle("A4:{$lastColumn}4")->getBorders()->getBottom()->setBorderStyle(Border::BORDER_MEDIUM);
        $sheet->getStyle("A5:{$lastColumn}6")->getFont()->setSize(10);
        $sheet->getStyle("A5:{$lastColumn}6")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $groupRow = self::GROUP_HEADER_ROW;
        $subheaderRow = self::SUBHEADER_ROW;

        $headers = [
            $groupRow => ['DBEAFE', '1E3A8A', 9],
            $subheaderRow => ['EFF6FF', '1E3A8A', 8],
        ];

        foreach ($headers as $row => [$fill, $color, $size]) {
            $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                'font' => ['bold' => true, 'size' => $size, 'color' => ['rgb' => $color]],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $fill]],
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                    'wrapText' => true,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                ],
            ]);
        }

        if ($lastDataRow >= self::DATA_START_ROW) {
            $sheet->getStyle('A'.self::DATA_START_ROW.":{$lastColumn}{$lastDataRow}")->applyFromArray([
                'alignment' => [
                    'horizontal' => Alignment::HORIZONTAL_CENTER,
                    'vertical' => Alignment::VERTICAL_CENTER,
                ],
                'borders' => [
                    'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']],
                ],
            ]);

            $sheet->getStyle('B'.self::DATA_START_ROW.":B{$lastDataRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

            foreach ($layout['block_average_columns'] as $column) {
                $letter = Coordinate::stringFromColumnIndex($column);
                $sheet->getStyle("{$letter}".self::DATA_START_ROW.":{$letter}{$lastDataRow}")->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'F3F4F6']],
                ]);
            }

            $sheet->getStyle("{$lastColumn}".self::DATA_START_ROW.":{$lastColumn}{$lastDataRow}")
                ->getFont()->setBold(true);
        }

        if ($this->signatureRow > 0) {
            $sheet->getStyle("B{$this->signatureRow}")->getFont()->setBold(true);
            $sheet->getStyle("B{$this->signatureRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$this->signatureRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle("B{$this->signatureRoleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        if ($this->footerRow > 0) {
            $sheet->getStyle("A{$this->footerRow}:{$lastColumn}{$this->footerRow}")->applyFromArray([
                'font' => ['size' => 8, 'color' => ['rgb' => '666666']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders' => [
                    'top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']],
                ],
            ]);
        }

        $rows = [
            1 => 52, 2 => 18, 3 => 16, 4 => 24, 5 => 18, 6 => 18, 7 => 8,
            $groupRow => 26, $subheaderRow => 34,
        ];

        foreach ($rows as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        $sheet->freezePane('C'.self::DATA_START_ROW);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
    }

    /**
     * @param  array{last_column: int, groups: list<array{start: int, end: int, label: string}>, activity_headers: array<int, string>, block_average_columns: list<int>}  $layout
     */
    private function mergeRanges(Worksheet $sheet, array $layout, string $lastColumn): void
    {
        foreach ([1, 2, 3, 4, 5, 6] as $row) {
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
        }

        $groupRow = self::GROUP_HEADER_ROW;
        $subheaderRow = self::SUBHEADER_ROW;

        $sheet->mergeCells("A{$groupRow}:A{$subheaderRow}");
        $sheet->mergeCells("B{$groupRow}:B{$subheaderRow}");

        foreach ($layout['groups'] as $group) {
            $start = Coordinate::stringFromColumnIndex($group['start']);
            $end = Coordinate::stringFromColumnIndex($group['end']);
            $sheet->mergeCells("{$start}{$groupRow}:{$end}{$groupRow}");
        }

        $sheet->mergeCells("{$lastColumn}{$groupRow}:{$lastColumn}{$subheaderRow}");

        if ($this->footerRow > 0) {
            $sheet->mergeCells("A{$this->footerRow}:{$lastColumn}{$this->footerRow}");
        }
    }

    /**
     * @return array{last_column: int, groups: list<array{start: int, end: int, label: string}>, activity_headers: array<int, string>, block_average_columns: list<int>}
     */
    private function layout(): array
    {
        $column = 3;
        $groups = [];
        $activityHeaders = [];
        $blockAverageColumns = [];

        foreach ($this->blocks as $block) {
            $start = $column;
            $activities = $block->activities;

            if ($activities->isEmpty()) {
                $activityHeaders[$column] = '—';
                $column++;
            } else {
                foreach ($activities as $activity) {
                    $activityHeaders[$column] = Str::limit((string) $activity->name, 5);
                    $column++;
                }
            }

            $blockAverageColumns[] = $column;
            $activityHeaders[$column] = $this->trans('Prom.');
            $column++;

            $percentage = $block->internal_percentage ? ' ('.$block->internal_percentage.'%)' : '';
            $groups[] = [
                'start' => $start,
                'end' => $column - 1,
                'label' => trim((string) $block->name.$percentage),
            ];
        }

        return [
            'last_column' => $column,
            'groups' => $groups,
            'activity_headers' => $activityHeaders,
            'block_average_columns' => $blockAverageColumns,
        ];
    }

    /**
     * @return array<int, int|float|string|null>
     */
    private function groupHeaderRow(): array
    {
        $layout = $this->layout();
        $row = array_fill(0, $layout['last_column'], null);
        $row[0] = $this->trans('N°');
        $row[1] = $this->trans('Estudiante');

        foreach ($layout['groups'] as $group) {
            $row[$group['start'] - 1] = $group['label'];
        }

        $row[$layout['last_column'] - 1] = $this->trans('Prom.');

        return $row;
    }

    /**
     * @return array<int, int|float|string|null>
     */
    private function subHeaderRow(): array
    {
        $layout = $this->layout();
        $row = array_fill(0, $layout['last_column'], null);

        foreach ($layout['activity_headers'] as $column => $label) {
            $row[$column - 1] = $label;
        }

        return $row;
    }

    /**
     * @return array<int, array<int, int|float|string|null>>
     */
    private function matrixRows(): array
    {
        $rows = [];
        $index = 1;

        foreach ($this->students as $student) {
            $row = [$index++, $this->studentName($student)];
            $blockAverages = [];

            foreach ($this->blocks as $block) {
                $activities = $block->activities;
                $totalActivities = $activities->count();

                if ($totalActivities === 0) {
                    $row[] = null;
                    $blockAverages[] = null;
                    $row[] = null;

                    continue;
                }

                $total = 0.0;

                foreach ($activities as $activity) {
                    $grade = $activity->grades->firstWhere('student_id', $student->id);
                    $value = $grade?->grade !== null ? (float) $grade->grade : null;
                    $row[] = $value;

                    if ($value !== null) {
                        $total += $value;
                    }
                }

                $average = floor($total / $totalActivities * 100) / 100;
                $row[] = $average;
                $blockAverages[] = $average;
            }

            $validAverages = array_values(array_filter(
                $blockAverages,
                static fn (?float $value): bool => $value !== null,
            ));

            $row[] = $validAverages !== []
                ? floor(array_sum($validAverages) / count($validAverages) * 100) / 100
                : null;

            $rows[] = $row;
        }

        return $rows;
    }

    private function studentName(Student $student): string
    {
        $user = $student->user;

        if ($user === null) {
            return '';
        }

        $fullName = $user->full_name;

        return is_string($fullName) && $fullName !== ''
            ? $fullName
            : trim($user->lastname.' '.$user->name);
    }

    private function schoolName(): string
    {
        $name = $this->school?->name_school;

        return is_string($name) && $name !== '' ? $name : $this->trans('UNIDAD EDUCATIVA');
    }

    private function schoolLocation(): string
    {
        $location = $this->school->location ?? '';
        $address = $this->school->address ?? '';

        return trim($location.' '.$address);
    }

    private function schoolDistrict(): string
    {
        return $this->school->distrit ?? '';
    }

    private function infoLineOne(): string
    {
        return sprintf(
            '%s: %s      |      %s: %s      |      %s: %s',
            $this->trans('Asignatura'),
            $this->text('subjectName'),
            $this->trans('Grado / Curso'),
            $this->text('gradeName'),
            $this->trans('Trimestre'),
            $this->text('trimesterName'),
        );
    }

    private function infoLineTwo(): string
    {
        return sprintf(
            '%s: %s      |      %s: %s      |      %s: %s',
            $this->trans('Jornada'),
            $this->text('shiftName'),
            $this->trans('Año Lectivo'),
            $this->text('yearName'),
            $this->trans('Docente'),
            $this->teacherName(),
        );
    }

    private function footerText(): string
    {
        return sprintf(
            '%s %s %s',
            (string) $this->trans('Generado por'),
            (string) config('app.name'),
            $this->trans('el'),
        ).' '.$this->text('generatedAt').' · '.$this->text('trimesterName').' · '.$this->text('gradeName').' · '.$this->text('shiftName').' · '.$this->text('subjectName');
    }

    private function teacherName(): string
    {
        return $this->text('teacherName');
    }

    private function text(string $key): string
    {
        $value = $this->data[$key] ?? '';

        return is_scalar($value) ? (string) $value : '';
    }

    private function trans(string $key): string
    {
        return (string) __($key);
    }

    private function localImagePath(?string $path): ?string
    {
        if ($path === null || trim($path) === '') {
            return null;
        }

        $path = ltrim($path, '/');

        try {
            if (str_starts_with($path, 'app-resources/')) {
                $full = public_path($path);

                return is_file($full) ? $full : null;
            }

            $disk = MediaStorage::disk();

            try {
                $full = $disk->path($path);

                if (is_file($full)) {
                    return $full;
                }
            } catch (Throwable) {
                // El disco es remoto; se copia a un temporal más abajo.
            }

            if (! $disk->exists($path)) {
                return null;
            }

            $contents = $disk->get($path);

            if (! is_string($contents) || $contents === '') {
                return null;
            }

            $extension = strtolower((string) pathinfo($path, PATHINFO_EXTENSION)) ?: 'png';
            $base = tempnam(sys_get_temp_dir(), 'gradebook_logo_');

            if ($base === false) {
                return null;
            }

            $target = $base.'.'.$extension;

            if (file_put_contents($target, $contents) === false) {
                @unlink($base);

                return null;
            }

            @unlink($base);
            $this->temporaryLogos[] = $target;

            return $target;
        } catch (Throwable) {
            return null;
        }
    }

    private function registerTemporaryLogoCleanup(): void
    {
        if ($this->cleanupRegistered) {
            return;
        }

        $this->cleanupRegistered = true;
        $files = $this->temporaryLogos;

        app()->terminating(function () use ($files): void {
            foreach ($files as $file) {
                if (is_file($file)) {
                    @unlink($file);
                }
            }
        });
    }
}
