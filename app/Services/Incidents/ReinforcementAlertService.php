<?php

namespace App\Services\Incidents;

use App\Models\Academic\GradeBook\Summaries\Subjects\AssessmentBlock;
use App\Models\Identity\Users\Student;
use App\Models\Incidents\IncidentCommitmentLetter;
use App\Models\Incidents\IncidentIntervention;
use App\Models\Incidents\IncidentReport;
use App\Models\Incidents\ReinforcementAlert;
use App\Models\Incidents\ReinforcementAlertStudent;
use App\Models\StudentManagement\Academics\AcademicNotification;
use App\Services\Academic\GradeCalculationService;
use App\Services\Academic\QualitativeGradeService;
use Illuminate\Support\Facades\DB;

class ReinforcementAlertService
{
    public function __construct(
        private readonly GradeCalculationService $calculator,
        private readonly QualitativeGradeService $qualitative,
    ) {}

    /**
     * @return list<array{student_id:int,name:string,average:float|null,detected_label:string|null}>
     */
    public function detectLowPerformanceStudents(int $gradeId, int $subjectId, int $yearId, int $trimesterId, float $threshold = 7.0): array
    {
        $type = $this->qualitative->getQualitativeType($subjectId);

        if ($type !== '') {
            return $this->detectQualitativeLowPerformance($gradeId, $subjectId, $yearId, $trimesterId, $type);
        }

        return $this->detectNumericLowPerformance($gradeId, $subjectId, $yearId, $trimesterId, $threshold);
    }

    /**
     * @return list<array{student_id:int,name:string,average:float|null,detected_label:string|null}>
     */
    private function detectNumericLowPerformance(int $gradeId, int $subjectId, int $yearId, int $trimesterId, float $threshold): array
    {
        $students = Student::query()
            ->whereHas('enrollments', fn ($q) => $q->where('grade_id', $gradeId)->where('year_id', $yearId)->where('status', 'active'))
            ->with('user:id,name,lastname')
            ->orderBy('id')
            ->get();

        /** @var list<array{student_id:int,name:string,average:float|null,detected_label:string|null}> $rows */
        $rows = [];

        if ($students->isEmpty()) {
            return $rows;
        }

        $blocks = AssessmentBlock::query()
            ->where('subject_id', $subjectId)
            ->where('grade_id', $gradeId)
            ->where('trimester_id', $trimesterId)
            ->where('year_id', $yearId)
            ->with(['activities.grades'])
            ->get();

        if ($blocks->isEmpty()) {
            return $rows;
        }

        foreach ($students as $student) {
            $average = $this->calculator->trimesterFormativeAverage($blocks, $student->id);
            if ($average === null || $average >= $threshold) {
                continue;
            }

            $rows[] = $this->detectionRow($student, (float) $average, null);
        }

        return $rows;
    }

    /**
     * @return list<array{student_id:int,name:string,average:float|null,detected_label:string|null}>
     */
    private function detectQualitativeLowPerformance(int $gradeId, int $subjectId, int $yearId, int $trimesterId, string $type): array
    {
        $students = Student::query()
            ->whereHas('enrollments', fn ($q) => $q->where('grade_id', $gradeId)->where('year_id', $yearId)->where('status', 'active'))
            ->with('user:id,name,lastname')
            ->orderBy('id')
            ->get();

        /** @var list<array{student_id:int,name:string,average:float|null,detected_label:string|null}> $rows */
        $rows = [];

        if ($students->isEmpty()) {
            return $rows;
        }

        /** @var array<int, array{id:int}> $indicators */
        $indicators = array_values(array_map(static fn (array $row): array => ['id' => (int) ($row['id'] ?? 0)], $this->qualitative->loadIndicators($type, $gradeId)));
        if ($indicators === []) {
            return $rows;
        }

        $studentIds = $students->pluck('id')->map(fn ($id) => (int) $id)->all();
        $grades = $this->qualitative->loadGrades($type, $yearId, $subjectId, $gradeId, $trimesterId, $studentIds, $indicators);

        foreach ($students as $student) {
            $letter = $this->qualitative->calculateAverage($student->id, $type, $indicators, $grades);
            if (! is_string($letter) || ! $this->isLowQualitativeLabel($letter)) {
                continue;
            }

            $rows[] = $this->detectionRow($student, null, $letter);
        }

        return $rows;
    }

    /**
     * @return array{student_id:int,name:string,average:float|null,detected_label:string|null}
     */
    private function detectionRow(Student $student, ?float $average, ?string $detectedLabel): array
    {
        $user = $student->user;

        return [
            'student_id' => (int) $student->id,
            'name' => trim((string) ($user->lastname ?? '').' '.(string) ($user->name ?? '')),
            'average' => $average,
            'detected_label' => $detectedLabel,
        ];
    }

    private function isLowQualitativeLabel(string $label): bool
    {
        return $label === 'B-';
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<int, array{student_id:int, detected_average?:float|null, detected_label?:string|null}>  $students
     */
    public function createAlert(array $data, array $students, bool $createCommitment = false): ReinforcementAlert
    {
        return DB::transaction(function () use ($data, $students, $createCommitment): ReinforcementAlert {
            $type = count($students) > 1 ? 'group' : 'individual';
            $alert = ReinforcementAlert::create($data + [
                'type' => $type,
                'status' => 'active',
            ]);

            foreach ($students as $studentData) {
                $studentId = (int) $studentData['student_id'];

                $intervention = IncidentIntervention::create([
                    'type' => 'academico',
                    'action_type' => 'Refuerzo academico',
                    'student_id' => $studentId,
                    'teacher_id' => $alert->teacher_id,
                    'grade_id' => $alert->grade_id,
                    'subject_id' => $alert->subject_id,
                    'year_id' => $alert->year_id,
                    'trimester_id' => $alert->trimester_id,
                    'date' => now()->toDateString(),
                    'description' => $alert->description ?: 'Alerta temprana por bajo rendimiento y plan de refuerzo academico.',
                    'status' => 'pending',
                ]);

                $notification = AcademicNotification::create([
                    'type' => 'academico',
                    'channel' => 'whatsapp',
                    'student_id' => $studentId,
                    'grade_id' => $alert->grade_id,
                    'subject_id' => $alert->subject_id,
                    'teacher_id' => $alert->teacher_id,
                    'year_id' => $alert->year_id,
                    'trimester_id' => $alert->trimester_id,
                    'message' => 'Se registra alerta temprana por bajo rendimiento y plan de refuerzo academico.',
                    'motives' => $alert->situations ?? [],
                    'observation' => $alert->description,
                    'generated_date' => now()->toDateString(),
                ]);

                $report = $this->createReport($alert, $studentId);
                $commitment = $createCommitment ? $this->createCommitmentLetter($alert, $studentId) : null;

                ReinforcementAlertStudent::create([
                    'reinforcement_alert_id' => $alert->id,
                    'student_id' => $studentId,
                    'detected_average' => $studentData['detected_average'] ?? null,
                    'detected_label' => $studentData['detected_label'] ?? null,
                    'status' => 'pending',
                    'incident_intervention_id' => $intervention->id,
                    'academic_notification_id' => $notification->id,
                    'incident_report_id' => $report->id,
                    'incident_commitment_letter_id' => $commitment?->id,
                ]);
            }

            return $alert->load('students');
        });
    }

    private function createReport(ReinforcementAlert $alert, int $studentId): IncidentReport
    {
        $seq = ((int) (IncidentReport::query()->where('year_id', $alert->year_id)->max('sequential_number') ?? 0)) + 1;
        $code = 'INF-'.now()->format('Ymd').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return IncidentReport::create([
            'code' => $code,
            'sequential_number' => $seq,
            'type' => 'academico',
            'student_id' => $studentId,
            'grade_id' => $alert->grade_id,
            'subject_id' => $alert->subject_id,
            'teacher_id' => $alert->teacher_id,
            'tutor_id' => null,
            'year_id' => $alert->year_id,
            'trimester_id' => $alert->trimester_id,
            'date' => now()->toDateString(),
            'conclusion' => $alert->description ?: 'Alerta temprana por bajo rendimiento. Se define plan de refuerzo academico y seguimiento.',
            'status' => 'draft',
        ]);
    }

    private function createCommitmentLetter(ReinforcementAlert $alert, int $studentId): IncidentCommitmentLetter
    {
        $seq = ((int) (IncidentCommitmentLetter::query()->where('year_id', $alert->year_id)->max('sequential_number') ?? 0)) + 1;
        $code = 'ACT-'.now()->format('Ymd').'-'.str_pad((string) $seq, 4, '0', STR_PAD_LEFT);

        return IncidentCommitmentLetter::create([
            'code' => $code,
            'sequential_number' => $seq,
            'type' => 'academico',
            'student_id' => $studentId,
            'grade_id' => $alert->grade_id,
            'subject_id' => $alert->subject_id,
            'teacher_id' => $alert->teacher_id,
            'representative_id' => null,
            'year_id' => $alert->year_id,
            'trimester_id' => $alert->trimester_id,
            'date' => now()->toDateString(),
            'commitments' => $alert->description ?: 'Cumplir el plan de refuerzo academico y asistir a las actividades de nivelacion programadas.',
            'status' => 'draft',
        ]);
    }
}
