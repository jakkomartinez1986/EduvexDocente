<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('calendar_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('year_id')->constrained('scolar_years')->cascadeOnDelete();
            $table->foreignId('trimester_id')->nullable()->constrained('academic_periods')->nullOnDelete();
            $table->string('title', 150);
            $table->string('category', 40);
            $table->date('start_date');
            $table->date('end_date');
            $table->text('description')->nullable();
            $table->string('location', 120)->nullable();
            $table->boolean('is_non_working')->default(false);
            $table->timestamps();
            $table->softDeletes();

            $table->index(['year_id', 'start_date', 'end_date'], 'calendar_events_year_range_index');
            $table->index(['year_id', 'category'], 'calendar_events_year_category_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('calendar_events');
    }
};
