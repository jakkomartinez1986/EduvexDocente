<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

it('repairs foreign keys when retrying a partially created reinforcement alerts table', function (): void {
    Schema::dropIfExists('reinforcement_alert_students');
    Schema::create('reinforcement_alert_students', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('reinforcement_alert_id');
        $table->foreignId('student_id');
        $table->foreignId('academic_notification_id')->nullable();
        $table->foreignId('incident_report_id')->nullable();
        $table->foreignId('incident_commitment_letter_id')->nullable();
        $table->foreignId('incident_intervention_id')->nullable();
    });

    $migration = require database_path('migrations/2026_12_15_165054_create_reinforcement_alert_students_table.php');
    $migration->up();

    $foreignColumns = collect(Schema::getForeignKeys('reinforcement_alert_students'))
        ->flatMap(fn (array $foreignKey): array => $foreignKey['columns']);

    expect($foreignColumns)->toContain(
        'reinforcement_alert_id',
        'student_id',
        'academic_notification_id',
        'incident_report_id',
        'incident_commitment_letter_id',
        'incident_intervention_id',
    );
});

it('uses a MySQL-safe explicit name for the commitment letter foreign key', function (): void {
    $migration = file_get_contents(database_path('migrations/2026_12_15_165054_create_reinforcement_alert_students_table.php'));

    preg_match(
        "/foreign\\('incident_commitment_letter_id', '([^']+)'\\)/",
        $migration,
        $matches,
    );

    expect($matches[1] ?? null)->not->toBeNull()
        ->and(strlen($matches[1]))->toBeLessThanOrEqual(64);
});
