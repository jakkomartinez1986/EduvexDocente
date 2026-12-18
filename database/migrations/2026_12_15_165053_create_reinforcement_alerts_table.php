<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reinforcement_alerts', function (Blueprint $table): void {
            $table->id();
            $table->string('type', 20); // individual | group
            $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained('subjects')->nullOnDelete();
            $table->foreignId('year_id')->constrained('scolar_years')->cascadeOnDelete();
            $table->foreignId('trimester_id')->nullable()->constrained('academic_periods')->nullOnDelete();
            $table->foreignId('teacher_id')->constrained('teachers')->cascadeOnDelete();
            $table->string('status', 20)->default('draft');
            $table->json('situations')->nullable();
            $table->string('reinforcement_type', 100)->nullable();
            $table->date('start_date')->nullable();
            $table->date('end_date')->nullable();
            $table->json('inputs')->nullable();
            $table->string('reviewer_name')->nullable();
            $table->string('reviewer_role')->nullable();
            $table->text('description')->nullable();
            $table->timestamps();

            $table->index(['grade_id', 'subject_id', 'year_id', 'trimester_id'], 'reinforcement_alerts_context_idx');
            $table->index(['teacher_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reinforcement_alerts');
    }
};
