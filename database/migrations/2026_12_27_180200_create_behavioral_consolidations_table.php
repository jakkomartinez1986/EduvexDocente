<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('behavioral_consolidations')) {
            Schema::create('behavioral_consolidations', function (Blueprint $table) {
                $table->id();
                $table->foreignId('year_id')->constrained('scolar_years')->cascadeOnDelete();
                $table->foreignId('trimester_id')->nullable()->constrained('academic_periods')->nullOnDelete();
                $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
                $table->foreignId('setting_id')->nullable()->constrained('behavioral_evaluation_settings')->nullOnDelete();
                $table->unsignedInteger('setting_version')->default(0);
                $table->string('support_letter', 4)->nullable();
                $table->string('behavior_description', 500)->nullable();
                $table->boolean('is_ambiguous')->default(false);
                $table->string('source_hash', 64);
                $table->unsignedInteger('version')->default(1);
                $table->string('reason', 120)->nullable();
                $table->boolean('closed_under_lock')->default(false);
                $table->foreignId('triggered_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->unique(['year_id', 'trimester_id', 'student_id', 'version'], 'behavioral_consolidations_version_unique');
                $table->index(['year_id', 'trimester_id', 'student_id'], 'behavioral_consolidations_lookup_index');
            });

            return;
        }

        Schema::table('behavioral_consolidations', function (Blueprint $table) {
            if (! Schema::hasIndex('behavioral_consolidations', ['year_id', 'trimester_id', 'student_id', 'version'], 'unique')) {
                $table->unique(['year_id', 'trimester_id', 'student_id', 'version'], 'behavioral_consolidations_version_unique');
            }

            if (! Schema::hasIndex('behavioral_consolidations', ['year_id', 'trimester_id', 'student_id'])) {
                $table->index(['year_id', 'trimester_id', 'student_id'], 'behavioral_consolidations_lookup_index');
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('behavioral_consolidations');
    }
};
