<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('behavioral_evaluation_settings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_id')->constrained('scolar_years')->cascadeOnDelete();
            $table->unsignedInteger('version')->default(1);
            $table->string('status', 20)->default('published');
            $table->boolean('is_active')->default(true);
            $table->foreignId('emotional_skill_id')->constrained('integral_classroom_support_indicators')->cascadeOnDelete();
            $table->json('selected_social_skill_ids');
            $table->json('thresholds');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('frozen_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['year_id', 'version']);
            $table->index(['year_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('behavioral_evaluation_settings');
    }
};
