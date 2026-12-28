<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

it('adds missing indexes when retrying a partially created behavioral consolidations table', function (): void {
    Schema::dropIfExists('behavioral_consolidations');
    Schema::create('behavioral_consolidations', function (Blueprint $table): void {
        $table->id();
        $table->foreignId('year_id');
        $table->foreignId('trimester_id')->nullable();
        $table->foreignId('student_id');
        $table->foreignId('setting_id')->nullable();
        $table->unsignedInteger('setting_version')->default(0);
        $table->string('support_letter', 4)->nullable();
        $table->string('behavior_description', 500)->nullable();
        $table->boolean('is_ambiguous')->default(false);
        $table->string('source_hash', 64);
        $table->unsignedInteger('version')->default(1);
        $table->string('reason', 120)->nullable();
        $table->boolean('closed_under_lock')->default(false);
        $table->foreignId('triggered_by')->nullable();
        $table->timestamps();
    });

    $migration = require database_path('migrations/2026_12_27_180200_create_behavioral_consolidations_table.php');
    $migration->up();
    $migration->up();

    expect(Schema::hasIndex('behavioral_consolidations', 'behavioral_consolidations_version_unique', 'unique'))->toBeTrue()
        ->and(Schema::hasIndex('behavioral_consolidations', 'behavioral_consolidations_lookup_index'))->toBeTrue();
});

it('uses MySQL-safe explicit names for the behavioral consolidations indexes', function (): void {
    $migration = file_get_contents(database_path('migrations/2026_12_27_180200_create_behavioral_consolidations_table.php'));

    preg_match_all("/->unique\(\[[^\]]+\], '([^']+)'\)/", $migration, $uniqueMatches);
    preg_match_all("/->index\(\[[^\]]+\], '([^']+)'\)/", $migration, $indexMatches);

    $names = [...$uniqueMatches[1], ...$indexMatches[1]];

    expect($names)->toContain('behavioral_consolidations_version_unique', 'behavioral_consolidations_lookup_index')
        ->and(collect($names)->every(fn (string $name): bool => strlen($name) <= 64))->toBeTrue();
});
