<?php

namespace App\Services\Reports;

use App\Models\Academic\GradeBook\Cualitatives\CareerGuidance\CareerGuidance;
use App\Models\Academic\GradeBook\Cualitatives\CareerGuidance\CareerGuidanceIndicator;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupport;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupportIndicator;
use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotion;
use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotionIndicator;
use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentExam;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentProject;
use App\Models\Academic\GradeBook\Summaries\Supplementary\SupplementaryExam;
use App\Models\Identity\Users\Student;
use App\Models\Management\Enrollments\StudentEnrollment;
use App\Models\Setting\EducationalSettings\Grade;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\GradingScheme;
use App\Models\Setting\YearSettings\ScolarYear;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\TeacherManagement\Attendances\Attendance;
use App\Models\User;
use App\Services\Academic\BehavioralEvaluationService;
use App\Services\Academic\FormativeInputComplianceService;
use App\Services\Academic\Gradebook2026PolicyService;
use App\Services\Academic\GradebookReportComputer;
use App\Services\Academic\PdfReportCache;
use App\Services\Academic\QualitativeGradeService;
use App\Services\AcademicYearService;
use App\Services\SchoolConfigService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Render de los reportes PDF del gradebook (resÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Âºmenes por asignatura y reportes
 * del tutor). Centraliza el cÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³mputo que antes vivÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a en GradebookPdfController
 * para que el job asÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­ncrono GeneratePdfReport lo re-ejecute sin depender de
 * auth(): el contexto serializable (ids + teacher_id/teacher_name) lleva todo
 * lo necesario y el worker resuelve el aÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â±o lectivo activo por su cuenta.
 *
 * Cada mÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â©todo devuelve ['binary' => string, 'filename' => string] y filename()
 * expone el nombre determinÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­stico del archivo para el chequeo previo al
 * dispatch. assertDispatchable() reproduce los abort(404) que el controlador
 * emitÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a en la peticiÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n.
 */
class GradebookPdfService
{
    public const FORMATIVE = 'gradebook_formative';

    public const SUMMATIVE = 'gradebook_summative';

    public const QUALITATIVE = 'gradebook_qualitative';

    public const SUBJECT_ANNUAL = 'gradebook_subject_annual';

    public const SUPLETORIO = 'gradebook_supletorio';

    public const TUTOR_STUDENT = 'gradebook_tutor_student';

    public const TUTOR_STUDENT_TRI = 'gradebook_tutor_student_tri';

    public const TUTOR_FORMATIVE_TRI = 'gradebook_tutor_formative_tri';

    public const TUTOR_ALL_TRI = 'gradebook_tutor_all_tri';

    public const TUTOR_FORMATIVE_PARTIAL_ALL = 'gradebook_tutor_formative_partial_all';

    public const STUDENT_TRI = 'gradebook_student_tri';

    public const STUDENT_ANNUAL = 'gradebook_student_annual';

    public const TUTOR_ALL_ANNUAL = 'gradebook_tutor_all_annual';

    /** @var list<string> */
    private const TUTOR_TYPES = [
        self::TUTOR_STUDENT, self::TUTOR_STUDENT_TRI, self::TUTOR_FORMATIVE_TRI,
        self::TUTOR_ALL_TRI, self::TUTOR_FORMATIVE_PARTIAL_ALL, self::TUTOR_ALL_ANNUAL, self::STUDENT_TRI, self::STUDENT_ANNUAL,
    ];

    public function __construct(
        private readonly GradebookReportComputer $reportComputer,
        private readonly Gradebook2026PolicyService $gradebook2026Policy,
        private readonly AcademicYearService $years,
        private readonly SchoolConfigService $schoolConfig,
        private readonly PdfReportCache $pdfCache,
    ) {}

    /**
     * Reproduce los abort(404) que el controlador emitÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a en la peticiÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n para no
     * encolar trabajo imposible (sin asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n, estudiante o trimestre).
     *
     * @param  array<string, mixed>  $ctx
     */
    public function assertDispatchable(string $type, array $ctx): void
    {
        $yearId = $this->years->getActiveYearId();
        $teacherId = $ctx['teacher_id'];

        if (in_array($type, self::TUTOR_TYPES, true)) {
            $tutorSchedule = ClassSchedule::where('teacher_id', $teacherId)
                ->where('year_id', $yearId)
                ->whereHas('subject', fn ($q) => $q->where('subject_name', 'like', '%Acompa%amiento integral en el aula%'))
                ->first();

            abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

            if (isset($ctx['student_id'])) {
                $student = Student::where('id', $ctx['student_id'])
                    ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $tutorSchedule->grade_id)->where('year_id', $yearId))
                    ->first();

                abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));
            }

            if (isset($ctx['trimester_id'])) {
                $period = AcademicPeriod::query()->whereKey($ctx['trimester_id'])->firstOrFail();
                abort_if($period->is_supletorio, 404, __('Trimestre no encontrado.'));
            }

            if ($type === self::TUTOR_FORMATIVE_PARTIAL_ALL) {
                abort_if(
                    ! $this->gradebook2026Policy->allowsFormativePartial(
                        (int) $tutorSchedule->grade_id,
                        (int) ($ctx['partial_number'] ?? 0),
                    ),
                    404,
                    __('El parcial seleccionado no admite reporte formativo para este nivel.'),
                );
            }

            return;
        }

        $schedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('subject_id', $ctx['subject_id'])
            ->where('grade_id', $ctx['grade_id'])
            ->where('year_id', $yearId)
            ->first();

        abort_if(! $schedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el horario.'));

        if (isset($ctx['trimester_id'])) {
            $period = AcademicPeriod::find($ctx['trimester_id']);
            abort_if(! $period || $period->is_supletorio, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el trimestre.'));
        }

        if ($type === self::SUMMATIVE) {
            app(FormativeInputComplianceService::class)->ensureCanGenerateSummativeReport(
                (int) $ctx['subject_id'],
                (int) $ctx['grade_id'],
                (int) $ctx['trimester_id'],
                (int) $yearId,
                (int) $teacherId,
            );
        }
    }

    /**
     * Buckets de PdfReportCache que determinan la versiÃƒâ€¡Ã…Â¸ÃƒÂ¯Ã‚Â¿Ã‚Â½ÃƒÂ¯Ã‚Â¿Ã‚Â½n del archivo de un
     * tipo de reporte. Ãƒâ€¡Ã…Â¸ÃƒÂ¯Ã‚Â¿Ã‚Â½ÃƒÂ¯Ã‚Â¿Ã‚Â½nica autoridad sobre quÃƒâ€¡Ã…Â¸ÃƒÂ¯Ã‚Â¿Ã‚Â½ÃƒÂ¯Ã‚Â¿Ã‚Â½ buckets participan en
     * filename() y versionSignature() para que ambos deriven la misma versiÃƒâ€¡Ã…Â¸ÃƒÂ¯Ã‚Â¿Ã‚Â½ÃƒÂ¯Ã‚Â¿Ã‚Â½n.
     *
     * @param  array<string, mixed>  $ctx
     * @return list<string>
     */
    private function bucketsFor(string $type, array $ctx): array
    {
        $templateBucket = ['template:2026-12-19b'];
        if (in_array($type, self::TUTOR_TYPES, true)) {
            if (in_array($type, [self::TUTOR_ALL_TRI, self::TUTOR_FORMATIVE_PARTIAL_ALL, self::TUTOR_ALL_ANNUAL], true)) {
                $r = $this->tutorResolved($ctx);

                return array_values(array_merge(
                    $templateBucket,
                    $type === self::TUTOR_ALL_ANNUAL ? ["behavioral:{$r['year_id']}"] : [],
                    ClassSchedule::where('grade_id', $r['tutorSchedule']->grade_id)
                        ->where('year_id', $r['year_id'])
                        ->distinct()
                        ->pluck('subject_id')
                        ->map(fn (int $subjectId): string => "subject-grade:{$subjectId}:{$r['tutorSchedule']->grade_id}")
                        ->all(),
                ));
            }

            if (! isset($ctx['student_id'])) {
                return $templateBucket;
            }

            $r = $this->tutorResolved($ctx);

            return array_merge(
                $templateBucket,
                $type === self::STUDENT_ANNUAL ? ["behavioral:{$r['year_id']}"] : [],
                ["student:{$ctx['student_id']}"],
            );
        }

        if (! isset($ctx['subject_id'], $ctx['grade_id'])) {
            return $templateBucket;
        }

        return array_merge($templateBucket, ["subject-grade:{$ctx['subject_id']}:{$ctx['grade_id']}"]);
    }

    /**
     * Nombre determinÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­stico del archivo; usa las mismas bÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Âºsquedas baratas que
     * los renderers para que el chequeo previo coincida con el resultado.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function filename(string $type, array $ctx): string
    {
        $safe = static fn (mixed $value): string => str_replace(['/', '\\', ':'], '-', (string) $value);

        if (in_array($type, self::TUTOR_TYPES, true)) {
            $r = $this->tutorResolved($ctx);
            $studentName = trim(($r['student']?->user->lastname ?? '').' '.($r['student']?->user->name ?? ''));

            $name = match ($type) {
                self::TUTOR_STUDENT => 'Reporte_Notas_'.$safe($studentName).'.pdf',
                self::TUTOR_STUDENT_TRI => 'Reporte_Notas_'.$safe($studentName).'_'.$safe($r['period']->trimester_name).'.pdf',
                self::TUTOR_FORMATIVE_TRI => 'Formativas_'.$safe($studentName).'_'.$safe($r['period']->trimester_name).'.pdf',
                self::TUTOR_ALL_TRI => 'Notas_Todos_'.$safe($r['gradeName']).'_'.$safe($r['period']->trimester_name).'.pdf',
                self::TUTOR_FORMATIVE_PARTIAL_ALL => 'Formativas_Todos_'.$safe($r['gradeName']).'_Periodo'.(int) ($ctx['trimester_id'] ?? 0).'_Parcial'.(int) ($ctx['partial_number'] ?? 0).'.pdf',
                self::TUTOR_ALL_ANNUAL => 'Reporte_Anual_Todos_'.$safe($r['gradeName']).'.pdf',
                self::STUDENT_TRI => 'Reporte_Trimestre_'.$safe($studentName).'_'.$safe($r['period']->trimester_name).'.pdf',
                self::STUDENT_ANNUAL => 'Reporte_Anual_'.$studentName.'.pdf',
            };

            return substr($name, 0, -4).$this->versionSuffix($this->bucketsFor($type, $ctx)).'.pdf';
        }

        $r = $this->subjectResolved($ctx);

        $name = match ($type) {
            self::FORMATIVE => 'Notas_Formativas_'.$safe($r['gradeName']).'_'.$safe($r['period']->trimester_name).'.pdf',
            self::SUMMATIVE => 'Notas_Sumativas_'.$safe($r['gradeName']).'_'.$safe($r['period']->trimester_name).'.pdf',
            self::QUALITATIVE => "Reporte_Cualitativo_{$r['subjectName']}_{$r['gradeName']}_{$r['period']?->trimester_name}.pdf",
            self::SUBJECT_ANNUAL => 'Informe_Anual_'.$safe($r['subjectName']).'_'.$safe($r['gradeName']).'.pdf',
            self::SUPLETORIO => 'Supletorio_'.$safe($r['subjectName']).'_'.$safe($r['gradeName']).'.pdf',
            default => throw new \RuntimeException("Tipo de reporte no soportado: {$type}"),
        };

        return substr($name, 0, -4).$this->versionSuffix($this->bucketsFor($type, $ctx)).'.pdf';
    }

    /**
     * Hash corto de la versiÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de los buckets que afectan al reporte. Comparte
     * bucketsFor() con filename() para que uniqueId() del job cambie
     * exactamente cuando el archivo cambiarÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a de nombre (capa 3 del cache
     * strategy) sin replicar la lÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³gica de buckets.
     *
     * @param  array<string, mixed>  $ctx
     */
    public function versionSignature(string $type, array $ctx): string
    {
        return $this->bucketVersionsSignature($this->bucketsFor($type, $ctx));
    }

    /**
     * Suffix determinÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­stico de versiÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n para el nombre de archivo: cambia cuando
     * se incrementa la versiÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de cualquier bucket que invalida el reporte,
     * forzando que el Object Storage aloje un archivo nuevo en vez de re-servir
     * el PDF obsoleto. Debe usarse coherentemente en filename() y en el render
     * para que el chequeo previo al dispatch coincida con el archivo real.
     *
     * @param  list<string>  $buckets
     */
    private function versionSuffix(array $buckets): string
    {
        $signature = $this->bucketVersionsSignature($buckets);

        return $signature === '' ? '' : '.v'.$signature;
    }

    /**
     * Hash determinÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­stico de las versiones actuales de un conjunto de buckets.
     *
     * @param  list<string>  $buckets
     */
    private function bucketVersionsSignature(array $buckets): string
    {
        if ($buckets === []) {
            return '';
        }

        sort($buckets);

        $versions = [];
        foreach ($buckets as $bucket) {
            $versions[] = $this->pdfCache->version($bucket);
        }

        return substr(hash('xxh128', implode(':', $versions)), 0, 12);
    }

    /**
     * Contexto y bloques de evaluaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n compartidos por el PDF y el Excel de
     * notas formativas, para que ambos reportes presenten la misma matriz.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function formativeReportData(array $ctx): array
    {
        $data = $this->buildContext($ctx);

        $studentIds = collect($data['students'])->pluck('id')->all();

        $blocks = AssessmentBlock::where('year_id', $data['year_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('grade_id', $data['grade_id'])
            ->where('trimester_id', $data['trimester_id'])
            ->where('teacher_id', $data['teacher_id'])
            ->with(['activities.grades' => function ($q) use ($studentIds) {
                $q->whereIn('student_id', $studentIds);
            }])
            ->orderBy('order')
            ->orderBy('created_at')
            ->get();

        return $data + ['blocks' => $blocks];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function formative(array $ctx): array
    {
        return [
            'binary' => $this->renderPdf('pdf.gradebook-formative', $this->formativeReportData($ctx), 'a4', 'portrait'),
            'filename' => $this->filename(self::FORMATIVE, $ctx),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    /**
     * Contexto, bloques, exÃƒÆ’Ã‚Â¡menes y proyectos compartidos por el PDF y el
     * Excel de notas sumativas, para que ambos reportes coincidan.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    public function summativeReportData(array $ctx): array
    {
        $data = $this->buildContext($ctx);

        $studentIds = collect($data['students'])->pluck('id')->all();

        $exams = StudentExam::where('year_id', $data['year_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('grade_id', $data['grade_id'])
            ->where('trimester_id', $data['trimester_id'])
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy('student_id');

        $projects = StudentProject::where('year_id', $data['year_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('grade_id', $data['grade_id'])
            ->where('trimester_id', $data['trimester_id'])
            ->whereIn('student_id', $studentIds)
            ->get()
            ->keyBy('student_id');

        $blocks = AssessmentBlock::where('year_id', $data['year_id'])
            ->where('subject_id', $data['subject_id'])
            ->where('grade_id', $data['grade_id'])
            ->where('trimester_id', $data['trimester_id'])
            ->where('teacher_id', $data['teacher_id'])
            ->with(['activities.grades' => function ($q) use ($studentIds) {
                $q->whereIn('student_id', $studentIds);
            }])
            ->orderBy('order')
            ->orderBy('created_at')
            ->get();

        return $data + ['exams' => $exams, 'projects' => $projects, 'blocks' => $blocks];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function summative(array $ctx): array
    {
        return [
            'binary' => $this->renderPdf('pdf.gradebook-summative', $this->summativeReportData($ctx), 'a4', 'portrait'),
            'filename' => $this->filename(self::SUMMATIVE, $ctx),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function qualitative(array $ctx): array
    {
        $data = $this->buildContext($ctx);

        $subjectName = $data['subjectName'];
        $nameLower = strtolower(Str::ascii($subjectName));

        if (str_contains($nameLower, 'orientacion vocacional') || str_contains($nameLower, 'ovp')) {
            $qualType = 'career_guidance';
            $eje = $this->getEjeForGrade($data['grade_id']);
            $indicators = CareerGuidanceIndicator::where(fn ($q) => $q->where('grade_id', $data['grade_id'])->orWhereNull('grade_id'))
                ->when($eje, fn ($q) => $q->where('eje', $eje))
                ->orderBy('order')->get()->toArray();
            $grades = CareerGuidance::where('subject_id', $data['subject_id'])
                ->where('grade_id', $data['grade_id'])
                ->where('trimester_id', $data['trimester_id'])
                ->where('year_id', $data['year_id'])
                ->get()
                ->pluck('value', fn ($g) => $g->student_id.'_'.$g->indicator_id)
                ->toArray();
        } elseif (str_contains($nameLower, 'acompanamiento integral') || str_contains($nameLower, 'aiac') || str_contains($nameLower, 'civica')) {
            $qualType = 'classroom_support';
            $indicators = IntegralClassroomSupportIndicator::orderBy('order')->get()->toArray();
            $grades = IntegralClassroomSupport::where('subject_id', $data['subject_id'])
                ->where('grade_id', $data['grade_id'])
                ->where('trimester_id', $data['trimester_id'])
                ->where('year_id', $data['year_id'])
                ->get()
                ->pluck('value', fn ($g) => $g->student_id.'_'.$g->skill_id)
                ->toArray();
        } elseif (str_contains($nameLower, 'animacion a la lectura')) {
            $qualType = 'reading_promotion';
            $indicators = ReadingPromotionIndicator::orderBy('order')->get()->toArray();
            $grades = ReadingPromotion::where('subject_id', $data['subject_id'])
                ->where('grade_id', $data['grade_id'])
                ->where('trimester_id', $data['trimester_id'])
                ->where('year_id', $data['year_id'])
                ->get()
                ->pluck('value', fn ($g) => $g->student_id.'_'.$g->indicator_id)
                ->toArray();
        } else {
            abort(404, __('Esta asignatura no es cualitativa.'));
        }

        $qualitative = app(QualitativeGradeService::class);
        $averages = [];
        foreach ($data['students'] as $student) {
            $averages[$student->id] = $qualitative->calculateAverage(
                (int) $student->id,
                $qualType,
                $indicators,
                $grades,
            );
        }

        $filename = $this->filename(self::QUALITATIVE, $ctx);

        return [
            'binary' => $this->renderPdf('pdf.qualitative-report', $data + [
                'indicators' => $indicators,
                'grades' => $grades,
                'qualType' => $qualType,
                'averages' => $averages,
            ], 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function subjectAnnual(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $schedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('subject_id', $ctx['subject_id'])
            ->where('grade_id', $ctx['grade_id'])
            ->where('year_id', $yearId)
            ->with('grade.nivel.shift', 'subject')
            ->first();

        abort_if(! $schedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el horario.'));

        $students = Student::whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $ctx['grade_id'])->where('year_id', $yearId))
            ->with('user')
            ->orderBy(User::select('lastname')->whereColumn('users.id', 'students.user_id'))
            ->get();

        $subjectId = $ctx['subject_id'];
        $gradeId = $ctx['grade_id'];

        $trimesters = AcademicPeriod::where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', false)
            ->orderBy('id')
            ->get();

        $trimesterInfo = $trimesters->map(fn ($t) => ['id' => $t->id, 'name' => $t->trimester_name])->toArray();

        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();

        $studentIds = $students->pluck('id')->all();

        $totalsByStudent = [];
        foreach ($trimesters as $period) {
            $aggregates = $this->reportComputer->classTrimesterAggregates(
                $yearId,
                $subjectId,
                $gradeId,
                $teacherId,
                (int) $period->id,
                $studentIds,
                $gradingScheme,
            );

            foreach ($studentIds as $studentId) {
                $totalsByStudent[$studentId][] = $aggregates[$studentId]['total'] ?? null;
            }
        }

        $studentsData = $students->map(function ($student) use ($totalsByStudent): array {
            $studentName = trim(($student->user->lastname ?? '').' '.($student->user->name ?? ''));

            return [
                'name' => $studentName,
                'trimesters' => $totalsByStudent[$student->id] ?? [],
            ];
        })->values()->all();

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradeData = $schedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $subjectName = $schedule->subject->subject_name ?? '';
        $filename = $this->filename(self::SUBJECT_ANNUAL, $ctx);

        $viewData = [
            'school' => $school,
            'subjectName' => $subjectName,
            'gradeName' => $gradeName,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'gradingScheme' => $gradingScheme,
            'trimesters' => $trimesterInfo,
            'studentsData' => $studentsData,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.subject-annual-report', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function supletorio(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $schedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('subject_id', $ctx['subject_id'])
            ->where('grade_id', $ctx['grade_id'])
            ->where('year_id', $yearId)
            ->with('grade.nivel.shift', 'subject')
            ->first();

        abort_if(! $schedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el horario.'));

        $students = Student::whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $ctx['grade_id'])->where('year_id', $yearId))
            ->with('user')
            ->orderBy(User::select('lastname')->whereColumn('users.id', 'students.user_id'))
            ->get();

        $subjectId = $ctx['subject_id'];
        $gradeId = $ctx['grade_id'];

        $trimesters = AcademicPeriod::where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', false)
            ->orderBy('id')
            ->get();

        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();

        $studentIds = $students->pluck('id')->all();

        $totalsByStudent = [];
        foreach ($trimesters as $period) {
            $aggregates = $this->reportComputer->classTrimesterAggregates(
                $yearId,
                $subjectId,
                $gradeId,
                $teacherId,
                (int) $period->id,
                $studentIds,
                $gradingScheme,
            );

            foreach ($studentIds as $studentId) {
                $totalsByStudent[$studentId][] = $aggregates[$studentId]['total'] ?? null;
            }
        }

        $supExams = $studentIds === []
            ? collect()
            : SupplementaryExam::query()
                ->where('subject_id', $subjectId)
                ->where('grade_id', $gradeId)
                ->where('year_id', $yearId)
                ->whereIn('student_id', $studentIds)
                ->get()
                ->keyBy('student_id');

        $studentsData = $students->map(function ($student) use ($totalsByStudent, $supExams): array {
            $studentName = trim(($student->user->lastname ?? '').' '.($student->user->name ?? ''));

            return [
                'name' => $studentName,
                'trimesters' => $totalsByStudent[$student->id] ?? [],
                'supletorio' => $supExams->get($student->id)?->grade,
            ];
        })->values()->all();

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradeData = $schedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $subjectName = $schedule->subject->subject_name ?? '';
        $filename = $this->filename(self::SUPLETORIO, $ctx);

        $viewData = [
            'school' => $school,
            'subjectName' => $subjectName,
            'gradeName' => $gradeName,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'gradingScheme' => $gradingScheme,
            'studentsData' => $studentsData,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.supletorio-report', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function tutorStudent(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $gradeId = $tutorSchedule->grade_id;

        $student = Student::where('id', $ctx['student_id'])
            ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->with('user')
            ->first();

        abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));

        $studentId = $ctx['student_id'];
        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $trimesters = AcademicPeriod::where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', false)
            ->orderBy('id')
            ->get();

        $subjectsById = Subject::whereIn('id', $subjectIds)->get()->keyBy('id');
        $loaded = $this->reportComputer->loadClassData($yearId, $gradeId, $subjectIds->all(), $trimesters->pluck('id')->all(), [$studentId]);

        $subjectsData = [];
        $allowedPartials = $this->gradebook2026Policy->formativePartialsForGrade($gradeId);
        foreach ($subjectsById as $subjectId => $subject) {
            $subjectGrades = [];
            foreach ($trimesters as $period) {
                $cell = $subjectId.'|'.$period->id;
                $formative = $this->reportComputer->formativeByStudent(
                    ($loaded->blocks->get($cell) ?? collect())
                        ->filter(fn ($block): bool => in_array($block->numero_parcial, $allowedPartials, true))
                        ->values(),
                    [$studentId],
                )[$studentId];

                $exam = $loaded->exams->get($cell)?->get($studentId);
                $project = $loaded->projects->get($cell)?->get($studentId);

                $subjectGrades[] = [
                    'trimester' => $period->trimester_name,
                    'formative' => $formative,
                    'exam' => $exam?->grade,
                    'project' => $project?->grade,
                ];
            }

            $subjectsData[] = [
                'name' => $subject->subject_name,
                'trimesters' => $subjectGrades,
            ];
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();
        $inspector = User::whereHas('roles', fn ($q) => $q->where('name', 'INSPECTOR'))->first();

        $gradeData = $tutorSchedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $filename = $this->filename(self::TUTOR_STUDENT, $ctx);

        $viewData = [
            'school' => $school,
            'student' => $student,
            'subjectsData' => $subjectsData,
            'gradeName' => $gradeName,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'inspectorName' => $inspector?->fullname ?? '',
            'gradingScheme' => $gradingScheme,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.tutor-student-report', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function tutorStudentTri(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $gradeId = $tutorSchedule->grade_id;

        $student = Student::where('id', $ctx['student_id'])
            ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->with('user')
            ->first();

        abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));

        $period = AcademicPeriod::query()->whereKey($ctx['trimester_id'])->firstOrFail();
        abort_if($period->is_supletorio, 404, __('Trimestre no encontrado.'));

        $studentId = $ctx['student_id'];
        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $subjectsById = Subject::whereIn('id', $subjectIds)->get()->keyBy('id');
        $loaded = $this->reportComputer->loadClassData($yearId, $gradeId, $subjectIds->all(), [$period->id], [$studentId]);

        $subjectsData = [];
        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();
        $allowedPartials = $this->gradebook2026Policy->formativePartialsForGrade($gradeId);
        foreach ($subjectsById as $subjectId => $subject) {
            $cell = $subjectId.'|'.$period->id;
            $formative = $this->reportComputer->formativeByStudent(
                ($loaded->blocks->get($cell) ?? collect())
                    ->filter(fn ($block): bool => in_array($block->numero_parcial, $allowedPartials, true))
                    ->values(),
                [$studentId],
            )[$studentId];

            $exam = $loaded->exams->get($cell)?->get($studentId);
            $project = $loaded->projects->get($cell)?->get($studentId);
            $examGrade = $exam?->grade !== null ? (float) $exam->grade : null;
            $projectGrade = $project?->grade !== null ? (float) $project->grade : null;
            $trimesterTotal = $this->gradebook2026Policy->trimesterAverage(
                $formative,
                $examGrade,
                $projectGrade,
                $gradingScheme,
            );

            $subjectsData[] = [
                'name' => $subject->subject_name,
                'formative' => $formative,
                'formativeWeighted' => $this->gradebook2026Policy->trimesterAverage($formative, null, null, $gradingScheme),
                'exam' => $examGrade,
                'examWeighted' => $this->gradebook2026Policy->trimesterAverage(null, $examGrade, null, $gradingScheme),
                'project' => $projectGrade,
                'projectWeighted' => $this->gradebook2026Policy->trimesterAverage(null, null, $projectGrade, $gradingScheme),
                'trimesterTotal' => $trimesterTotal,
                'equivalent' => $trimesterTotal === null
                    ? null
                    : $this->gradebook2026Policy->quantitativeEquivalent($trimesterTotal),
            ];
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $inspector = User::whereHas('roles', fn ($q) => $q->where('name', 'INSPECTOR'))->first();

        $gradeData = $tutorSchedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $filename = $this->filename(self::TUTOR_STUDENT_TRI, $ctx);

        $formativePct = (float) ($gradingScheme->formative_percentage ?? 70);
        $examPct = (float) ($gradingScheme->exam_percentage ?? 20);
        $projectPct = (float) ($gradingScheme->project_percentage ?? 10);
        $viewData = [
            'school' => $school,
            'student' => $student,
            'subjectsData' => $subjectsData,
            'qualSubjectsData' => [],
            'trimesterName' => $period->trimester_name,
            'gradeName' => $gradeName,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'levelName' => $gradeData->nivel->nivel_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'inspectorName' => $inspector?->fullname ?? '',
            'gradingScheme' => $gradingScheme,
            'formativePct' => $formativePct,
            'sumativePct' => round($examPct + $projectPct),
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.tutor-student-report-trimester', $viewData, 'a4', 'landscape'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function tutorFormativeTri(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $gradeId = $tutorSchedule->grade_id;

        $student = Student::where('id', $ctx['student_id'])
            ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->with('user')
            ->first();

        abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));

        $period = AcademicPeriod::find($ctx['trimester_id']);
        abort_if(! $period || $period->is_supletorio, 404, __('Trimestre no encontrado.'));

        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $subjectsById = Subject::whereIn('id', $subjectIds->all())->get()->keyBy('id');

        $eje = $this->getEjeForGrade($gradeId);
        $careerIndicators = CareerGuidanceIndicator::where(fn ($q) => $q->where('grade_id', $gradeId)->orWhereNull('grade_id'))
            ->when($eje, fn ($q) => $q->where('eje', $eje))
            ->orderBy('order')
            ->get();
        $classroomIndicators = IntegralClassroomSupportIndicator::orderBy('order')->get();
        $readingIndicators = ReadingPromotionIndicator::orderBy('order')->get();

        $numericSubjectIds = [];
        $qualSubjectEntries = [];

        foreach ($subjectIds as $subjectId) {
            $subject = $subjectsById->get($subjectId);
            if (! $subject) {
                continue;
            }

            $qualType = $this->qualitativeTypeForSubjectName($subject->subject_name);

            if ($qualType) {
                $qualSubjectEntries[] = ['type' => $qualType, 'subjectId' => $subjectId, 'subjectName' => $subject->subject_name];
            } else {
                $numericSubjectIds[] = $subjectId;
            }
        }

        $studentId = $ctx['student_id'];
        $loaded = $numericSubjectIds !== []
            ? $this->reportComputer->loadClassData($yearId, $gradeId, $numericSubjectIds, [$period->id], [$studentId])
            : null;

        $subjectsData = [];
        $qualitative = app(QualitativeGradeService::class);

        foreach ($qualSubjectEntries as $entry) {
            $subjectId = $entry['subjectId'];
            $qualType = $entry['type'];

            /** @var Collection<int, mixed> $indicators */
            $indicators = collect();
            /** @var Collection<int, mixed> $grades */
            $grades = collect();

            if ($qualType === 'career_guidance') {
                $indicators = $careerIndicators;
                $grades = CareerGuidance::where('subject_id', $subjectId)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $period->id)
                    ->where('year_id', $yearId)
                    ->where('student_id', $studentId)
                    ->get()
                    ->keyBy('indicator_id');
            } elseif ($qualType === 'classroom_support') {
                $indicators = $classroomIndicators;
                $grades = IntegralClassroomSupport::where('subject_id', $subjectId)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $period->id)
                    ->where('year_id', $yearId)
                    ->where('student_id', $studentId)
                    ->get()
                    ->keyBy('skill_id');
            } elseif ($qualType === 'reading_promotion') {
                $indicators = $readingIndicators;
                $grades = ReadingPromotion::where('subject_id', $subjectId)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $period->id)
                    ->where('year_id', $yearId)
                    ->where('student_id', $studentId)
                    ->get()
                    ->keyBy('indicator_id');
            }

            $values = [];
            foreach ($indicators as $indicator) {
                $values[] = $grades->get($indicator->id)?->value;
            }

            $subjectsData[] = [
                'name' => $entry['subjectName'],
                'blocks' => collect(),
                'qualType' => $qualType,
                'indicators' => $indicators,
                'grades' => $grades,
                'averageLetter' => $qualitative->calculateAverageFromValues($qualType, $values),
                'averageNumeric' => $qualType === 'reading_promotion'
                    ? $qualitative->readingAverage($values)
                    : null,
            ];
        }

        $allowedPartials = $this->gradebook2026Policy->formativePartialsForGrade($gradeId);
        foreach ($numericSubjectIds as $subjectId) {
            $subject = $subjectsById->get($subjectId);
            if (! $subject) {
                continue;
            }

            $cell = $subjectId.'|'.$period->id;
            $blocks = ($loaded?->blocks->get($cell) ?? collect())
                ->filter(fn ($block): bool => in_array($block->numero_parcial, $allowedPartials, true))
                ->values();
            $subjectsData[] = [
                'name' => $subject->subject_name,
                'blocks' => $blocks,
                'qualType' => null,
            ];
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();
        $inspector = User::whereHas('roles', fn ($q) => $q->where('name', 'INSPECTOR'))->first();

        $gradeData = $tutorSchedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $viewData = [
            'school' => $school,
            'student' => $student,
            'subjectsData' => $subjectsData,
            'trimesterName' => $period->trimester_name,
            'gradeName' => $gradeName,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'inspectorName' => $inspector?->fullname ?? '',
            'gradingScheme' => $gradingScheme,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        $filename = $this->filename(self::TUTOR_FORMATIVE_TRI, $ctx);

        return [
            'binary' => $this->renderPdf('pdf.tutor-student-formative-trimester', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function tutorAllTri(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $gradeId = $tutorSchedule->grade_id;
        $selectedPeriod = AcademicPeriod::find($ctx['trimester_id']);
        abort_if(! $selectedPeriod || $selectedPeriod->is_supletorio, 404, __('Trimestre no encontrado.'));

        $allPeriods = AcademicPeriod::where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', false)
            ->orderBy('id')
            ->get();

        $periodsToShow = $allPeriods->filter(fn ($p) => $p->id <= $selectedPeriod->id)->values();

        $studentIds = StudentEnrollment::active()
            ->where('year_id', $yearId)
            ->where('grade_id', $gradeId)
            ->pluck('student_id');

        $students = Student::whereIn('id', $studentIds)
            ->with('user')
            ->orderByRaw("COALESCE(NULLIF((SELECT u2.lastname FROM users u2 WHERE u2.id = students.user_id), ''), 'zzz')")
            ->get();

        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $subjectsById = Subject::whereIn('id', $subjectIds->all())->get()->keyBy('id');

        $subjects = [];
        $qualSubjectIds = [];
        $numericSubjectIds = [];
        foreach ($subjectIds as $subjectId) {
            $subject = $subjectsById->get($subjectId);
            if (! $subject) {
                continue;
            }
            $qualType = $this->qualitativeTypeForSubjectName($subject->subject_name);
            if ($qualType) {
                $qualSubjectIds[] = $subjectId;
                $subjects[] = ['id' => $subjectId, 'name' => $subject->subject_name, 'isQual' => true, 'qualType' => $qualType];
            } else {
                $numericSubjectIds[] = $subjectId;
                $subjects[] = ['id' => $subjectId, 'name' => $subject->subject_name, 'isQual' => false];
            }
        }

        $qualitative = app(QualitativeGradeService::class);
        $eje = $this->getEjeForGrade($gradeId);
        $indicatorSets = [
            'career_guidance' => CareerGuidanceIndicator::where(fn ($q) => $q->where('grade_id', $gradeId)->orWhereNull('grade_id'))
                ->when($eje, fn ($q) => $q->where('eje', $eje))
                ->orderBy('order')
                ->get(),
            'classroom_support' => IntegralClassroomSupportIndicator::orderBy('order')->get(),
            'reading_promotion' => ReadingPromotionIndicator::orderBy('order')->get(),
        ];
        $sfoLetters = ['S', 'F', 'O', 'N'];

        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();

        $periodIds = $periodsToShow->pluck('id')->all();
        $studentIdArr = $studentIds->all();

        $allReadingGrades = ReadingPromotion::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->whereIn('subject_id', $qualSubjectIds)
            ->whereIn('student_id', $studentIdArr)
            ->whereIn('trimester_id', $periodIds)
            ->get()
            ->groupBy(fn ($g) => $g->student_id.'|'.$g->subject_id.'|'.$g->trimester_id);

        $allCareerGuidance = CareerGuidance::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->whereIn('subject_id', $qualSubjectIds)
            ->whereIn('student_id', $studentIdArr)
            ->whereIn('trimester_id', $periodIds)
            ->get()
            ->groupBy(fn ($g) => $g->student_id.'|'.$g->subject_id.'|'.$g->trimester_id);

        $allClassroomSupport = IntegralClassroomSupport::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->whereIn('subject_id', $qualSubjectIds)
            ->whereIn('student_id', $studentIdArr)
            ->whereIn('trimester_id', $periodIds)
            ->get()
            ->groupBy(fn ($g) => $g->student_id.'|'.$g->subject_id.'|'.$g->trimester_id);

        $loaded = $numericSubjectIds !== []
            ? $this->reportComputer->loadClassData($yearId, $gradeId, $numericSubjectIds, $periodIds, $studentIdArr)
            : null;

        $formativeByStudent = [];
        if ($loaded) {
            foreach ($studentIdArr as $sId) {
                $formativeByStudent[$sId] = $this->reportComputer->formativeByStudent(
                    collect(),
                    [$sId],
                );
            }
        }

        $allowedPartials = $this->gradebook2026Policy->formativePartialsForGrade($gradeId);
        $studentsData = [];
        foreach ($students as $student) {
            $sId = $student->id;
            $subjectResults = [];

            foreach ($subjects as $subj) {
                $trimesterTotals = [];

                foreach ($periodsToShow as $period) {
                    if ($subj['isQual']) {
                        $letter = null;
                        $obs = '';
                        $cellKey = $sId.'|'.$subj['id'].'|'.$period->id;

                        $type = $subj['qualType'];
                        $grades = match ($type) {
                            'reading_promotion' => $allReadingGrades->get($cellKey) ?? collect(),
                            'career_guidance' => $allCareerGuidance->get($cellKey) ?? collect(),
                            default => $allClassroomSupport->get($cellKey) ?? collect(),
                        };
                        $gradeByIndicator = $grades->keyBy($type === 'classroom_support' ? 'skill_id' : 'indicator_id');

                        $values = [];
                        $counts = ['S' => 0, 'F' => 0, 'O' => 0, 'N' => 0];
                        foreach ($indicatorSets[$type] as $indicator) {
                            $value = $gradeByIndicator->get($indicator->id)?->value;
                            $values[] = $value;
                            if ($type !== 'reading_promotion' && $value && isset($counts[$value])) {
                                $counts[$value]++;
                            }
                        }

                        $letter = $qualitative->calculateAverageFromValues($type, $values);

                        if ($type !== 'reading_promotion') {
                            $maxCount = max($counts);
                            if ($maxCount > 0) {
                                foreach ($sfoLetters as $l) {
                                    if ($counts[$l] === $maxCount) {
                                        $obs = $l;
                                        break;
                                    }
                                }
                            }
                        }

                        $trimesterTotals[] = ['grade' => $letter, 'obs' => $obs];
                    } else {
                        $cell = $subj['id'].'|'.$period->id;
                        $blocks = ($loaded?->blocks->get($cell) ?? collect())
                            ->filter(fn ($block): bool => in_array($block->numero_parcial, $allowedPartials, true))
                            ->values();

                        $blockAverages = [];
                        foreach ($blocks as $block) {
                            $totalActivities = $block->activities->count();
                            if ($totalActivities === 0) {
                                continue;
                            }
                            $total = 0;
                            foreach ($block->activities as $activity) {
                                $grade = $activity->grades->firstWhere('student_id', $sId);
                                if ($grade && $grade->grade !== null) {
                                    $total += $grade->grade;
                                }
                            }
                            $blockAverages[] = floor($total / $totalActivities * 100) / 100;
                        }
                        $formativeAvg = count($blockAverages) > 0
                            ? floor(array_sum($blockAverages) / count($blockAverages) * 100) / 100
                            : null;

                        $exam = $loaded?->exams->get($cell)?->get($sId);
                        $project = $loaded?->projects->get($cell)?->get($sId);
                        $examGrade = $exam?->grade !== null ? (float) $exam->grade : null;
                        $projectGrade = $project?->grade !== null ? (float) $project->grade : null;
                        $total = $this->gradebook2026Policy->trimesterAverage(
                            $formativeAvg,
                            $examGrade,
                            $projectGrade,
                            $gradingScheme,
                        );

                        $trimesterTotals[] = $total;
                    }
                }

                $subjectResults[$subj['id']] = [
                    'name' => $subj['name'],
                    'trimesters' => $trimesterTotals,
                    'isQual' => $subj['isQual'] ?? false,
                ];
            }

            $studentsData[] = [
                'name' => $student->user->full_name ?? trim(($student->user->lastname ?? '').' '.($student->user->name ?? '')),
                'student_code' => $student->student_code,
                'subjects' => $subjectResults,
            ];
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);

        $gradeData = $tutorSchedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $filename = $this->filename(self::TUTOR_ALL_TRI, $ctx);

        $viewData = [
            'school' => $school,
            'subjects' => $subjects,
            'periodsToShow' => $periodsToShow,
            'studentsData' => $studentsData,
            'trimesterName' => $selectedPeriod->trimester_name,
            'gradeName' => $gradeName,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'gradingScheme' => $gradingScheme,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.tutor-all-students-trimester', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function tutorAllFormativePartial(array $ctx): array
    {
        $teacherId = (int) $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();
        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã‚Â³ asignaciÃƒÆ’Ã‚Â³n de tutorÃƒÆ’Ã‚Â­a.'));

        $gradeId = (int) $tutorSchedule->grade_id;
        $period = AcademicPeriod::query()->whereKey($ctx['trimester_id'])->firstOrFail();
        abort_if($period->is_supletorio, 404, __('Trimestre no encontrado.'));

        $partialNumber = (int) $ctx['partial_number'];
        abort_if(
            ! $this->gradebook2026Policy->allowsFormativePartial($gradeId, $partialNumber),
            404,
            __('El parcial seleccionado no admite reporte formativo para este nivel.'),
        );

        $studentIds = StudentEnrollment::active()
            ->where('year_id', $yearId)
            ->where('grade_id', $gradeId)
            ->pluck('student_id')
            ->unique()
            ->values();

        $students = Student::whereIn('id', $studentIds)
            ->with('user')
            ->orderByRaw("COALESCE(NULLIF((SELECT u.lastname FROM users u WHERE u.id = students.user_id), ''), 'zzz')")
            ->get();
        $studentIdList = $studentIds->map(fn (int|string $id): int => (int) $id)->all();

        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $subjectsById = Subject::whereIn('id', $subjectIds)->get()->keyBy('id');
        $numericSubjects = [];
        $qualitativeSubjects = [];
        foreach ($subjectIds as $subjectId) {
            $subject = $subjectsById->get($subjectId);
            if (! $subject) {
                continue;
            }

            $qualitativeType = $this->qualitativeTypeForSubjectName($subject->subject_name);
            if ($qualitativeType) {
                $qualitativeSubjects[] = [
                    'id' => (int) $subject->id,
                    'name' => $subject->subject_name,
                    'type' => $qualitativeType,
                ];
            } else {
                $numericSubjects[] = $subject;
            }
        }

        $numericSubjectIds = array_map(fn (Subject $subject): int => (int) $subject->id, $numericSubjects);
        $loaded = $numericSubjectIds !== []
            ? $this->reportComputer->loadClassData($yearId, $gradeId, $numericSubjectIds, [(int) $period->id], $studentIdList)
            : null;

        $subjectsData = [];
        foreach ($numericSubjects as $subject) {
            $blocks = ($loaded?->blocks->get($subject->id.'|'.$period->id) ?? collect())
                ->where('numero_parcial', $partialNumber)
                ->values();
            $averages = $this->reportComputer->formativeByStudent($blocks, $studentIdList);
            $equivalents = [];
            foreach ($averages as $studentId => $average) {
                $equivalents[$studentId] = $average !== null
                    ? $this->gradebook2026Policy->quantitativeEquivalent((float) $average)
                    : null;
            }

            $subjectsData[] = [
                'name' => $subject->subject_name,
                'averages' => $averages,
                'equivalents' => $equivalents,
            ];
        }

        $qualitativeByStudent = [];
        $behaviorByStudent = [];
        $qualitativeService = app(QualitativeGradeService::class);
        foreach ($qualitativeSubjects as $qualitativeSubject) {
            $indicators = array_values(array_map(
                fn (array $indicator): array => ['id' => (int) $indicator['id'], 'name' => (string) ($indicator['name'] ?? '')],
                $qualitativeService->loadIndicators($qualitativeSubject['type'], $gradeId),
            ));
            $grades = $studentIdList !== [] && $indicators !== []
                ? $qualitativeService->loadGrades(
                    $qualitativeSubject['type'],
                    $yearId,
                    $qualitativeSubject['id'],
                    $gradeId,
                    (int) $period->id,
                    $studentIdList,
                    $indicators,
                )
                : [];

            foreach ($studentIdList as $studentId) {
                $values = array_map(
                    fn (array $indicator): mixed => $grades[$studentId.'_'.$indicator['id']] ?? null,
                    $indicators,
                );
                $averageLetter = $qualitativeService->calculateAverageFromValues($qualitativeSubject['type'], $values);
                $qualitativeByStudent[$studentId][] = [
                    'name' => $qualitativeSubject['name'],
                    'averageLetter' => $averageLetter,
                    'averageNumeric' => $qualitativeSubject['type'] === 'reading_promotion'
                        ? $qualitativeService->readingAverage($values)
                        : null,
                ];

                if ($qualitativeSubject['type'] === 'classroom_support') {
                    $behaviorByStudent[$studentId][] = [
                        'name' => $qualitativeSubject['name'],
                        'averageLetter' => $averageLetter,
                        'indicators' => array_map(
                            fn (array $indicator, int $index): array => [
                                'name' => $indicator['name'],
                                'value' => $values[$index] ?? null,
                                'label' => $values[$index] !== null
                                    ? QualitativeGradeService::QUALITATIVE_LABELS[$values[$index]] ?? $values[$index]
                                    : null,
                            ],
                            $indicators,
                            array_keys($indicators),
                        ),
                    ];
                }
            }
        }

        $recommendationsByStudent = [];
        foreach ($subjectsData as $subjectData) {
            foreach ($subjectData['averages'] as $studentId => $average) {
                if ($average !== null && $average < 7.0) {
                    $recommendationsByStudent[$studentId][] = $subjectData['name'];
                }
            }
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradeData = $tutorSchedule->grade;
        $gradeName = trim(($gradeData->grade_name ?? '').' '.($gradeData->section ?? ''));
        $filename = $this->filename(self::TUTOR_FORMATIVE_PARTIAL_ALL, $ctx);

        $viewData = [
            'school' => $school,
            'students' => $students,
            'subjectsData' => $subjectsData,
            'qualitativeByStudent' => $qualitativeByStudent,
            'behaviorByStudent' => $behaviorByStudent,
            'recommendationsByStudent' => $recommendationsByStudent,
            'partialNumber' => $partialNumber,
            'trimesterName' => $period->trimester_name,
            'levelName' => $gradeData->nivel->nivel_name ?? '',
            'gradeName' => $gradeName,
            'shiftName' => data_get($gradeData, 'nivel.shift.shift_name', ''),
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.tutor-all-students-formative-partial', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function studentTri(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $gradeId = $tutorSchedule->grade_id;

        $student = Student::where('id', $ctx['student_id'])
            ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->with('user')
            ->first();

        abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));

        $period = AcademicPeriod::find($ctx['trimester_id']);
        abort_if(! $period || $period->is_supletorio, 404, __('Trimestre no encontrado.'));

        $studentId = $ctx['student_id'];
        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();
        $formativePct = ($gradingScheme->formative_percentage ?? 70) / 100;
        $examPct = ($gradingScheme->exam_percentage ?? 20) / 100;
        $projectPct = ($gradingScheme->project_percentage ?? 10) / 100;
        $sumativePct = $examPct + $projectPct;

        $subjectsData = [];
        $qualSubjectsData = [];

        $subjectsById = Subject::whereIn('id', $subjectIds)->get()->keyBy('id');
        $numericSubjectIds = [];

        foreach ($subjectsById as $subjectId => $subject) {
            $qualType = $this->qualitativeTypeForSubjectName($subject->subject_name);

            if ($qualType !== null) {
                $qualSubjectsData[] = $this->buildQualitativeData($qualType, $subject, $gradeId, $studentId, $yearId, collect([$period]));

                continue;
            }

            $numericSubjectIds[] = $subjectId;
        }

        $loaded = $this->reportComputer->loadClassData($yearId, $gradeId, $numericSubjectIds ?: [0], [$period->id], [$studentId]);

        foreach ($numericSubjectIds as $subjectId) {
            $subject = $subjectsById[$subjectId];
            $cell = $subjectId.'|'.$period->id;

            $formative = $this->reportComputer->formativeByStudent(
                $loaded->blocks->get($cell) ?? collect(),
                [$studentId],
            )[$studentId];

            $exam = $loaded->exams->get($cell)?->get($studentId);
            $project = $loaded->projects->get($cell)?->get($studentId);

            $formativeWeighted = $formative !== null ? round($formative * $formativePct, 2) : null;

            $sumativeRaw = 0;
            $hasSumative = false;
            if ($exam?->grade !== null) {
                $sumativeRaw += $exam->grade * $examPct;
                $hasSumative = true;
            }
            if ($project?->grade !== null) {
                $sumativeRaw += $project->grade * $projectPct;
                $hasSumative = true;
            }
            $sumativeWeighted = $hasSumative ? round($sumativeRaw, 2) : null;

            $nota = null;
            if ($formativeWeighted !== null && $sumativeWeighted !== null) {
                $nota = round($formativeWeighted + $sumativeWeighted, 2);
            } elseif ($formativeWeighted !== null) {
                $nota = $formativeWeighted;
            }

            $subjectsData[] = [
                'name' => $subject->subject_name,
                'formative' => $formative,
                'formativeWeighted' => $formativeWeighted,
                'sumativeWeighted' => $sumativeWeighted,
                'nota' => $nota,
            ];
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradeData = $tutorSchedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $filename = $this->filename(self::STUDENT_TRI, $ctx);

        $viewData = [
            'school' => $school,
            'student' => $student,
            'subjectsData' => $subjectsData,
            'qualSubjectsData' => $qualSubjectsData,
            'trimesterName' => $period->trimester_name,
            'trimesterId' => $period->id,
            'gradeName' => $gradeName,
            'gradeId' => $gradeId,
            'yearId' => $yearId,
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'levelName' => $gradeData->nivel->nivel_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'gradingScheme' => $gradingScheme,
            'formativePct' => $gradingScheme->formative_percentage ?? 70,
            'sumativePct' => round($sumativePct * 100),
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'binary' => $this->renderPdf('pdf.student-trimester-report', $viewData, 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function studentAnnual(array $ctx): array
    {
        $payload = $this->studentAnnualViewData($ctx);

        return [
            'binary' => $this->renderPdf('pdf.student-annual-report', $payload['viewData'], 'a4', 'portrait'),
            'filename' => $payload['filename'],
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{binary: string, filename: string}
     */
    public function tutorAllAnnual(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();
        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);
        abort_if(! $tutorSchedule, 404, __('No se encontró asignación de tutoría.'));

        $studentIds = StudentEnrollment::active()
            ->where('year_id', $yearId)
            ->where('grade_id', $tutorSchedule->grade_id)
            ->pluck('student_id');

        $students = Student::whereIn('id', $studentIds)
            ->with('user')
            ->orderByRaw("COALESCE(NULLIF((SELECT u2.lastname FROM users u2 WHERE u2.id = students.user_id), ''), 'zzz')")
            ->get();

        $studentsReports = [];
        foreach ($students as $student) {
            $payload = $this->studentAnnualViewData($ctx + ['student_id' => $student->id]);
            $studentsReports[] = $payload['viewData'];
        }

        $gradeData = $tutorSchedule->grade;
        $gradeName = trim(($gradeData->grade_name ?? '').' '.($gradeData->section ?? ''));
        $filename = $this->filename(self::TUTOR_ALL_ANNUAL, $ctx);

        return [
            'binary' => $this->renderPdf('pdf.tutor-all-students-annual', [
                'school' => $this->schoolConfig->getActiveSchool(),
                'studentsReports' => $studentsReports,
                'gradeName' => $gradeName,
                'yearName' => ScolarYear::find($yearId)->year_name ?? '',
                'teacherName' => $ctx['teacher_name'] ?? '',
                'generatedAt' => now()->format('d/m/Y H:i'),
            ], 'a4', 'portrait'),
            'filename' => $filename,
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{viewData: array<string, mixed>, filename: string}
     */
    private function studentAnnualViewData(array $ctx): array
    {
        $teacherId = $ctx['teacher_id'];
        $yearId = $this->years->getActiveYearId();

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $gradeId = $tutorSchedule->grade_id;

        $student = Student::where('id', $ctx['student_id'])
            ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $gradeId)->where('year_id', $yearId))
            ->with('user')
            ->first();

        abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));

        $studentId = $ctx['student_id'];
        $subjectIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->distinct()
            ->orderBy('subject_id')
            ->pluck('subject_id');

        $periods = AcademicPeriod::where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', false)
            ->orderBy('id')
            ->get();

        $supletorioPeriod = AcademicPeriod::where('year_id', $yearId)
            ->where('status', 1)
            ->where('is_supletorio', true)
            ->first();

        $gradingScheme = GradingScheme::where('year_id', $yearId)->where('status', 1)->first();

        $subjectsById = Subject::whereIn('id', $subjectIds->all())->get()->keyBy('id');

        $periodIds = $periods->pluck('id')->all();
        $numericSubjectIds = [];
        $qualSubjectEntries = [];

        foreach ($subjectIds as $subjectId) {
            $subject = $subjectsById->get($subjectId);
            if (! $subject) {
                continue;
            }

            $qualType = $this->qualitativeTypeForSubjectName($subject->subject_name);

            if ($qualType) {
                $qualSubjectEntries[] = ['type' => $qualType, 'subject' => $subject];
            } else {
                $numericSubjectIds[] = $subjectId;
            }
        }

        $loaded = $numericSubjectIds !== []
            ? $this->reportComputer->loadClassData($yearId, $gradeId, $numericSubjectIds, $periodIds, [$studentId])
            : null;

        $allSupExams = $supletorioPeriod
            ? SupplementaryExam::where('year_id', $yearId)
                ->where('grade_id', $gradeId)
                ->where('student_id', $studentId)
                ->whereIn('subject_id', $numericSubjectIds)
                ->get()
                ->keyBy('subject_id')
            : collect();

        $allClassScheduleIds = ClassSchedule::where('grade_id', $gradeId)
            ->where('year_id', $yearId)
            ->whereIn('trimester_id', $periodIds)
            ->pluck('id');

        $allAttendances = Attendance::where('student_id', $studentId)
            ->where('year_id', $yearId)
            ->whereIn('class_schedule_id', $allClassScheduleIds)
            ->get();

        $scheduleIdToPeriod = ClassSchedule::whereIn('id', $allClassScheduleIds)
            ->get()
            ->mapWithKeys(fn ($cs) => [(int) $cs->id => (int) $cs->trimester_id]);

        $subjectsData = [];
        $qualSubjectsData = [];

        foreach ($qualSubjectEntries as $entry) {
            $qualSubjectsData[] = $this->buildQualitativeData($entry['type'], $entry['subject'], $gradeId, $studentId, $yearId, $periods);
        }

        foreach ($numericSubjectIds as $subjectId) {
            $subject = $subjectsById->get($subjectId);
            if (! $subject) {
                continue;
            }

            $periodGrades = [];
            foreach ($periods as $period) {
                $cell = $subjectId.'|'.$period->id;
                $blocks = $loaded?->blocks->get($cell) ?? collect();

                $blockAverages = [];
                foreach ($blocks as $block) {
                    $totalActivities = $block->activities->count();
                    if ($totalActivities === 0) {
                        continue;
                    }
                    $total = 0;
                    foreach ($block->activities as $activity) {
                        $grade = $activity->grades->first();
                        if ($grade && $grade->grade !== null) {
                            $total += $grade->grade;
                        }
                    }
                    $blockAverages[] = floor($total / $totalActivities * 100) / 100;
                }
                $formativeAvg = count($blockAverages) > 0
                    ? floor(array_sum($blockAverages) / count($blockAverages) * 100) / 100
                    : null;

                $exam = $loaded?->exams->get($cell)?->get($studentId);
                $project = $loaded?->projects->get($cell)?->get($studentId);
                $examGrade = $exam?->grade !== null ? (float) $exam->grade : null;
                $projectGrade = $project?->grade !== null ? (float) $project->grade : null;

                $periodGrades[] = [
                    'formative' => $formativeAvg,
                    'exam' => $examGrade,
                    'project' => $projectGrade,
                    'total' => $this->gradebook2026Policy->trimesterAverage(
                        $formativeAvg,
                        $examGrade,
                        $projectGrade,
                        $gradingScheme,
                    ),
                ];
            }

            $supTotal = $allSupExams->get($subjectId)?->grade;

            $annualTotal = null;
            $validTotals = array_column(array_filter(
                array_slice($periodGrades, 0, 3),
                fn (array $pg): bool => $pg['total'] !== null,
            ), 'total');
            if ($periods->count() >= 3 && count($validTotals) === 3) {
                $annualTotal = $this->gradebook2026Policy->annualAverage(
                    (float) $validTotals[0],
                    (float) $validTotals[1],
                    (float) $validTotals[2],
                );
            }

            $eligibleForSupplementary = $this->gradebook2026Policy->isSupplementaryEligible($annualTotal);
            $passedSupplementary = $eligibleForSupplementary && $supTotal !== null && $supTotal >= 7;
            $finalTotal = $this->gradebook2026Policy->annualFinalGrade($annualTotal, $supTotal);
            $subjectStatus = match (true) {
                $annualTotal === null => 'Sin datos',
                $annualTotal >= 7 => 'Aprobado',
                $passedSupplementary => 'Aprobado por supletorio',
                $eligibleForSupplementary && $supTotal === null => 'Supletorio pendiente',
                $eligibleForSupplementary => 'No alcanza 7,00 en supletorio',
                default => 'Requiere revisión de promoción',
            };

            $subjectsData[] = [
                'name' => $subject->subject_name,
                'periods' => $periodGrades,
                'supletorio' => $supTotal,
                'annual' => $annualTotal,
                'final' => $finalTotal,
                'equivalent' => $finalTotal !== null
                    ? $this->gradebook2026Policy->quantitativeEquivalent((float) $finalTotal)
                    : null,
                'status' => $subjectStatus,
            ];
        }

        $hasThreeTrimesters = $periods->count() >= 3;
        $hasSubjects = $subjectsData !== [];
        $hasCompleteSubjectGrades = $hasSubjects && collect($subjectsData)->every(
            fn (array $subjectData): bool => $subjectData['final'] !== null,
        );
        $allSubjectsPassed = $hasCompleteSubjectGrades && collect($subjectsData)->every(
            fn (array $subjectData): bool => $subjectData['final'] >= 7,
        );
        $hasPendingSupplementary = collect($subjectsData)->contains(
            fn (array $subjectData): bool => $subjectData['status'] === 'Supletorio pendiente',
        );
        $promotionStatus = match (true) {
            ! $hasThreeTrimesters => 'Año lectivo en curso',
            ! $hasCompleteSubjectGrades => 'Pendiente de registro',
            $allSubjectsPassed => 'PROMOVIDO',
            $hasPendingSupplementary => 'Pendiente de supletorio',
            default => 'Requiere validación institucional',
        };
        $recommendations = collect($subjectsData)
            ->filter(fn (array $subjectData): bool => $subjectData['final'] !== null && $subjectData['final'] < 7)
            ->pluck('name')
            ->values()
            ->all();

        $periodAverages = [];
        for ($periodIndex = 0; $periodIndex < 3; $periodIndex++) {
            $periodTotals = collect($subjectsData)
                ->map(fn (array $subjectData): ?float => $subjectData['periods'][$periodIndex]['total'] ?? null)
                ->filter(fn (?float $total): bool => $total !== null)
                ->all();

            $periodAverages[] = count($periodTotals) > 0
                ? $this->gradebook2026Policy->truncate(array_sum($periodTotals) / count($periodTotals))
                : null;
        }

        $finalTotals = array_column(array_filter(
            $subjectsData,
            fn (array $subjectData): bool => $subjectData['final'] !== null,
        ), 'final');
        $annualAverage = $hasCompleteSubjectGrades && ! $hasPendingSupplementary && $finalTotals !== []
            ? $this->gradebook2026Policy->truncate(array_sum($finalTotals) / count($finalTotals))
            : null;
        $annualSummary = [
            'periodAverages' => $periodAverages,
            'annualAverage' => $annualAverage,
        ];

        $attendanceSummary = [
            'justified' => 0,
            'unjustified' => 0,
            'total' => 0,
        ];

        foreach ($allAttendances as $att) {
            $periodId = $scheduleIdToPeriod->get((int) $att->class_schedule_id);
            if ($periodId === null) {
                continue;
            }
            $status = $att->status;
            if ($status === 'J') {
                $attendanceSummary['justified']++;
            } elseif ($status === 'I' || $status === 'AI' || $status === 'AA') {
                $attendanceSummary['unjustified']++;
            }
            $attendanceSummary['total']++;
        }

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);
        $gradeData = $tutorSchedule->grade;
        $gradeName = ($gradeData->grade_name ?? '').' '.($gradeData->section ?? '');

        $filename = $this->filename(self::STUDENT_ANNUAL, $ctx);

        $behavioralConsolidation = app(BehavioralEvaluationService::class)
            ->consolidateForStudent($studentId, $yearId);

        $viewData = [
            'school' => $school,
            'student' => $student,
            'subjectsData' => $subjectsData,
            'qualSubjectsData' => $qualSubjectsData,
            'behavioralConsolidation' => $behavioralConsolidation,
            'periods' => $periods,
            'attendanceSummary' => $attendanceSummary,
            'annualSummary' => $annualSummary,
            'promotionStatus' => $promotionStatus,
            'recommendations' => $recommendations,
            'gradeName' => $gradeName,
            'levelName' => $gradeData->nivel->nivel_name ?? '',
            'gradeId' => $gradeId,
            'yearId' => $yearId,
            'shiftName' => $gradeData->nivel->shift->shift_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'gradingScheme' => $gradingScheme,
            'formativePercentage' => $gradingScheme->formative_percentage ?? 70,
            'summativePercentage' => ($gradingScheme->exam_percentage ?? 20) + ($gradingScheme->project_percentage ?? 10),
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];

        return [
            'viewData' => $viewData,
            'filename' => $filename,
        ];
    }

    /**
     * BÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Âºsquedas baratas compartidas para validaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n y nombres de archivo.
     *
     * @param  array<string, mixed>  $ctx
     * @return array{year_id: int, tutorSchedule: object, student: object|null, period: object|null, gradeName: string}
     */
    protected function tutorResolved(array $ctx): array
    {
        $yearId = $this->years->getActiveYearId();
        $teacherId = $ctx['teacher_id'];

        $tutorSchedule = $this->tutorSchedule($teacherId, $yearId);

        abort_if(! $tutorSchedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ asignaciÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³n de tutorÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â­a.'));

        $student = null;
        if (isset($ctx['student_id'])) {
            $student = Student::where('id', $ctx['student_id'])
                ->whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $tutorSchedule->grade_id)->where('year_id', $yearId))
                ->with('user')
                ->first();

            abort_if(! $student, 404, __('Estudiante no encontrado en el grado del tutor.'));
        }

        $period = null;
        if (isset($ctx['trimester_id'])) {
            $period = AcademicPeriod::find($ctx['trimester_id']);
            abort_if(! $period || $period->is_supletorio, 404, __('Trimestre no encontrado.'));
        }

        return [
            'year_id' => $yearId,
            'tutorSchedule' => $tutorSchedule,
            'student' => $student,
            'period' => $period,
            'gradeName' => trim(($tutorSchedule->grade->grade_name ?? '').' '.($tutorSchedule->grade->section ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $ctx
     * @return array{year_id: int, subjectName: string, gradeName: string, period: object|null}
     */
    protected function subjectResolved(array $ctx): array
    {
        $yearId = $this->years->getActiveYearId();

        $schedule = ClassSchedule::where('teacher_id', $ctx['teacher_id'])
            ->where('subject_id', $ctx['subject_id'])
            ->where('grade_id', $ctx['grade_id'])
            ->where('year_id', $yearId)
            ->with('grade', 'subject')
            ->first();

        abort_if(! $schedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el horario.'));

        $period = isset($ctx['trimester_id']) ? AcademicPeriod::find($ctx['trimester_id']) : null;
        abort_if($period && $period->is_supletorio, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el trimestre.'));

        return [
            'year_id' => $yearId,
            'subjectName' => $schedule->subject->subject_name ?? '',
            'gradeName' => trim(($schedule->grade->grade_name ?? '').' '.($schedule->grade->section ?? '')),
            'period' => $period,
        ];
    }

    protected function tutorSchedule(int $teacherId, int $yearId): ?ClassSchedule
    {
        return ClassSchedule::where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->whereHas('subject', fn ($q) => $q->where('subject_name', 'like', '%Acompa%amiento integral en el aula%'))
            ->with('grade.nivel.shift')
            ->first();
    }

    /**
     * Contexto base para los reportes por asignatura (formative/summative/
     * qualitative): datos de cabecera mÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¡s la lista de estudiantes del grado.
     *
     * @param  array<string, mixed>  $ctx
     * @return array<string, mixed>
     */
    protected function buildContext(array $ctx): array
    {
        $yearId = $this->years->getActiveYearId();
        $teacherId = $ctx['teacher_id'];

        $schedule = ClassSchedule::where('teacher_id', $teacherId)
            ->where('subject_id', $ctx['subject_id'])
            ->where('grade_id', $ctx['grade_id'])
            ->where('year_id', $yearId)
            ->with('grade.nivel.shift', 'subject')
            ->first();

        abort_if(! $schedule, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el horario.'));

        $period = AcademicPeriod::find($ctx['trimester_id'] ?? 0);
        abort_if(! $period || $period->is_supletorio, 404, __('No se encontrÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â³ el trimestre.'));

        $studentQuery = Student::whereHas('enrollments', fn ($q) => $q->active()->where('grade_id', $ctx['grade_id'])->where('year_id', $yearId))
            ->with('user')
            ->orderBy(User::select('lastname')->whereColumn('users.id', 'students.user_id'))
            ->orderBy(User::select('name')->whereColumn('users.id', 'students.user_id'));

        if (! empty($ctx['student_id'])) {
            $studentQuery->where('id', $ctx['student_id']);
        }

        $students = $studentQuery->get();

        $school = $this->schoolConfig->getActiveSchool();
        $year = ScolarYear::find($yearId);

        $gradingScheme = GradingScheme::where('year_id', $yearId)
            ->where('status', 1)
            ->first();

        $inspector = User::whereHas('roles', fn ($q) => $q->where('name', 'INSPECTOR'))->first();

        $gradeData = $schedule->grade;

        return [
            'school' => $school,
            'year_id' => $yearId,
            'subject_id' => $ctx['subject_id'],
            'grade_id' => $ctx['grade_id'],
            'trimester_id' => $ctx['trimester_id'],
            'teacher_id' => $teacherId,
            'subjectName' => $schedule->subject->subject_name ?? '',
            'gradeName' => ($gradeData->grade_name ?? '').' '.($gradeData->section ?? ''),
            'shiftName' => $gradeData->nivel?->shift?->shift_name ?? '',
            'trimesterName' => $period->trimester_name ?? '',
            'yearName' => $year->year_name ?? '',
            'teacherName' => $ctx['teacher_name'] ?? '',
            'inspectorName' => $inspector?->fullname ?? '',
            'gradingScheme' => $gradingScheme,
            'students' => $students,
            'generatedAt' => now()->format('d/m/Y H:i'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildQualitativeData(string $type, Subject $subject, int $gradeId, int $studentId, int $yearId, $periods): array
    {
        $eje = $type === 'career_guidance' ? $this->getEjeForGrade($gradeId) : null;

        $indicators = match ($type) {
            'career_guidance' => CareerGuidanceIndicator::where(fn ($q) => $q->where('grade_id', $gradeId)->orWhereNull('grade_id'))
                ->when($eje, fn ($q) => $q->where('eje', $eje))
                ->orderBy('order')
                ->get(),
            'classroom_support' => IntegralClassroomSupportIndicator::orderBy('order')->get(),
            default => ReadingPromotionIndicator::orderBy('order')->get(),
        };

        $sfoMap = ['S' => 4, 'F' => 3, 'O' => 2, 'N' => 1];
        $qualitative = app(QualitativeGradeService::class);

        $periodGrades = [];

        foreach ($periods as $period) {
            if ($type === 'career_guidance') {
                $grades = CareerGuidance::where('subject_id', $subject->id)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $period->id)
                    ->where('year_id', $yearId)
                    ->where('student_id', $studentId)
                    ->get()
                    ->keyBy('indicator_id');
            } elseif ($type === 'classroom_support') {
                $grades = IntegralClassroomSupport::where('subject_id', $subject->id)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $period->id)
                    ->where('year_id', $yearId)
                    ->where('student_id', $studentId)
                    ->get()
                    ->keyBy('skill_id');
            } else {
                $grades = ReadingPromotion::where('subject_id', $subject->id)
                    ->where('grade_id', $gradeId)
                    ->where('trimester_id', $period->id)
                    ->where('year_id', $yearId)
                    ->where('student_id', $studentId)
                    ->get()
                    ->keyBy('indicator_id');
            }

            $totalScore = 0;
            $freqs = ['S' => 0, 'F' => 0, 'O' => 0, 'N' => 0];
            $values = [];

            foreach ($indicators as $indicator) {
                $gradeVal = $grades->get($indicator->id)?->value;
                $values[] = $gradeVal;

                if ($type === 'reading_promotion') {
                    if ($gradeVal !== null) {
                        $totalScore += (int) $gradeVal;
                    }
                } elseif ($gradeVal && isset($sfoMap[$gradeVal])) {
                    $totalScore += $sfoMap[$gradeVal];
                    $freqs[$gradeVal]++;
                }
            }

            $letter = $qualitative->calculateAverageFromValues($type, $values) ?? '-';
            $obsKey = null;

            if ($type !== 'reading_promotion') {
                arsort($freqs);
                $obsKey = array_key_first(array_filter($freqs, fn ($v) => $v > 0));
            }

            $periodGrades[] = [
                'letter' => $letter,
                'obs' => $obsKey,
                'score' => $totalScore,
                'values' => $values,
            ];
        }

        $annualLetter = count($periodGrades) >= 3
            ? $qualitative->calculateAverageFromPeriods($type, array_column(array_slice($periodGrades, 0, 3), 'values'))
            : null;

        return [
            'name' => $subject->subject_name,
            'type' => $type,
            'periods' => $periodGrades,
            'annualLetter' => $annualLetter ?? '-',
        ];
    }

    protected function qualitativeTypeForSubjectName(string $name): ?string
    {
        $normalized = strtolower(Str::ascii($name));

        return match (true) {
            str_contains($normalized, 'orientacion vocacional') || str_contains($normalized, 'ovp') => 'career_guidance',
            str_contains($normalized, 'acompanamiento integral') || str_contains($normalized, 'aiac') || str_contains($normalized, 'civica') => 'classroom_support',
            str_contains($normalized, 'animacion a la lectura') => 'reading_promotion',
            default => null,
        };
    }

    protected function getEjeForGrade(?int $gradeId): ?string
    {
        if (! $gradeId) {
            return null;
        }

        $grade = Grade::find($gradeId);
        if (! $grade) {
            return null;
        }

        $name = strtolower($grade->grade_name);

        if (str_contains($name, '8')) {
            return 'Autoconocimiento';
        }
        if (str_contains($name, '9')) {
            return 'Informacion';
        }
        if (str_contains($name, '10')) {
            return 'Toma de decisiones';
        }

        return null;
    }

    /**
     * Render con las mismas opciones de pÃƒÆ’Ã†â€™Ãƒâ€šÃ‚Â¡gina que el controlador previo.
     */
    protected function renderPdf(string $view, array $data, string $paper, string $orientation): string
    {
        $pdf = Pdf::loadView($view, $data);
        $pdf->setPaper($paper, $orientation);
        $pdf->setOption('isRemoteEnabled', true);
        $pdf->setOption('isHtml5ParserEnabled', true);
        $pdf->setOption('defaultFont', 'sans-serif');
        $pdf->setOption('marginTop', '2.5mm');
        $pdf->setOption('marginBottom', '2.5mm');
        $pdf->setOption('marginLeft', '3mm');
        $pdf->setOption('marginRight', '3mm');

        return $pdf->output();
    }
}
