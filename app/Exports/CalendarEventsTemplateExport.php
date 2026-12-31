<?php

declare(strict_types=1);

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStyles;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class CalendarEventsTemplateExport implements FromArray, WithHeadings, WithStyles
{
    public function array(): array
    {
        return [
            ['Evaluaciones diagnosticas', 'Académica', '2025-09-15', '2025-09-19', 'Primer Trimestre', 'Semana de evaluacion diagnostica', '', 'NO'],
            ['Primer periodo de examenes', 'Exámenes', '2025-11-10', '2025-11-14', 'Primer Trimestre', 'Examenes de mitad de periodo', 'Aulas', 'NO'],
            ['Dia de los Difuntos', 'Feriado', '2025-11-03', '2025-11-03', '', 'Festivo nacional (no laborable)', '', 'SI'],
            ['Navidad', 'Feriado', '2025-12-25', '2025-12-25', '', 'Festivo nacional', '', 'SI'],
            ['Feria institucional de ciencias', 'Feria distrital', '2026-03-20', '2026-03-20', 'Segundo Trimestre', 'Exposicion de proyectos escolares', 'Cancha principal', 'NO'],
            ['Aniversario de la institucion', 'Fiesta institucional', '2026-04-16', '2026-04-16', '', 'Conmemoracion institucional', '', 'NO'],
        ];
    }

    public function headings(): array
    {
        return [
            'TITULO', 'CATEGORIA', 'FECHA INICIO', 'FECHA FIN',
            'TRIMESTRE', 'DESCRIPCION', 'LUGAR', 'NO LABORABLE',
        ];
    }

    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 11]],
        ];
    }
}
