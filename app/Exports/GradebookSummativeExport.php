<?php

declare(strict_types=1);

namespace App\Exports;

use App\Models\Identity\Users\Student;
use App\Models\Setting\EducationalSettings\School;
use App\Support\MediaStorage;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithColumnWidths;
use Maatwebsite\Excel\Concerns\WithDrawings;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Drawing;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Exportación a Excel del reporte de notas sumativas. Reutiliza el contexto
 * del PDF para que coincidan los cálculos (formativa ponderada, sumativa
 * examen+proyecto, nota final y cualitativa).
 */
class GradebookSummativeExport implements FromArray, WithColumnWidths, WithDrawings, WithEvents, WithStrictNullComparison
{
    private const HEADER_ROW = 8;

    private const DATA_START_ROW = 9;

    /** @var array<string, mixed> */
    private array $data;

    private bool $includeComponents;

    /** @var Collection<int, Student> */
    private Collection $students;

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
    public function __construct(array $data, bool $includeComponents = false)
    {
        $this->data = $data;
        $this->includeComponents = $includeComponents;

        /** @var Collection<int, Student> $students */
        $students = $data['students'] instanceof Collection ? $data['students'] : new Collection;
        $this->students = $students;

        /** @var School|null $school */
        $school = $data['school'] ?? null;
        $this->school = $school instanceof School ? $school : null;
    }

    public function array(): array
    {
        $lastColumn = $this->includeComponents ? 9 : 7;
        $rows = [
            [$this->schoolName()],
            [$this->schoolLocation()],
            [$this->schoolDistrict()],
            [$this->trans('REPORTE DE CALIFICACIONES')],
            [$this->infoLineOne()],
            [$this->infoLineTwo()],
            [null],
            $this->headerRow(),
        ];

        foreach ($this->matrixRows() as $row) {
            $rows[] = $row;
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
        if ($this->includeComponents) {
            return ['A' => 6, 'B' => 38, 'C' => 14, 'D' => 12, 'E' => 12, 'F' => 14, 'G' => 10, 'H' => 10, 'I' => 28];
        }

        return ['A' => 6, 'B' => 38, 'C' => 14, 'D' => 14, 'E' => 10, 'F' => 10, 'G' => 28];
    }

    /**
     * @return list<Drawing>
     */
    public function drawings(): array
    {
        $drawings = [];
        $lastColumn = $this->includeComponents ? 'I' : 'G';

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
        $lastColumn = $this->includeComponents ? 'I' : 'G';
        $observationColumn = $this->includeComponents ? 'I' : 'G';
        $lastDataRow = self::DATA_START_ROW + $this->students->count() - 1;
        $emphasizedColumns = $this->includeComponents
            ? 'G'.self::DATA_START_ROW.":H{$lastDataRow}"
            : 'E'.self::DATA_START_ROW.":F{$lastDataRow}";

        foreach ([1, 2, 3, 4, 5, 6] as $row) {
            $sheet->mergeCells("A{$row}:{$lastColumn}{$row}");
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

        $sheet->getStyle('A'.self::HEADER_ROW.":{$lastColumn}".self::HEADER_ROW)->applyFromArray([
            'font' => ['bold' => true, 'size' => 9, 'color' => ['rgb' => '1E3A8A']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'DBEAFE']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
                'wrapText' => true,
            ],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
        ]);

        if ($lastDataRow >= self::DATA_START_ROW) {
            $sheet->getStyle('A'.self::DATA_START_ROW.":{$lastColumn}{$lastDataRow}")->applyFromArray([
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => '000000']]],
            ]);
            $sheet->getStyle('B'.self::DATA_START_ROW.":B{$lastDataRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle($observationColumn.self::DATA_START_ROW.":{$observationColumn}{$lastDataRow}")
                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $sheet->getStyle($emphasizedColumns)->getFont()->setBold(true);
        }

        if ($this->signatureRow > 0) {
            $sheet->getStyle("B{$this->signatureRow}")->getFont()->setBold(true);
            $sheet->getStyle("B{$this->signatureRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $sheet->getStyle("B{$this->signatureRow}")->getBorders()->getTop()->setBorderStyle(Border::BORDER_THIN);
            $sheet->getStyle("B{$this->signatureRoleRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        if ($this->footerRow > 0) {
            $sheet->mergeCells("A{$this->footerRow}:{$lastColumn}{$this->footerRow}");
            $sheet->getStyle("A{$this->footerRow}:{$lastColumn}{$this->footerRow}")->applyFromArray([
                'font' => ['size' => 8, 'color' => ['rgb' => '666666']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
                'borders' => ['top' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]],
            ]);
        }

        foreach ([1 => 52, 2 => 18, 3 => 16, 4 => 24, 5 => 18, 6 => 18, 7 => 8, self::HEADER_ROW => 28] as $row => $height) {
            $sheet->getRowDimension($row)->setRowHeight($height);
        }

        $sheet->freezePane('C'.self::DATA_START_ROW);
        $sheet->getPageSetup()->setOrientation(PageSetup::ORIENTATION_LANDSCAPE);
        $sheet->getPageSetup()->setFitToWidth(1);
    }

    /**
     * @return array<int, string|null>
     */
    private function headerRow(): array
    {
        if ($this->includeComponents) {
            return [
                $this->trans('N°'),
                $this->trans('Estudiante'),
                $this->trans('FORMATIVA').' '.$this->formativePct().'%',
                $this->trans('EXAMEN'),
                $this->trans('PROYECTO'),
                $this->trans('SUMATIVA').' '.$this->sumativaPct().'%',
                $this->trans('NOTA'),
                $this->trans('CUALIT.'),
                $this->trans('OBSERVACIÓN'),
            ];
        }

        return [
            $this->trans('N°'),
            $this->trans('Estudiante'),
            $this->trans('FORMATIVA').' '.$this->formativePct().'%',
            $this->trans('SUMATIVA').' '.$this->sumativaPct().'%',
            $this->trans('NOTA'),
            $this->trans('CUALIT.'),
            $this->trans('OBSERVACIÓN'),
        ];
    }

    /**
     * @return array<int, array<int, int|float|string|null>>
     */
    private function matrixRows(): array
    {
        $rows = [];
        $index = 1;
        $formativePct = $this->formativePct();
        $examPct = $this->examPct();
        $projectPct = $this->projectPct();

        foreach ($this->students as $student) {
            $blockAverages = [];
            $blocks = $this->data['blocks'] ?? collect();
            foreach ($blocks as $block) {
                $activities = $block->activities;
                $totalActivities = $activities->count();
                if ($totalActivities === 0) {
                    continue;
                }
                $total = 0.0;
                foreach ($activities as $activity) {
                    $grade = $activity->grades->firstWhere('student_id', $student->id);
                    if ($grade && $grade->grade !== null) {
                        $total += (float) $grade->grade;
                    }
                }
                $blockAverages[] = $total / $totalActivities;
            }

            $formativeAvg = $blockAverages !== []
                ? floor(array_sum($blockAverages) / count($blockAverages) * 100) / 100
                : null;

            $exams = $this->data['exams'] ?? collect();
            $projects = $this->data['projects'] ?? collect();
            $examGrade = $exams->get($student->id)?->grade;
            $projectGrade = $projects->get($student->id)?->grade;

            $formativeWeighted = $formativeAvg !== null ? $formativeAvg * ($formativePct / 100) : 0.0;
            $examWeighted = $examGrade !== null ? (float) $examGrade * ($examPct / 100) : 0.0;
            $projectWeighted = $projectGrade !== null ? (float) $projectGrade * ($projectPct / 100) : 0.0;
            $sumativaWeighted = $examWeighted + $projectWeighted;

            $hasData = $formativeAvg !== null || $examGrade !== null || $projectGrade !== null;
            $total = $hasData ? round($formativeWeighted + $examWeighted + $projectWeighted, 2) : null;

            $qualitative = match (true) {
                $total === null => null,
                $total >= 9.00 => 'DA',
                $total >= 7.00 => 'AA',
                $total >= 4.01 => 'PA',
                default => 'NA',
            };

            $missing = [];
            if ($examGrade === null) {
                $missing[] = 'S/EXAMEN';
            }
            if ($projectGrade === null) {
                $missing[] = 'S/PROY';
            }

            $showNota = $total !== null && $missing === [];

            if ($this->includeComponents) {
                $rows[] = [
                    $index++,
                    $this->studentName($student),
                    $formativeAvg !== null ? round($formativeWeighted, 2) : null,
                    $examGrade !== null ? (float) $examGrade : null,
                    $projectGrade !== null ? (float) $projectGrade : null,
                    $examGrade !== null || $projectGrade !== null ? round($sumativaWeighted, 2) : null,
                    $showNota ? $total : null,
                    $qualitative,
                    $missing === [] ? null : implode(', ', $missing),
                ];

                continue;
            }

            $rows[] = [
                $index++,
                $this->studentName($student),
                $formativeAvg !== null ? round($formativeWeighted, 2) : null,
                $sumativaWeighted > 0 ? round($sumativaWeighted, 2) : null,
                $showNota ? $total : null,
                $qualitative,
                $missing === [] ? null : implode(', ', $missing),
            ];
        }

        return $rows;
    }

    private function formativePct(): float
    {
        $scheme = $this->data['gradingScheme'] ?? null;

        return (float) ($scheme->formative_percentage ?? 70);
    }

    private function examPct(): float
    {
        $scheme = $this->data['gradingScheme'] ?? null;

        return (float) ($scheme->exam_percentage ?? 20);
    }

    private function projectPct(): float
    {
        $scheme = $this->data['gradingScheme'] ?? null;

        return (float) ($scheme->project_percentage ?? 10);
    }

    private function sumativaPct(): float
    {
        return $this->examPct() + $this->projectPct();
    }

    private function studentName(Student $student): string
    {
        $user = $student->user;
        if ($user === null) {
            return '';
        }
        $fullName = $user->full_name;

        return is_string($fullName) && $fullName !== '' ? $fullName : trim($user->lastname.' '.$user->name);
    }

    private function schoolName(): string
    {
        $name = $this->school?->name_school;

        return is_string($name) && $name !== '' ? $name : $this->trans('UNIDAD EDUCATIVA');
    }

    private function schoolLocation(): string
    {
        return trim(($this->school->location ?? '').' '.($this->school->address ?? ''));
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
        return sprintf('%s %s %s', (string) $this->trans('Generado por'), (string) config('app.name'), $this->trans('el')).' '.$this->text('generatedAt').' · '.$this->text('trimesterName').' · '.$this->text('gradeName').' · '.$this->text('shiftName').' · '.$this->text('subjectName');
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
                // disco remoto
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
