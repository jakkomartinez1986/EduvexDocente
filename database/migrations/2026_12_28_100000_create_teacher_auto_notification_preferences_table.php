<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('teacher_auto_notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('teacher_id')->unique()->constrained('teachers')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->string('frequency', 10)->default('weekly');
            $table->json('channels')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->string('last_low_performance_digest', 64)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('teacher_auto_notification_preferences');
    }
};
