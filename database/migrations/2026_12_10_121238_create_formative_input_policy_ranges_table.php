<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('formative_input_policy_ranges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('formative_input_policy_id')
                ->constrained('formative_input_policies')
                ->cascadeOnDelete();
            $table->unsignedSmallInteger('min_weekly_hours');
            $table->unsignedSmallInteger('max_weekly_hours')->nullable();
            $table->unsignedSmallInteger('min_formative_inputs');
            $table->timestamps();

            $table->unique(['formative_input_policy_id', 'min_weekly_hours', 'max_weekly_hours'], 'fipr_policy_hours_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('formative_input_policy_ranges');
    }
};
