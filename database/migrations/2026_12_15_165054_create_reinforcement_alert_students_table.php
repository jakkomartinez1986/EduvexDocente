<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reinforcement_alert_students', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reinforcement_alert_id')->constrained('reinforcement_alerts')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('detected_average', 5, 2)->nullable();
            $table->string('detected_label', 20)->nullable();
            $table->string('status', 20)->default('pending'); // pending | notified | closed
            $table->json('individual_plan')->nullable();
            $table->foreignId('academic_notification_id')->nullable()->constrained('academic_notifications')->nullOnDelete();
            $table->foreignId('incident_report_id')->nullable()->constrained('incident_reports')->nullOnDelete();
            $table->foreignId('incident_commitment_letter_id')->nullable()->constrained('incident_commitment_letters')->nullOnDelete();
            $table->foreignId('incident_intervention_id')->nullable()->constrained('incident_interventions')->nullOnDelete();
            $table->timestamp('communicated_at')->nullable();
            $table->timestamps();

            $table->unique(['reinforcement_alert_id', 'student_id'], 'reinforcement_alert_student_unique');
            $table->index(['student_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reinforcement_alert_students');
    }
};
