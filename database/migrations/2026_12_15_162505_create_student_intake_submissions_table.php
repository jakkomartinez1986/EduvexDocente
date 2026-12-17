<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_intake_submissions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('student_intake_link_id')->constrained('student_intake_links')->cascadeOnDelete();
            $table->foreignId('grade_id')->constrained('grades')->cascadeOnDelete();
            $table->foreignId('year_id')->constrained('scolar_years')->cascadeOnDelete();
            $table->string('type', 30); // student | representative
            $table->string('status', 20)->default('pending'); // pending | approved | rejected
            $table->string('action', 20)->default('create'); // create | update

            $table->string('student_dni', 20)->nullable();
            $table->date('student_birth_date')->nullable();
            $table->foreignId('matched_student_id')->nullable()->constrained('students')->nullOnDelete();
            $table->foreignId('matched_student_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('representative_dni', 20)->nullable();
            $table->foreignId('matched_representative_id')->nullable()->constrained('representatives')->nullOnDelete();
            $table->foreignId('matched_representative_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->json('payload');
            $table->json('diff')->nullable();
            $table->boolean('consent_accepted')->default(false);
            $table->string('consent_version', 50)->nullable();
            $table->timestamp('consent_accepted_at')->nullable();
            $table->string('consent_ip', 45)->nullable();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('review_notes')->nullable();
            $table->string('applied_action', 20)->nullable(); // created | updated
            $table->timestamps();

            $table->index(['grade_id', 'year_id', 'status']);
            $table->index(['type', 'status']);
            $table->index(['student_dni', 'status']);
            $table->index(['representative_dni', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_intake_submissions');
    }
};
