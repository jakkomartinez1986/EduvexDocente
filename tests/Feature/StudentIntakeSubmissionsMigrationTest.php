<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

it('repairs foreign keys when retrying a partially created submissions table', function (): void {
    Schema::dropIfExists('student_intake_submissions');
    Schema::create('student_intake_submissions', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('student_intake_link_id');
        $table->foreignId('grade_id');
        $table->foreignId('year_id');
        $table->foreignId('matched_student_id')->nullable();
        $table->foreignId('matched_student_user_id')->nullable();
        $table->foreignId('matched_representative_id')->nullable();
        $table->foreignId('matched_representative_user_id')->nullable();
        $table->foreignId('reviewed_by')->nullable();
    });

    $migration = require database_path('migrations/2026_12_15_162505_create_student_intake_submissions_table.php');
    $migration->up();

    $foreignColumns = collect(Schema::getForeignKeys('student_intake_submissions'))
        ->flatMap(fn (array $foreignKey): array => $foreignKey['columns']);

    expect($foreignColumns)->toContain(
        'student_intake_link_id',
        'grade_id',
        'year_id',
        'matched_student_id',
        'matched_student_user_id',
        'matched_representative_id',
        'matched_representative_user_id',
        'reviewed_by',
    );
});

it('uses a MySQL-safe explicit name for the representative user foreign key', function (): void {
    $migration = file_get_contents(database_path('migrations/2026_12_15_162505_create_student_intake_submissions_table.php'));

    preg_match(
        "/foreign\\('matched_representative_user_id', '([^']+)'\\)/",
        $migration,
        $matches,
    );

    expect($matches[1] ?? null)->not->toBeNull()
        ->and(strlen($matches[1]))->toBeLessThanOrEqual(64);
});
