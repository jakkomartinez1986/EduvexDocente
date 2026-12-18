<?php

declare(strict_types=1);

use App\Models\Academic\GradeBook\Summaries\Subjects\Activity;
use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentExam;
use App\Models\Academic\GradeBook\Summaries\Subjects\StudentProject;
use App\Models\Academic\GradeBook\Summaries\Supplementary\ExamRecovery;
use App\Models\Academic\GradeBook\Summaries\Supplementary\SupplementaryExam;
use App\Models\Academic\GradeBook\Cualitatives\CareerGuidance\CareerGuidance;
use App\Models\Academic\GradeBook\Cualitatives\CareerGuidance\CareerGuidanceIndicator;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupport;
use App\Models\Academic\GradeBook\Cualitatives\ClassroomSupport\IntegralClassroomSupportIndicator;
use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotion;
use App\Models\Academic\GradeBook\Cualitatives\ReadingPromotion\ReadingPromotionIndicator;
use App\Models\Identity\Users\Student;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\YearSettings\GradingScheme;
use App\Models\StudentManagement\Academics\HomeworkPending;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Jobs\RecalculateCourseAverages;
use App\Services\Academic\PdfReportCache;
use App\Services\Academic\Gradebook2026PolicyService;
use App\Services\AcademicYearService;
use App\Services\TeacherManagement\GradebookCache;
use App\Services\Incidents\ReinforcementAlertService;
use Flux\Flux;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\WithPagination;

new #[Title('Libro de Calificaciones')] class extends Component {
    use WithPagination;

    const SUPLETORIO_MODE = -1;

    public ?int $yearId = null;
    public ?int $selectedSubjectId = null;
    public ?int $selectedGradeId = null;
    public mixed $selectedTrimesterId = null;
    public array $schedules = [];
    public array $subjects = [];
    public array $grades = [];
    public array $trimesters = [];
    public ?GradingScheme $gradingScheme = null;
    public $assessmentBlocks;
    public array $exams = [];
    public array $projects = [];
    public array $examRecoveries = [];
    public mixed $activeBlockId = null;
    public string $activeTab = '';
    public array $supletorios = [];

    public bool $showBlockModal = false;
    public ?int $editingBlockId = null;
    public array $blockForm = ['name' => '', 'description' => '', 'internal_percentage' => null, 'order' => 0, 'numero_parcial' => 1];

    public bool $showActivityModal = false;
    public ?int $activityBlockId = null;
    public ?int $editingActivityId = null;
    public array $activityForm = ['name' => '', 'topic' => '', 'description' => '', 'date' => null, 'max_score' => 10];

    public bool $showInlineForm = false;

    public array $qualitativeIndicators = [];
    public array $qualitativeGrades = [];
    public string $qualitativeType = '';
    public array $savedGradeKeys = [];
    public array $invalidGradeKeys = [];
    public bool $showReinforcementAlertModal = false;
    public array $reinforcementCandidates = [];
    public array $reinforcementSelected = [];
    public array $reinforcementForm = ['reinforcement_type' => 'Refuerzo académico', 'description' => '', 'threshold' => 7.0];
    public array $trimesterAggregates = [];
    protected bool $trimesterAggregatesLoaded = false;

    /** @var array<int, \App\Models\Setting\YearSettings\AcademicPeriod|null> Caché de períodos para evitar N+1 en isGradingOpen/isSumativaAvailable */
    protected array $periodMap = [];

    public function mount(): void
    {
        $this->yearId = app(AcademicYearService::class)->getActiveYearId();
        $this->loadTeacherData();
    }

    protected function loadTeacherData(): void
    {
        $teacherId = auth()->user()->teacher?->id;

        $this->schedules = ClassSchedule::where('teacher_id', $teacherId)
            ->where('year_id', $this->yearId)
            ->with('grade.nivel.shift', 'subject')
            ->get()
            ->toArray();

        $this->subjects = collect($this->schedules)->pluck('subject')->unique('id')->values()->all();
        $this->grades = collect($this->schedules)->pluck('grade')->unique('id')->values()->all();

        $currentYear = app(AcademicYearService::class)->getActiveYear();
        if ($currentYear) {
            $this->trimesters = $currentYear->academicPeriods()
                ->where('status', 1)->where('is_supletorio', false)
                ->orderBy('id')->get()->toArray();

            $this->gradingScheme = GradingScheme::where('year_id', $currentYear->id)
                ->where('status', 1)->first();
        }

        if (count($this->trimesters) > 0 && !$this->selectedTrimesterId) {
            $this->selectedTrimesterId = $this->trimesters[0]['id'];
        }
        if (!$this->selectedSubjectId && count($this->subjects) > 0) {
            $this->selectedSubjectId = $this->subjects[0]['id'];
            $this->loadGrades();
        }
        if (!$this->selectedGradeId && count($this->grades) > 0) {
            $this->selectedGradeId = $this->grades[0]['id'];
        }
        if ($this->selectedSubjectId && $this->selectedGradeId) {
            $this->loadData();
        } else {
            $this->assessmentBlocks = collect();
            $this->exams = [];
            $this->projects = [];
            $this->examRecoveries = [];
            $this->supletorios = [];
            $this->qualitativeGrades = [];
            $this->qualitativeIndicators = [];
            $this->savedGradeKeys = [];
        $this->invalidGradeKeys = [];
        $this->invalidGradeKeys = [];
        }
    }

    public function updatedSelectedSubjectId(): void
    {
        $this->selectedSubjectId = $this->selectedSubjectId ? (int) $this->selectedSubjectId : null;
        $this->selectedGradeId = null;
        $this->showBlockModal = false;
        $this->showActivityModal = false;
        $this->activeBlockId = null;
        $this->activeTab = '';
        $this->loadGrades();
        if (count($this->grades) === 1) {
            $this->selectedGradeId = (int) $this->grades[0]['id'];
        }
        $this->loadData();
    }

    protected function loadGrades(): void
    {
        $query = ClassSchedule::where('teacher_id', auth()->user()->teacher?->id)
            ->where('year_id', $this->yearId);
        if ($this->selectedSubjectId) {
            $query->where('subject_id', $this->selectedSubjectId);
        }
        $this->grades = $query->with('grade')->get()->pluck('grade')->unique('id')->values()->all();
    }

    public function updatedSelectedGradeId(): void
    {
        $this->selectedGradeId = $this->selectedGradeId ? (int) $this->selectedGradeId : null;

        if (! $this->selectedGradeId && count($this->grades) === 1) {
            $this->selectedGradeId = (int) $this->grades[0]['id'];
        }

        $this->showBlockModal = false;
        $this->showActivityModal = false;
        $this->activeBlockId = null;
        $this->activeTab = '';
        $this->loadData();
    }

    public function updatedSelectedTrimesterId(): void
    {
        $this->selectedTrimesterId = is_numeric($this->selectedTrimesterId)
            ? (int) $this->selectedTrimesterId
            : $this->selectedTrimesterId;
        $this->activeBlockId = $this->selectedTrimesterId == self::SUPLETORIO_MODE ? '_supletorios' : null;
        $this->activeTab = $this->selectedTrimesterId == self::SUPLETORIO_MODE ? 'supletorios' : '';
        $this->loadData();
    }

    public function loadData(): void
    {
        $this->trimesterAggregatesLoaded = false;
        $this->savedGradeKeys = [];

        if ($this->isQualitativeSubject()) {
            $this->assessmentBlocks = collect();
            $this->exams = [];
            $this->projects = [];
            $this->examRecoveries = [];
            $this->supletorios = [];
            $this->loadQualitativeData();
            $this->resetPage();
            return;
        }
        if ($this->selectedTrimesterId == self::SUPLETORIO_MODE) {
            $this->assessmentBlocks = collect();
            $this->exams = [];
            $this->projects = [];
            $this->examRecoveries = [];
            $this->activeBlockId = '_supletorios';
        } else {
            $this->loadAssessmentBlocks();
            $this->loadExamAndProject();
        }
        $this->loadSupletorios();
        $this->resetPage();
    }

    protected function getStudentIds(): array
    {
        if (!$this->selectedGradeId) {
            return [];
        }
        return \App\Models\Management\Enrollments\StudentEnrollment::active()
            ->where('grade_id', $this->selectedGradeId)
            ->where('year_id', $this->yearId)
            ->pluck('student_id')
            ->toArray();
    }

    protected function loadAssessmentBlocks(): void
    {
        $this->trimesterAggregatesLoaded = false;

        if (!$this->selectedSubjectId || !$this->selectedGradeId || !$this->selectedTrimesterId) {
            $this->assessmentBlocks = collect();
            return;
        }
        $studentIds = $this->getStudentIds();
        $this->assessmentBlocks = AssessmentBlock::where('year_id', $this->yearId)
            ->where('subject_id', $this->selectedSubjectId)
            ->where('grade_id', $this->selectedGradeId)
            ->where('trimester_id', $this->selectedTrimesterId)
            ->where('teacher_id', auth()->user()->teacher?->id)
            ->with(['activities.grades' => fn ($q) => $q->whereIn('student_id', $studentIds)])
            ->orderBy('order')->orderBy('created_at')->get();

        if ($this->assessmentBlocks->count() > 0) {
            $exists = $this->assessmentBlocks->firstWhere('id', $this->activeBlockId);
            if (!$exists && $this->activeBlockId !== '_supletorios') {
                $this->activeBlockId = $this->assessmentBlocks->first()->id;
            }
        } elseif ($this->activeBlockId !== '_supletorios') {
            $this->activeBlockId = null;
        }
    }

    protected function loadExamAndProject(): void
    {
        $this->trimesterAggregatesLoaded = false;

        if (!$this->selectedSubjectId || !$this->selectedGradeId || !$this->selectedTrimesterId) {
            $this->exams = [];
            $this->projects = [];
            $this->examRecoveries = [];
            return;
        }
        $studentIds = $this->getStudentIds();
        $this->exams = StudentExam::where('year_id', $this->yearId)
            ->where('subject_id', $this->selectedSubjectId)
            ->where('grade_id', $this->selectedGradeId)
            ->where('trimester_id', $this->selectedTrimesterId)
            ->whereIn('student_id', $studentIds)
            ->get()->keyBy('student_id')->toArray();

        $this->examRecoveries = ExamRecovery::where('year_id', $this->yearId)
            ->where('subject_id', $this->selectedSubjectId)
            ->where('grade_id', $this->selectedGradeId)
            ->where('trimester_id', $this->selectedTrimesterId)
            ->where('is_applied', true)
            ->whereIn('student_id', $studentIds)
            ->get()->keyBy('student_id')->toArray();

        $this->projects = StudentProject::where('year_id', $this->yearId)
            ->where('subject_id', $this->selectedSubjectId)
            ->where('grade_id', $this->selectedGradeId)
            ->where('trimester_id', $this->selectedTrimesterId)
            ->whereIn('student_id', $studentIds)
            ->get()->keyBy('student_id')->toArray();
    }

    protected function loadSupletorios(): void
    {
        $this->trimesterAggregatesLoaded = false;

        if (!$this->selectedSubjectId || !$this->selectedGradeId) {
            $this->supletorios = [];
            return;
        }
        $studentIds = $this->getStudentIds();
        $this->supletorios = SupplementaryExam::where('subject_id', $this->selectedSubjectId)
            ->where('grade_id', $this->selectedGradeId)
            ->where('year_id', $this->yearId)
            ->whereIn('student_id', $studentIds)
            ->get()->keyBy('student_id')->toArray();
    }

    public function selectBlock(mixed $blockId): void
    {
        $this->activeBlockId = $blockId;
        $this->activeTab = 'block_' . $blockId;
    }

    public function toggleInlineForm(): void
    {
        $this->showInlineForm = ! $this->showInlineForm;
        if (!$this->showInlineForm) {
            $this->resetActivityForm();
        }
    }

    public function getStudents()
    {
        if (!$this->selectedGradeId || !$this->selectedSubjectId) {
            return collect();
        }
        return Student::activeEnrollment((int) $this->selectedGradeId, (int) $this->yearId)
            ->with('user')
            ->orderBy(\App\Models\User::select('lastname')->whereColumn('users.id', 'students.user_id'))
            ->paginate(50);
    }

    public function getStudentBlockAverage($studentId, $blockId)
    {
        $block = $this->assessmentBlocks->firstWhere('id', $blockId);
        if (!$block || $block->activities->count() === 0) {
            return null;
        }
        $total = 0;
        foreach ($block->activities as $activity) {
            $grade = $activity->grades->firstWhere('student_id', $studentId);
            if ($grade && $grade->grade !== null) {
                $total += $grade->grade;
            }
        }
        return floor($total / $block->activities->count() * 100) / 100;
    }

    public function getStudentFormativeAverage($studentId)
    {
        $blockAverages = [];
        foreach ($this->assessmentBlocks as $block) {
            $avg = $this->getStudentBlockAverage($studentId, $block->id);
            if ($avg !== null) {
                $blockAverages[] = $avg;
            }
        }
        if (count($blockAverages) === 0) {
            return null;
        }
        return floor(array_sum($blockAverages) / count($blockAverages) * 100) / 100;
    }

    public function getStudentTotalAverage($studentId)
    {
        if (! $this->gradingScheme) {
            return null;
        }

        $formativeAvg = $this->getStudentFormativeAverage($studentId);
        $examGrade = $this->exams[$studentId]['grade'] ?? null;
        $projectGrade = $this->projects[$studentId]['grade'] ?? null;

        return app(Gradebook2026PolicyService::class)->trimesterAverage(
            $formativeAvg,
            $examGrade !== null ? (float) $examGrade : null,
            $projectGrade !== null ? (float) $projectGrade : null,
            $this->gradingScheme,
        );
    }

    /**
     * Precalcula, para TODA la clase y todos los trimestres, los agregados de
     * promedios usados por el libro de calificaciones. Reemplaza el N+1 que
     * ejecutaba de 120-480 queries por render (auditoría de capacidad B-01).
     *
     * Los cálculos replican exactamente el comportamiento previo de
     * getTrimesterFormativeAverage/getTrimesterTotal/getAnnualAverage.
     */
    protected function ensureTrimesterAggregates(): void
    {
        if ($this->trimesterAggregatesLoaded) {
            return;
        }
        $this->trimesterAggregatesLoaded = true;

        if (!$this->selectedSubjectId || !$this->selectedGradeId) {
            return;
        }

        $subjectId = $this->selectedSubjectId;
        $gradeId = $this->selectedGradeId;
        $teacherId = auth()->user()->teacher?->id;
        $studentIds = $this->getStudentIds();

        if (count($studentIds) === 0) {
            return;
        }

        $gradebookCache = app(\App\Services\TeacherManagement\GradebookCache::class);
        $calculation = app(\App\Services\Academic\GradeCalculationService::class);

        foreach ($this->trimesters as $trimester) {
            $tId = (int) $trimester['id'];

            $this->trimesterAggregates[$tId] = $gradebookCache->averages(
                (int) $this->yearId,
                $subjectId,
                $gradeId,
                (int) $teacherId,
                $tId,
                function () use ($calculation, $tId, $subjectId, $gradeId, $teacherId, $studentIds): array {
                    $blocks = AssessmentBlock::query()
                        ->where('year_id', $this->yearId)
                        ->where('subject_id', $subjectId)
                        ->where('grade_id', $gradeId)
                        ->where('trimester_id', $tId)
                        ->where('teacher_id', $teacherId)
                        ->with(['activities.grades' => fn ($q) => $q->whereIn('student_id', $studentIds)])
                        ->orderBy('order')
                        ->get();

                    $exams = StudentExam::query()
                        ->where('year_id', $this->yearId)
                        ->where('subject_id', $subjectId)
                        ->where('grade_id', $gradeId)
                        ->where('trimester_id', $tId)
                        ->whereIn('student_id', $studentIds)
                        ->get()
                        ->keyBy('student_id');

                    $projects = StudentProject::query()
                        ->where('year_id', $this->yearId)
                        ->where('subject_id', $subjectId)
                        ->where('grade_id', $gradeId)
                        ->where('trimester_id', $tId)
                        ->whereIn('student_id', $studentIds)
                        ->get()
                        ->keyBy('student_id');

                    return $calculation->classTrimesterAggregates(
                        $blocks,
                        $exams,
                        $projects,
                        $studentIds,
                        $this->gradingScheme,
                    );
                },
            );
        }
    }

    public function getTrimesterFormativeAverage($studentId, $trimesterId): ?float
    {
        $this->ensureTrimesterAggregates();

        return $this->trimesterAggregates[(int) $trimesterId]['formative'][$studentId] ?? null;
    }

    public function getTrimesterTotal($studentId, $trimesterId)
    {
        $this->ensureTrimesterAggregates();

        return $this->trimesterAggregates[(int) $trimesterId]['total'][$studentId] ?? null;
    }

    public function getAnnualAverage($studentId)
    {
        if (!$this->selectedSubjectId || !$this->selectedGradeId || !$this->gradingScheme) {
            return null;
        }
        $this->ensureTrimesterAggregates();

        $totalSum = 0;
        $activeTrimesterCount = 0;
        $hasAnyData = false;

        foreach ($this->trimesters as $trimester) {
            $tId = (int) $trimester['id'];
            $aggregate = $this->trimesterAggregates[$tId] ?? null;

            if (!$aggregate || !$aggregate['hasData']) {
                continue;
            }
            $activeTrimesterCount++;
            $total = $aggregate['total'][$studentId] ?? null;
            if ($total !== null) {
                $totalSum += $total;
                $hasAnyData = true;
            }
        }
        if (!$hasAnyData || $activeTrimesterCount === 0) {
            return null;
        }

        return round($totalSum / $activeTrimesterCount, 2);
    }

    public function getPerformanceColor($average): string
    {
        if ($average === null) {
            return 'text-zinc-400';
        }
        if ($average >= 7) {
            return 'text-emerald-600';
        }
        if ($average >= 5) {
            return 'text-amber-600';
        }
        return 'text-red-600';
    }

    public function getPerformanceBgColor($average): string
    {
        if ($average === null) {
            return 'bg-zinc-50';
        }
        if ($average >= 7) {
            return 'bg-emerald-50 border-emerald-200';
        }
        if ($average >= 5) {
            return 'bg-amber-50 border-amber-200';
        }
        return 'bg-red-50 border-red-200';
    }

    public function openCreateBlock(): void
    {
        $this->resetBlockForm();
        $this->editingBlockId = null;
        $this->showBlockModal = true;
    }

    public function openEditBlock($blockId): void
    {
        $block = AssessmentBlock::findOrFail($blockId);
        $this->editingBlockId = $blockId;
        $this->blockForm = [
            'name' => $block->name, 'description' => $block->description,
            'internal_percentage' => $block->internal_percentage, 'order' => $block->order,
            'numero_parcial' => $block->numero_parcial ?? 1,
        ];
        $this->showBlockModal = true;
    }

    /**
     * Invalida los agregados del gradebook (GradebookCache) de la clase y
     * período indicados y encola el recálculo idempotente para calentar el
     * cache, replicando el patrón de SaveGradeAction.
     */
    protected function invalidateGradebookAggregates(int $yearId, int $subjectId, int $gradeId, int $trimesterId): void
    {
        $teacherId = (int) (auth()->user()->teacher?->id ?? 0);
        if ($teacherId === 0) {
            return;
        }

        app(GradebookCache::class)->forget($yearId, $subjectId, $gradeId, $teacherId, $trimesterId);
        RecalculateCourseAverages::dispatch($yearId, $subjectId, $gradeId, $teacherId, $trimesterId);
    }

    public function saveBlock(): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden crear o editar bloques. El período de calificación está cerrado.'));
            return;
        }
        $this->validate([
            'blockForm.name' => 'required|string|max:255',
            'blockForm.description' => 'nullable|string|max:1000',
            'blockForm.internal_percentage' => 'nullable|numeric|min:0|max:100',
            'blockForm.order' => 'nullable|integer|min:0',
            'blockForm.numero_parcial' => 'required|integer|min:1|max:3',
        ]);
        $policy = app(Gradebook2026PolicyService::class);
        $partial = (int) $this->blockForm['numero_parcial'];
        if (! $policy->allowsFormativePartial($this->selectedGradeId ? (int) $this->selectedGradeId : null, $partial)) {
            Flux::toast(variant: 'danger', text: __('Este nivel no permite registrar el parcial seleccionado como formativo.'));
            return;
        }
        $data = [
            'year_id' => $this->yearId, 'subject_id' => $this->selectedSubjectId,
            'grade_id' => $this->selectedGradeId, 'trimester_id' => $this->selectedTrimesterId,
            'teacher_id' => auth()->user()->teacher?->id,
            'name' => $this->blockForm['name'], 'description' => $this->blockForm['description'],
            'internal_percentage' => is_numeric($this->blockForm['internal_percentage'])
                ? (float) $this->blockForm['internal_percentage']
                : null,
            'order' => $this->blockForm['order'] ?? 0,
            'numero_parcial' => $partial,
        ];
        try {
            if ($this->editingBlockId) {
                AssessmentBlock::findOrFail($this->editingBlockId)->update($data);
                Flux::toast(variant: 'success', text: __('Bloque actualizado correctamente.'));
            } else {
                AssessmentBlock::create($data);
                Flux::toast(variant: 'success', text: __('Bloque creado correctamente.'));
            }
        } catch (\Exception $e) {
            Flux::toast(variant: 'danger', text: __('Error al guardar el bloque: ') . $e->getMessage());
            return;
        }
        $this->invalidateGradebookAggregates(
            (int) $data['year_id'], (int) $data['subject_id'], (int) $data['grade_id'], (int) $data['trimester_id'],
        );
        $this->showBlockModal = false;
        $this->resetBlockForm();
        $this->loadAssessmentBlocks();
    }

    public function deleteBlock($blockId): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden eliminar bloques. El período de calificación está cerrado.'));
            return;
        }
        $block = AssessmentBlock::findOrFail($blockId);
        $yearId = (int) $block->year_id;
        $subjectId = (int) $block->subject_id;
        $gradeId = (int) $block->grade_id;
        $trimesterId = (int) $block->trimester_id;
        $block->delete();
        $this->invalidateGradebookAggregates($yearId, $subjectId, $gradeId, $trimesterId);
        $this->loadAssessmentBlocks();
        Flux::toast(variant: 'success', text: __('Bloque eliminado correctamente.'));
    }

    protected function resetBlockForm(): void
    {
        $this->blockForm = ['name' => '', 'description' => '', 'internal_percentage' => null, 'order' => 0, 'numero_parcial' => 1];
        $this->resetValidation();
    }
    public function openReinforcementAlertModal(): void
    {
        $subjectId = $this->selectedSubjectId ? (int) $this->selectedSubjectId : null;
        $gradeId = $this->selectedGradeId ? (int) $this->selectedGradeId : null;
        $trimesterId = ($this->selectedTrimesterId && (int) $this->selectedTrimesterId !== self::SUPLETORIO_MODE) ? (int) $this->selectedTrimesterId : null;
        if (! $subjectId || ! $gradeId || ! $this->yearId || ! $trimesterId) {
            Flux::toast(variant: 'danger', text: __('Seleccione grado, asignatura y trimestre para detectar alertas.'));
            return;
        }

        $detected = collect(app(ReinforcementAlertService::class)->detectLowPerformanceStudents($gradeId, $subjectId, (int) $this->yearId, $trimesterId, (float) ($this->reinforcementForm['threshold'] ?? 7.0)));
        $this->reinforcementCandidates = $detected->all();
        $this->reinforcementSelected = $detected->pluck('student_id')->map(fn ($id) => (int) $id)->all();
        if ($this->reinforcementCandidates === []) {
            Flux::toast(variant: 'warning', text: __('No se detectaron estudiantes bajo el umbral.'));
            return;
        }
        $this->showReinforcementAlertModal = true;
    }

    public function saveReinforcementAlert(): void
    {
        $teacherId = auth()->user()->teacher?->id;
        $subjectId = $this->selectedSubjectId ? (int) $this->selectedSubjectId : null;
        $gradeId = $this->selectedGradeId ? (int) $this->selectedGradeId : null;
        $trimesterId = ($this->selectedTrimesterId && (int) $this->selectedTrimesterId !== self::SUPLETORIO_MODE) ? (int) $this->selectedTrimesterId : null;
        if (! $teacherId || ! $subjectId || ! $gradeId || ! $this->yearId || ! $trimesterId) {
            Flux::toast(variant: 'danger', text: __('Falta contexto para crear la alerta.'));
            return;
        }
        $selected = collect($this->reinforcementSelected)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($selected->isEmpty()) {
            Flux::toast(variant: 'danger', text: __('Seleccione al menos un estudiante.'));
            return;
        }
        $students = collect($this->reinforcementCandidates)->whereIn('student_id', $selected->all())->map(fn ($row) => [
            'student_id' => (int) $row['student_id'],
            'detected_average' => $row['average'] ?? null,
            'detected_label' => null,
        ])->values()->all();

        app(ReinforcementAlertService::class)->createAlert([
            'grade_id' => $gradeId,
            'subject_id' => $subjectId,
            'year_id' => (int) $this->yearId,
            'trimester_id' => $trimesterId,
            'teacher_id' => $teacherId,
            'situations' => ['Bajo rendimiento académico'],
            'reinforcement_type' => $this->reinforcementForm['reinforcement_type'] ?? 'Refuerzo académico',
            'description' => $this->reinforcementForm['description'] ?: null,
            'start_date' => now()->toDateString(),
        ], $students);

        $this->showReinforcementAlertModal = false;
        Flux::toast(variant: 'success', text: __('Alerta temprana/refuerzo registrada.'));
    }

    public function openCreateActivity($blockId): void
    {
        $this->resetActivityForm();
        $this->activityBlockId = $blockId;
        $this->editingActivityId = null;
        $this->showActivityModal = true;
    }

    public function openEditActivity($blockId, $activityId): void
    {
        $activity = Activity::findOrFail($activityId);
        $this->activityBlockId = $blockId;
        $this->editingActivityId = $activityId;
        $this->activityForm = [
            'name' => $activity->name, 'topic' => $activity->topic,
            'description' => $activity->description,
            'date' => $activity->date?->format('Y-m-d'), 'max_score' => $activity->max_score,
        ];
        $this->showActivityModal = true;
    }

    public function saveActivity(): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden crear o editar actividades. El período de calificación está cerrado.'));
            return;
        }
        $dateRules = ['required', 'date'];

        if (!$this->editingActivityId) {
            $dateRules[] = 'after_or_equal:today';
        }

        $this->validate([
            'activityForm.name' => 'required|string|max:255',
            'activityForm.topic' => 'required|string|max:255',
            'activityForm.description' => 'nullable|string|max:1000',
            'activityForm.date' => [
                ...$dateRules,
                function ($attribute, $value, $fail) {
                    $date = \Carbon\Carbon::parse($value);
                    if ($date->isWeekend()) {
                        $fail('La fecha debe ser un dia laborable (lunes a viernes).');
                    }
                },
            ],
            'activityForm.max_score' => 'required|numeric|min:0.01|max:999.99',
        ], [
            'activityForm.date.after_or_equal' => 'La fecha debe ser hoy o en el futuro.',
        ]);
        $data = [
            'assessment_block_id' => $this->activityBlockId,
            'name' => $this->activityForm['name'],
            'topic' => $this->activityForm['topic'],
            'description' => $this->activityForm['description'],
            'date' => $this->activityForm['date'],
            'max_score' => $this->activityForm['max_score'],
        ];
        try {
            if ($this->editingActivityId) {
                Activity::findOrFail($this->editingActivityId)->update($data);
                Flux::toast(variant: 'success', text: __('Actividad actualizada correctamente.'));
            } else {
                Activity::create($data);
                Flux::toast(variant: 'success', text: __('Actividad creada correctamente.'));
            }
        } catch (\Exception $e) {
            Flux::toast(variant: 'danger', text: __('Error al guardar la actividad: ') . $e->getMessage());
            return;
        }
        $block = AssessmentBlock::find($this->activityBlockId);
        if ($block) {
            $this->invalidateGradebookAggregates(
                (int) $block->year_id, (int) $block->subject_id, (int) $block->grade_id, (int) $block->trimester_id,
            );
        }
        $this->showActivityModal = false;
        $this->resetActivityForm();
        $this->loadAssessmentBlocks();
    }

    public function deleteActivity($activityId): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden eliminar actividades. El período de calificación está cerrado.'));
            return;
        }
        $activity = Activity::with('assessmentBlock')->findOrFail($activityId);
        $block = $activity->assessmentBlock;
        $activity->delete();
        if ($block) {
            $this->invalidateGradebookAggregates(
                (int) $block->year_id, (int) $block->subject_id, (int) $block->grade_id, (int) $block->trimester_id,
            );
        }
        $this->loadAssessmentBlocks();
        Flux::toast(variant: 'success', text: __('Actividad eliminada correctamente.'));
    }

    protected function resetActivityForm(): void
    {
        $this->activityForm = ['name' => '', 'topic' => '', 'description' => '', 'date' => null, 'max_score' => 10];
        $this->resetValidation();
    }

    public function quickAddActivity($blockId): void
    {
        $this->activityBlockId = $blockId;
        $this->saveActivity();
    }

    public function saveGrade($activityId, $studentId, $value): void
    {
        if (! $this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden guardar calificaciones. El periodo de calificacion esta cerrado.'));
            return;
        }

        $key = $activityId.'_'.$studentId;
        if ($value !== '' && $value !== null) {
            if (! is_numeric($value) || (float) $value < 0 || (float) $value > 10) {
                $this->invalidGradeKeys[$key] = true;
                unset($this->savedGradeKeys[$key]);
                Flux::toast(variant: 'danger', text: __('La nota debe estar entre 0 y 10. No se guardo.'));
                return;
            }
        }
        unset($this->invalidGradeKeys[$key]);

        $grade = $value !== '' && $value !== null ? round((float) $value, 2) : null;

        $activity = Activity::with('assessmentBlock')->find($activityId);
        $block = $activity?->assessmentBlock;
        if (! $activity || ! $block) {
            Flux::toast(variant: 'danger', text: __('No se pudo guardar la nota: actividad no encontrada.'));
            return;
        }

        if ((int) $block->subject_id !== (int) $this->selectedSubjectId || (int) $block->grade_id !== (int) $this->selectedGradeId) {
            Flux::toast(variant: 'danger', text: __('La nota no corresponde al grado/asignatura seleccionado. Recargue la página.'));
            $this->loadAssessmentBlocks();
            return;
        }

        ActivityGrade::updateOrCreate(
            ['activity_id' => $activity->id, 'student_id' => (int) $studentId],
            ['grade' => $grade, 'recorded_by' => auth()->id()]
        );

        $pdfCache = app(PdfReportCache::class);
        $pdfCache->invalidateForSubjectGrade((int) $block->subject_id, (int) $block->grade_id);
        $pdfCache->invalidateForTeacher((int) $block->teacher_id);
        $pdfCache->invalidateForStudent((int) $studentId);

        $enrolledIds = \App\Models\Management\Enrollments\StudentEnrollment::active()
            ->where('grade_id', $block->grade_id)
            ->where('year_id', $block->year_id)->pluck('student_id')->toArray();
        $allGrades = ActivityGrade::where('activity_id', $activity->id)
            ->whereIn('student_id', $enrolledIds)->get()->keyBy('student_id');

        $isActivityPastDue = $activity->date !== null && $activity->date->lte(today());

        foreach ($enrolledIds as $sid) {
            $existing = $allGrades->get($sid);
            $hasGrade = $existing !== null && $existing->grade !== null;

            if ($hasGrade) {
                HomeworkPending::where('activity_id', $activity->id)
                    ->where('student_id', $sid)->where('status', 'not_submitted')
                    ->whereNull('notified_at')->update(['status' => 'submitted']);
            } elseif ($isActivityPastDue) {
                HomeworkPending::updateOrCreate(
                    ['activity_id' => $activity->id, 'student_id' => $sid],
                    ['subject_id' => $block->subject_id, 'grade_id' => $block->grade_id,
                        'teacher_id' => auth()->user()->teacher?->id, 'year_id' => $block->year_id,
                        'trimester_id' => $block->trimester_id,
                        'description' => 'Tarea no presentada: '.$activity->name,
                        'due_date' => $activity->date, 'status' => 'not_submitted']
                );
            }
        }

        $this->invalidateGradebookAggregates(
            (int) $block->year_id, (int) $block->subject_id, (int) $block->grade_id, (int) $block->trimester_id,
        );

        $this->savedGradeKeys[$activity->id.'_'.$studentId] = true;
        $this->loadAssessmentBlocks();
    }
    public function saveExamGrade($studentId, $value): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden guardar calificaciones. El periodo de calificacion esta cerrado.'));
            return;
        }
        $key = 'exam_'.(int) $studentId;
        if ($value !== '' && $value !== null) {
            if (! is_numeric($value) || (float) $value < 0 || (float) $value > 10) {
                $this->invalidGradeKeys[$key] = true;
                unset($this->savedGradeKeys[$key]);
                Flux::toast(variant: 'danger', text: __('La nota debe estar entre 0 y 10. No se guardo.'));
                return;
            }
        }
        unset($this->invalidGradeKeys[$key]);
        $grade = $value !== '' && $value !== null ? round((float) $value, 2) : null;
        StudentExam::updateOrCreate(
            ['subject_id' => $this->selectedSubjectId, 'grade_id' => $this->selectedGradeId,
             'trimester_id' => $this->selectedTrimesterId, 'student_id' => $studentId, 'year_id' => $this->yearId],
            ['grade' => $grade, 'recorded_by' => auth()->id()]
        );
        $this->savedGradeKeys['exam_'.(int) $studentId] = true;
        $pdfCache = app(PdfReportCache::class);
        $pdfCache->invalidateForSubjectGrade((int) $this->selectedSubjectId, (int) $this->selectedGradeId);
        $pdfCache->invalidateForTeacher((int) auth()->user()->teacher?->id);
        $pdfCache->invalidateForStudent((int) $studentId);
        $this->invalidateGradebookAggregates(
            (int) $this->yearId, (int) $this->selectedSubjectId, (int) $this->selectedGradeId, (int) $this->selectedTrimesterId,
        );
        $this->loadExamAndProject();
    }

    public function saveProjectGrade($studentId, $value): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden guardar calificaciones. El periodo de calificacion esta cerrado.'));
            return;
        }
        $key = 'project_'.(int) $studentId;
        if ($value !== '' && $value !== null) {
            if (! is_numeric($value) || (float) $value < 0 || (float) $value > 10) {
                $this->invalidGradeKeys[$key] = true;
                unset($this->savedGradeKeys[$key]);
                Flux::toast(variant: 'danger', text: __('La nota debe estar entre 0 y 10. No se guardo.'));
                return;
            }
        }
        unset($this->invalidGradeKeys[$key]);
        $grade = $value !== '' && $value !== null ? round((float) $value, 2) : null;
        StudentProject::updateOrCreate(
            ['subject_id' => $this->selectedSubjectId, 'grade_id' => $this->selectedGradeId,
             'trimester_id' => $this->selectedTrimesterId, 'student_id' => $studentId, 'year_id' => $this->yearId],
            ['grade' => $grade, 'recorded_by' => auth()->id()]
        );
        $this->savedGradeKeys['project_'.(int) $studentId] = true;
        $pdfCache = app(PdfReportCache::class);
        $pdfCache->invalidateForSubjectGrade((int) $this->selectedSubjectId, (int) $this->selectedGradeId);
        $pdfCache->invalidateForTeacher((int) auth()->user()->teacher?->id);
        $pdfCache->invalidateForStudent((int) $studentId);
        $this->invalidateGradebookAggregates(
            (int) $this->yearId, (int) $this->selectedSubjectId, (int) $this->selectedGradeId, (int) $this->selectedTrimesterId,
        );
        $this->loadExamAndProject();
    }

    public function saveSupletorioGrade($studentId, $value): void
    {
        if (!$this->isSupletorioAvailable()) {
            Flux::toast(variant: 'danger', text: __('No se pueden guardar calificaciones de supletorio. Todavia no estan disponibles.'));
            return;
        }
        if ($value === '' || $value === null) {
            SupplementaryExam::where(['student_id' => $studentId, 'subject_id' => $this->selectedSubjectId,
                'grade_id' => $this->selectedGradeId, 'year_id' => $this->yearId])->delete();
        } else {
            $grade = min(max((float) $value, 0), 10);
            SupplementaryExam::updateOrCreate(
                ['student_id' => $studentId, 'subject_id' => $this->selectedSubjectId,
                 'grade_id' => $this->selectedGradeId, 'year_id' => $this->yearId],
                ['grade' => $grade, 'recorded_by' => auth()->id()]
            );
        }
        $pdfCache = app(PdfReportCache::class);
        $pdfCache->invalidateForSubjectGrade((int) $this->selectedSubjectId, (int) $this->selectedGradeId);
        $pdfCache->invalidateForTeacher((int) auth()->user()->teacher?->id);
        $pdfCache->invalidateForStudent((int) $studentId);
        $this->loadSupletorios();
    }

    public function isQualitativeSubject(?int $subjectId = null): bool
    {
        $id = $subjectId ?? $this->selectedSubjectId;
        if (!$id) {
            return false;
        }
        return $this->getQualitativeType($id) !== '';
    }

    public function getQualitativeType(?int $subjectId = null): string
    {
        $id = $subjectId ?? $this->selectedSubjectId;
        if (!$id) {
            return '';
        }
        $subject = Subject::find($id);
        if (!$subject) {
            return '';
        }
        $name = strtolower(\Illuminate\Support\Str::ascii($subject->subject_name));
        if (str_contains($name, 'orientacion vocacional') || str_contains($name, 'ovp')) {
            return 'career_guidance';
        }
        if (str_contains($name, 'acompanamiento integral') || str_contains($name, 'aiac') || str_contains($name, 'civica')) {
            return 'classroom_support';
        }
        if (str_contains($name, 'animacion a la lectura')) {
            return 'reading_promotion';
        }
        return '';
    }

    public function loadQualitativeData(): void
    {
        if (!$this->isQualitativeSubject() || !$this->selectedGradeId || !$this->selectedTrimesterId || $this->selectedTrimesterId == self::SUPLETORIO_MODE) {
            $this->qualitativeIndicators = [];
            $this->qualitativeGrades = [];
            $this->qualitativeType = '';
            return;
        }
        $this->qualitativeType = $this->getQualitativeType();
        $yearId = $this->yearId;
        $subjectId = $this->selectedSubjectId;
        $gradeId = $this->selectedGradeId;
        $trimesterId = $this->selectedTrimesterId;
        match ($this->qualitativeType) {
            'career_guidance' => $this->loadCareerGuidanceData($yearId, $subjectId, $gradeId, $trimesterId),
            'classroom_support' => $this->loadClassroomSupportData($yearId, $subjectId, $gradeId, $trimesterId),
            'reading_promotion' => $this->loadReadingPromotionData($yearId, $subjectId, $gradeId, $trimesterId),
            default => null,
        };
    }

    protected function loadCareerGuidanceData(int $yearId, int $subjectId, int $gradeId, int $trimesterId): void
    {
        $eje = $this->getEjeForGrade($gradeId);

        $this->qualitativeIndicators = CareerGuidanceIndicator::where(fn ($q) => $q->where('grade_id', $gradeId)->orWhereNull('grade_id'))
            ->when($eje, fn ($q) => $q->where('eje', $eje))
            ->orderBy('order')->get()->toArray();

        $studentIds = $this->getStudentIds();
        $existing = CareerGuidance::where('subject_id', $subjectId)
            ->where('grade_id', $gradeId)->where('trimester_id', $trimesterId)
            ->where('year_id', $yearId)->whereIn('student_id', $studentIds)
            ->get()->keyBy(fn ($g) => $g->student_id . '_' . $g->indicator_id);
        $this->qualitativeGrades = [];
        foreach ($studentIds as $sid) {
            foreach ($this->qualitativeIndicators as $ind) {
                $key = $sid . '_' . $ind['id'];
                $this->qualitativeGrades[$key] = $existing->has($key) ? $existing[$key]->value : null;
            }
        }
    }

    protected function loadClassroomSupportData(int $yearId, int $subjectId, int $gradeId, int $trimesterId): void
    {
        $this->qualitativeIndicators = IntegralClassroomSupportIndicator::orderBy('order')->get()->toArray();
        $studentIds = $this->getStudentIds();
        $existing = IntegralClassroomSupport::where('subject_id', $subjectId)
            ->where('grade_id', $gradeId)->where('trimester_id', $trimesterId)
            ->where('year_id', $yearId)->whereIn('student_id', $studentIds)
            ->get()->keyBy(fn ($g) => $g->student_id . '_' . $g->skill_id);
        $this->qualitativeGrades = [];
        foreach ($studentIds as $sid) {
            foreach ($this->qualitativeIndicators as $ind) {
                $key = $sid . '_' . $ind['id'];
                $this->qualitativeGrades[$key] = $existing->has($key) ? $existing[$key]->value : null;
            }
        }
    }

    protected function loadReadingPromotionData(int $yearId, int $subjectId, int $gradeId, int $trimesterId): void
    {
        $this->qualitativeIndicators = ReadingPromotionIndicator::orderBy('order')->get()->toArray();
        $studentIds = $this->getStudentIds();
        $existing = ReadingPromotion::where('subject_id', $subjectId)
            ->where('grade_id', $gradeId)->where('trimester_id', $trimesterId)
            ->where('year_id', $yearId)->whereIn('student_id', $studentIds)
            ->get()->keyBy(fn ($g) => $g->student_id . '_' . $g->indicator_id);
        $this->qualitativeGrades = [];
        foreach ($studentIds as $sid) {
            foreach ($this->qualitativeIndicators as $ind) {
                $key = $sid . '_' . $ind['id'];
                $this->qualitativeGrades[$key] = $existing->has($key) ? $existing[$key]->value : null;
            }
        }
    }

    public function saveQualitativeGrade($studentId, $indicatorId, $value): void
    {
        if (!$this->isGradingOpen()) {
            Flux::toast(variant: 'danger', text: __('No se pueden guardar calificaciones. El período de calificación está cerrado.'));
            return;
        }
        if (!$this->isQualitativeSubject() || !$this->selectedTrimesterId || $this->selectedTrimesterId == self::SUPLETORIO_MODE) {
            return;
        }
        $type = $this->getQualitativeType();
        $yearId = $this->yearId;
        $subjectId = $this->selectedSubjectId;
        $gradeId = $this->selectedGradeId;
        $trimesterId = $this->selectedTrimesterId;

        if ($type === 'reading_promotion') {
            $value = $value !== '' ? (int) $value : null;
            if ($value !== null && ($value < 1 || $value > 10)) {
                Flux::toast(variant: 'danger', text: __('El valor debe estar entre 1 y 10.'));
                return;
            }
        } else {
            $value = $value !== '' ? strtoupper($value) : null;
        }

        match ($type) {
            'career_guidance' => CareerGuidance::updateOrCreate(
                ['student_id' => $studentId, 'indicator_id' => $indicatorId, 'subject_id' => $subjectId,
                 'grade_id' => $gradeId, 'trimester_id' => $trimesterId, 'year_id' => $yearId],
                ['value' => $value, 'recorded_by' => auth()->id()]
            ),
            'classroom_support' => IntegralClassroomSupport::updateOrCreate(
                ['student_id' => $studentId, 'skill_id' => $indicatorId, 'subject_id' => $subjectId,
                 'grade_id' => $gradeId, 'trimester_id' => $trimesterId, 'year_id' => $yearId],
                ['value' => $value, 'recorded_by' => auth()->id()]
            ),
            'reading_promotion' => ReadingPromotion::updateOrCreate(
                ['student_id' => $studentId, 'indicator_id' => $indicatorId, 'subject_id' => $subjectId,
                 'grade_id' => $gradeId, 'trimester_id' => $trimesterId, 'year_id' => $yearId],
                ['value' => $value, 'recorded_by' => auth()->id()]
            ),
            default => null,
        };
        $key = $studentId . '_' . $indicatorId;
        $this->qualitativeGrades[$key] = $value;
    }

    /**
     * Recupera y cachea el período académico por id para evitar repetidas
     * consultas SELECT en render (isGradingOpen/isSumativaAvailable se
     * invocan por cada fila de estudiante).
     */
    protected function period(?int $id): ?\App\Models\Setting\YearSettings\AcademicPeriod
    {
        if ($id === null || $id === self::SUPLETORIO_MODE) {
            return null;
        }
        if (!array_key_exists($id, $this->periodMap)) {
            $this->periodMap[$id] = \App\Models\Setting\YearSettings\AcademicPeriod::find($id);
        }

        return $this->periodMap[$id];
    }

    public function isGradingOpen(): bool
    {
        if ($this->isQualitativeSubject()) {
            if (!$this->selectedTrimesterId || $this->selectedTrimesterId == self::SUPLETORIO_MODE) {
                return false;
            }
            $period = $this->period($this->selectedTrimesterId);

            return $period ? $period->isGradingOpen() : false;
        }
        if ($this->activeBlockId === '_supletorios') {
            return $this->isSupletorioAvailable();
        }
        if (!$this->selectedTrimesterId || $this->selectedTrimesterId == self::SUPLETORIO_MODE) {
            return false;
        }
        $period = $this->period($this->selectedTrimesterId);
        if (!$period) {
            return false;
        }

        return $period->isGradingOpen();
    }

    public function isSupletorioAvailable(): bool
    {
        $regularTrimesters = collect($this->trimesters)->filter(fn ($t) => !($t['is_supletorio'] ?? false));
        if ($regularTrimesters->count() < 3) {
            return false;
        }
        foreach ($regularTrimesters as $t) {
            $period = $this->period($t['id']);
            if ($period && !$period->isGradingPast()) {
                return false;
            }
        }

        return true;
    }

    public function isSumativaAvailable(int $trimesterId): bool
    {
        $period = $this->period($trimesterId);
        if (!$period) {
            return false;
        }

        $policy = app(Gradebook2026PolicyService::class);
        if (! $policy->allowsSummative($this->selectedGradeId ? (int) $this->selectedGradeId : null)) {
            return false;
        }

        return $period->isGradingPast() || $period->isGradingOpen();
    }

    public function getSubjectName(): string
    {
        return $this->currentSchedule()['subject']['subject_name'] ?? '';
    }


    public function getFormativeCompliance(): ?array
    {
        if (! $this->selectedSubjectId || ! $this->selectedGradeId || ! $this->selectedTrimesterId || $this->selectedTrimesterId == self::SUPLETORIO_MODE || $this->isQualitativeSubject()) {
            return null;
        }

        $teacherId = (int) (auth()->user()->teacher?->id ?? 0);
        if ($teacherId === 0) {
            return null;
        }

        return app(\App\Services\Academic\FormativeInputComplianceService::class)->evaluate(
            (int) $this->selectedSubjectId,
            (int) $this->selectedGradeId,
            (int) $this->selectedTrimesterId,
            (int) $this->yearId,
            $teacherId,
        );
    }    public function getGradeName(): string
    {
        $schedule = $this->currentSchedule();
        if (!$schedule || !$schedule['grade']) {
            return '';
        }
        return ($schedule['grade']['grade_name'] ?? '') . ' ' . ($schedule['grade']['section'] ?? '');
    }

    public function getShiftName(): string
    {
        return $this->currentSchedule()['grade']['nivel']['shift']['shift_name'] ?? '';
    }

    protected function currentSchedule(): ?array
    {
        return collect($this->schedules)->first(fn ($s) =>
            (int) $s['subject_id'] === (int) $this->selectedSubjectId
            && (int) $s['grade_id'] === (int) $this->selectedGradeId
        );
    }

    protected function getEjeForGrade(?int $gradeId): ?string
    {
        if (!$gradeId) {
            return null;
        }

        $grade = \App\Models\Setting\EducationalSettings\Grade::find($gradeId);
        if (!$grade) {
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

    public function getStudentCount(): int
    {
        if (!$this->selectedGradeId) {
            return 0;
        }
        return \App\Models\Management\Enrollments\StudentEnrollment::active()
            ->where('grade_id', $this->selectedGradeId)
            ->where('year_id', $this->yearId)->count();
    }

    public function getBlockAverageForDisplay($blockId)
    {
        $block = $this->assessmentBlocks->firstWhere('id', $blockId);
        if (!$block || $block->activities->count() === 0) {
            return null;
        }
        $total = 0;
        foreach ($block->activities as $activity) {
            $grades = $activity->grades->pluck('grade')->filter()->values();
            if ($grades->count() > 0) {
                $total += $grades->avg();
            }
        }
        return $total / $block->activities->count();
    }

    public function getActivityAverage($activityId)
    {
        $activity = $this->assessmentBlocks->flatMap->activities->firstWhere('id', $activityId);
        if (!$activity) {
            return null;
        }
        $grades = $activity->grades->pluck('grade')->filter();
        return $grades->count() > 0 ? $grades->avg() : null;
    }

    public function isReadingPromotion(): bool
    {
        return $this->qualitativeType === 'reading_promotion';
    }

    public function calculateQualitativeAverage(int $studentId): ?string
    {
        return app(\App\Services\Academic\QualitativeGradeService::class)->calculateAverage(
            $studentId,
            $this->qualitativeType,
            $this->qualitativeIndicators,
            $this->qualitativeGrades,
        );
    }
}; ?>

<div>
    @include('pages.system.teachers-management.teachers.gradebook.⚡gradebook-header')

    @if($selectedSubjectId && $selectedGradeId)
        @if($this->isQualitativeSubject())
            @include('pages.system.teachers-management.teachers.gradebook.⚡qualitative-grade-table')
        @else
            @include('pages.system.teachers-management.teachers.gradebook.⚡numerical-grade-tabs')

            @if($activeTab === 'supletorios')
                @include('pages.system.teachers-management.teachers.gradebook.⚡supletorio-view')
            @elseif($activeTab === 'sumativa')
                @include('pages.system.teachers-management.teachers.gradebook.⚡sumativa-view')
            @elseif($activeBlockId && $activeBlockId !== '_supletorios')
                @include('pages.system.teachers-management.teachers.gradebook.⚡block-detail-view')
            @else
                <div class="rounded-xl border border-zinc-200 dark:border-zinc-700 p-6 text-center">
                    <flux:icon.document-text class="mx-auto mb-2 size-8 text-zinc-300 dark:text-zinc-600" />
                    <p class="text-sm text-zinc-500">{{ __('Seleccione un bloque o pestana para ver los detalles.') }}</p>
                </div>
            @endif
        @endif
    @else
        <div class="text-center py-16 text-zinc-400">
            <flux:icon.book-open class="mx-auto mb-4 size-16 text-zinc-300 dark:text-zinc-600" />
            <p class="text-base font-semibold">{{ __('Seleccione una asignatura y grado para comenzar') }}</p>
        </div>
    @endif

    @include('pages.system.teachers-management.teachers.gradebook.⚡gradebook-modals')
</div>
