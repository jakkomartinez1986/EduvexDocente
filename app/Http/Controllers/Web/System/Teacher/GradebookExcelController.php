<?php

declare(strict_types=1);

namespace App\Http\Controllers\Web\System\Teacher;

use App\Exports\GradebookAllSummativeExport;
use App\Exports\GradebookFormativeExport;
use App\Exports\GradebookSummativeExport;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Reports\GradebookPdfService;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Exportación a Excel de los reportes del gradebook. Comparte el contexto y
 * la validación con GradebookPdfService para que el archivo coincida con el
 * PDF equivalente.
 */
class GradebookExcelController extends Controller
{
    public function __construct(private readonly GradebookPdfService $gradebook) {}

    public function formative(Request $request): BinaryFileResponse
    {
        $validated = $this->castIds($request->validate([
            'subject_id' => ['required', 'integer'],
            'grade_id' => ['required', 'integer'],
            'trimester_id' => ['required', 'integer'],
            'student_id' => ['nullable', 'integer'],
        ]));

        $user = $request->user();

        $context = $validated + [
            'teacher_id' => $user instanceof User ? $user->teacher?->id : null,
            'teacher_name' => $user instanceof User ? (string) $user->getFullNameAttribute() : '',
        ];

        $this->gradebook->assertDispatchable(GradebookPdfService::FORMATIVE, $context);

        $filename = str_replace(
            '.pdf',
            '.xlsx',
            $this->gradebook->filename(GradebookPdfService::FORMATIVE, $context),
        );

        return Excel::download(
            new GradebookFormativeExport($this->gradebook->formativeReportData($context)),
            $filename,
        );
    }

    public function summative(Request $request): BinaryFileResponse
    {
        return $this->downloadSummative($request, false);
    }

    public function allSummative(Request $request): BinaryFileResponse
    {
        return $this->downloadSummative($request, true);
    }

    private function downloadSummative(Request $request, bool $includeComponents): BinaryFileResponse
    {
        $validated = $this->castIds($request->validate([
            'subject_id' => ['required', 'integer'],
            'grade_id' => ['required', 'integer'],
            'trimester_id' => ['required', 'integer'],
            'student_id' => ['nullable', 'integer'],
        ]));

        $user = $request->user();

        $context = $validated + [
            'teacher_id' => $user instanceof User ? $user->teacher?->id : null,
            'teacher_name' => $user instanceof User ? (string) $user->getFullNameAttribute() : '',
        ];

        $this->gradebook->assertDispatchable(GradebookPdfService::SUMMATIVE, $context);

        $filename = str_replace(
            '.pdf',
            '.xlsx',
            $this->gradebook->filename(GradebookPdfService::SUMMATIVE, $context),
        );

        $data = $this->gradebook->summativeReportData($context);
        $export = $includeComponents
            ? new GradebookAllSummativeExport($data)
            : new GradebookSummativeExport($data);

        if ($includeComponents) {
            $filename = str_replace('Notas_Sumativas_', 'Todas_las_Sumativas_', $filename);
        }

        return Excel::download($export, $filename);
    }

    /**
     * Los inputs validados llegan como strings del request; el contexto debe
     * transportar identificadores enteros para las comparaciones estrictas.
     *
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    private function castIds(array $validated): array
    {
        foreach (['subject_id', 'grade_id', 'trimester_id', 'student_id'] as $key) {
            if (array_key_exists($key, $validated) && $validated[$key] !== null) {
                $validated[$key] = (int) $validated[$key];
            }
        }

        return $validated;
    }
}
