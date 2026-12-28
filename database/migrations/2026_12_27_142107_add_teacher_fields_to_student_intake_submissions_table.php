<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('student_intake_submissions', function (Blueprint $table): void {
            $table->string('teacher_dni', 20)->nullable()->after('representative_dni');
            $table->foreignId('matched_teacher_id')->nullable()->after('matched_representative_user_id')->constrained('teachers')->nullOnDelete();
            $table->foreignId('matched_teacher_user_id')->nullable()->after('matched_teacher_id')->constrained('users')->nullOnDelete();
            $table->index(['teacher_dni', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('student_intake_submissions', function (Blueprint $table): void {
            $table->dropIndex(['teacher_dni', 'status']);
            $table->dropConstrainedForeignId('matched_teacher_user_id');
            $table->dropConstrainedForeignId('matched_teacher_id');
            $table->dropColumn('teacher_dni');
        });
    }
};
