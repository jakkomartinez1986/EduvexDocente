<?php

declare(strict_types=1);

namespace App\Services\Messaging;

use App\Jobs\SendChannelMessageJob;
use App\Models\Academic\GradeBook\Summaries\Subjects\ActivityGrade;
use App\Models\Identity\Users\Representative;
use App\Models\Identity\Users\Student;
use App\Models\Identity\Users\Teacher;
use App\Models\Setting\EducationalSettings\Subject;
use App\Models\Setting\Messaging\ChannelConfiguration;
use App\Models\Setting\Messaging\TeacherAutoNotificationPreference;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\StudentManagement\Academics\HomeworkPending;
use App\Models\TeacherManagement\Academics\ClassSchedule;
use App\Models\User;
use App\Services\AcademicYearService;
use App\Services\Incidents\ReinforcementAlertService;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class AutomaticNotificationService
{
    /** @var array<int, string> */
    private const SUPPORTED_CHANNELS = [
        ChannelConfiguration::CHANNEL_EMAIL,
        ChannelConfiguration::CHANNEL_WHATSAPP,
        ChannelConfiguration::CHANNEL_TELEGRAM,
    ];

    public function __construct(
        private readonly AcademicYearService $years,
        private readonly ChannelStatusService $channelStatus,
        private readonly ReinforcementAlertService $reinforcementAlerts,
        private readonly WaMeLinkService $waMeLinks,
    ) {}

    /**
     * @return array{processed: int, sent: int}
     */
    public function sendDueNotifications(): array
    {
        $yearId = $this->years->getActiveYearId();

        if ($yearId === null) {
            return ['processed' => 0, 'sent' => 0];
        }

        $teacherIds = ClassSchedule::query()
            ->where('year_id', $yearId)
            ->where('is_active', true)
            ->distinct()
            ->pluck('teacher_id');

        $sent = 0;

        foreach ($teacherIds as $teacherId) {
            $teacher = Teacher::query()->with('user')->find((int) $teacherId);

            if ($teacher !== null) {
                $sent += $this->dispatchForTeacher($teacher, $yearId);
            }
        }

        return ['processed' => $teacherIds->count(), 'sent' => $sent];
    }

    public function dispatchForTeacher(Teacher $teacher, int $yearId): int
    {
        $preference = TeacherAutoNotificationPreference::query()
            ->where('teacher_id', $teacher->id)
            ->first();

        $isActive = $preference === null ? true : $preference->is_active;
        $frequency = $preference === null ? TeacherAutoNotificationPreference::DEFAULT_FREQUENCY : $preference->frequency;
        $channels = $this->activeChannels($preference?->channels);

        if (! $isActive || $channels === [] || ! $this->isDue($preference?->last_sent_at, $frequency)) {
            return 0;
        }

        $this->reconcileDeliveredPendings($teacher->id, $yearId);

        $lowPerformanceRows = $this->detectLowPerformance($teacher, $yearId);
        $digest = $this->lowPerformanceDigest($lowPerformanceRows);
        $sendLowPerformance = $digest !== null && $digest !== $preference?->last_low_performance_digest;
        $pendingRows = $this->pendingRows($teacher->id, $yearId);

        if (! $sendLowPerformance && $pendingRows->isEmpty()) {
            return 0;
        }

        $message = $this->composeMessage(
            $teacher,
            $sendLowPerformance ? $lowPerformanceRows : [],
            $pendingRows,
        );

        $studentIds = collect($sendLowPerformance ? $lowPerformanceRows : [])
            ->pluck('student_id')
            ->merge($pendingRows->pluck('student_id'))
            ->unique()
            ->values()
            ->all();

        $dispatched = 0;

        foreach ($this->representativesForStudents($studentIds) as $user) {
            foreach ($channels as $channel) {
                $destination = $this->destinationFor($channel, $user);

                if ($destination === null) {
                    continue;
                }

                SendChannelMessageJob::dispatch($channel, $destination, $message);
                $dispatched++;
            }
        }

        if ($dispatched === 0) {
            return 0;
        }

        $this->markPendingsNotified($pendingRows->pluck('id')->all());

        TeacherAutoNotificationPreference::query()->updateOrCreate(
            ['teacher_id' => $teacher->id],
            [
                'is_active' => $isActive,
                'frequency' => $frequency,
                'channels' => $preference?->channels,
                'last_sent_at' => now(),
                'last_low_performance_digest' => $sendLowPerformance ? $digest : $preference?->last_low_performance_digest,
            ],
        );

        return $dispatched;
    }

    /**
     * @param  array<int, string>|null  $selectedChannels
     * @return array<int, string>
     */
    public function activeChannels(?array $selectedChannels = null): array
    {
        $allowed = $selectedChannels === null
            ? self::SUPPORTED_CHANNELS
            : array_values(array_intersect(self::SUPPORTED_CHANNELS, $selectedChannels));

        return array_values(array_filter(
            $allowed,
            fn (string $channel): bool => $this->isChannelAvailable($channel),
        ));
    }

    public function isChannelAvailable(string $channel): bool
    {
        if (! $this->channelStatus->apiAvailable($channel)) {
            return false;
        }

        if ($channel === ChannelConfiguration::CHANNEL_EMAIL && config('mail.default') === null) {
            return false;
        }

        return true;
    }

    public function isDue(?DateTimeInterface $lastSentAt, string $frequency): bool
    {
        if ($lastSentAt === null) {
            return true;
        }

        $last = Carbon::instance($lastSentAt);
        $now = now();

        return match ($frequency) {
            TeacherAutoNotificationPreference::FREQUENCY_DAILY => ! $last->isSameDay($now),
            default => ! $last->isSameWeek($now),
        };
    }

    public function reconcileDeliveredPendings(int $teacherId, int $yearId): int
    {
        $pending = HomeworkPending::query()
            ->where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->where('status', '!=', 'submitted')
            ->whereNotNull('activity_id')
            ->get(['id', 'activity_id', 'student_id']);

        if ($pending->isEmpty()) {
            return 0;
        }

        $gradedKeys = ActivityGrade::query()
            ->whereIn('activity_id', $pending->pluck('activity_id')->unique()->values()->all())
            ->whereIn('student_id', $pending->pluck('student_id')->unique()->values()->all())
            ->whereNotNull('grade')
            ->get(['activity_id', 'student_id'])
            ->map(fn (ActivityGrade $grade): string => $grade->activity_id.':'.$grade->student_id)
            ->flip();

        $deliveredIds = $pending
            ->filter(fn (HomeworkPending $row): bool => $gradedKeys->has($row->activity_id.':'.$row->student_id))
            ->pluck('id')
            ->all();

        if ($deliveredIds !== []) {
            HomeworkPending::query()
                ->whereIn('id', $deliveredIds)
                ->update([
                    'status' => 'submitted',
                    'notified_at' => now(),
                ]);
        }

        return count($deliveredIds);
    }

    /**
     * @return Collection<int, HomeworkPending>
     */
    public function pendingRows(int $teacherId, int $yearId): Collection
    {
        return HomeworkPending::query()
            ->where('teacher_id', $teacherId)
            ->where('year_id', $yearId)
            ->where('status', '!=', 'submitted')
            ->whereNull('notified_at')
            ->with(['student.user:id,name,lastname', 'subject:id,subject_name'])
            ->orderBy('due_date')
            ->get();
    }

    /**
     * @return list<array{student_id: int, name: string, average: float|null, detected_label: string|null}>
     */
    public function detectLowPerformance(Teacher $teacher, int $yearId): array
    {
        $currentTrimesterId = $this->currentTrimesterId($yearId);

        $schedules = ClassSchedule::query()
            ->where('teacher_id', $teacher->id)
            ->where('year_id', $yearId)
            ->where('is_active', true)
            ->get(['grade_id', 'subject_id', 'trimester_id'])
            ->unique(fn (ClassSchedule $schedule): string => $schedule->grade_id.':'.$schedule->subject_id.':'.($schedule->trimester_id ?? $currentTrimesterId));

        /** @var array<int, array{student_id: int, name: string, average: float|null, detected_label: string|null}> $rows */
        $rows = [];

        foreach ($schedules as $schedule) {
            $trimesterId = $schedule->trimester_id ?? $currentTrimesterId;

            if ($trimesterId === null) {
                continue;
            }

            $detected = $this->reinforcementAlerts->detectLowPerformanceStudents(
                $schedule->grade_id,
                $schedule->subject_id,
                $yearId,
                $trimesterId,
            );

            foreach ($detected as $row) {
                $studentId = (int) $row['student_id'];

                if (! isset($rows[$studentId]) || $this->isWorse($row, $rows[$studentId])) {
                    $rows[$studentId] = $row;
                }
            }
        }

        return array_values($rows);
    }

    /**
     * @param  list<array{student_id: int, name: string, average: float|null, detected_label: string|null}>  $rows
     */
    public function lowPerformanceDigest(array $rows): ?string
    {
        if ($rows === []) {
            return null;
        }

        $payload = collect($rows)
            ->map(fn (array $row): array => [
                'student_id' => (int) $row['student_id'],
                'average' => $row['average'],
                'label' => $row['detected_label'],
            ])
            ->sortBy('student_id')
            ->values()
            ->all();

        return hash('sha256', (string) json_encode($payload));
    }

    /**
     * @param  list<array{student_id: int, name: string, average: float|null, detected_label: string|null}>  $lowPerformanceRows
     * @param  Collection<int, HomeworkPending>  $pendingRows
     */
    public function composeMessage(Teacher $teacher, array $lowPerformanceRows, Collection $pendingRows): string
    {
        $teacherUser = $teacher->user;
        $teacherName = $teacherUser === null ? '' : trim($teacherUser->lastname.' '.$teacherUser->name);
        $lines = [
            'Estimado(a) representante:',
            '',
            'Resumen académico automático'.($teacherName !== '' ? ' del docente '.$teacherName : '').':',
        ];

        if ($lowPerformanceRows !== []) {
            $lines[] = '';
            $lines[] = 'Bajo rendimiento académico:';

            foreach ($lowPerformanceRows as $row) {
                $detail = $row['average'] !== null
                    ? ' (promedio: '.number_format($row['average'], 2).')'
                    : ($row['detected_label'] !== null ? ' (calificación: '.$row['detected_label'].')' : '');

                $lines[] = '- '.$row['name'].$detail;
            }
        }

        if ($pendingRows->isNotEmpty()) {
            $lines[] = '';
            $lines[] = 'Actividades pendientes:';

            $studentIds = $pendingRows->pluck('student_id')->filter()->unique()->values()->all();
            $studentNames = User::query()
                ->whereIn('id', Student::query()->whereIn('id', $studentIds)->pluck('user_id'))
                ->get(['id', 'name', 'lastname'])
                ->map(fn (User $user): string => trim($user->lastname.' '.$user->name));
            $subjectNames = Subject::query()
                ->whereIn('id', $pendingRows->pluck('subject_id')->filter()->unique())
                ->pluck('subject_name', 'id');

            $grouped = [];
            foreach ($pendingRows as $item) {
                $grouped[$item->student_id][] = $item;
            }

            foreach ($grouped as $studentId => $items) {
                $studentName = $studentNames[$studentId] ?? 'Estudiante';
                $lines[] = '- '.$studentName.': '.count($items).' tarea(s) pendiente(s)';

                foreach ($items as $item) {
                    $subject = $subjectNames[$item->subject_id] ?? null;
                    $lines[] = '   · '.($subject !== null && $subject !== '' ? $subject.': ' : '').$item->description;
                }
            }
        }

        $lines[] = '';
        $lines[] = 'Este resumen se envía automáticamente según la configuración del docente.';

        return implode("\n", $lines);
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return Collection<int, User>
     */
    public function representativesForStudents(array $studentIds): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        return User::query()
            ->whereIn('id', Representative::query()->whereIn('student_id', $studentIds)->pluck('user_id'))
            ->get();
    }

    public function destinationFor(string $channel, User $user): ?string
    {
        return match ($channel) {
            ChannelConfiguration::CHANNEL_EMAIL => filled($user->email) ? $user->email : null,
            ChannelConfiguration::CHANNEL_WHATSAPP => $this->waMeLinks->normalizePhone($user->cellphone ?? $user->phone),
            ChannelConfiguration::CHANNEL_TELEGRAM => filled($user->telegram_chat_id) ? trim((string) $user->telegram_chat_id) : null,
            default => null,
        };
    }

    /**
     * @param  array<int, int>  $ids
     */
    private function markPendingsNotified(array $ids): void
    {
        if ($ids === []) {
            return;
        }

        HomeworkPending::query()
            ->whereIn('id', $ids)
            ->whereNull('notified_at')
            ->update(['notified_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $candidate
     * @param  array<string, mixed>  $current
     */
    private function isWorse(array $candidate, array $current): bool
    {
        if ($candidate['average'] !== null && $current['average'] !== null) {
            return (float) $candidate['average'] < (float) $current['average'];
        }

        return $candidate['detected_label'] === 'B-' && $current['detected_label'] !== 'B-';
    }

    private function currentTrimesterId(int $yearId): ?int
    {
        return AcademicPeriod::query()
            ->where('year_id', $yearId)
            ->where('status', 1)
            ->whereDate('start_date', '<=', today())
            ->whereDate('end_date', '>=', today())
            ->orderBy('start_date')
            ->value('id')
            ?? AcademicPeriod::query()
                ->where('year_id', $yearId)
                ->where('status', 1)
                ->latest('start_date')
                ->value('id');
    }
}
