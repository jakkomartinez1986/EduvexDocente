<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'student_intake_submissions';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            $this->restoreMissingForeignKeys();

            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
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
            $table->foreignId('matched_representative_user_id')->nullable();
            $table->foreign('matched_representative_user_id', 'intake_submissions_rep_user_fk')
                ->references('id')
                ->on('users')
                ->nullOnDelete();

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

    private function restoreMissingForeignKeys(): void
    {
        $foreignColumns = collect(Schema::getForeignKeys(self::TABLE))
            ->flatMap(fn (array $foreignKey): array => $foreignKey['columns'])
            ->all();

        /** @var array<int, array{column: string, table: string, name: string, on_delete: 'cascade'|'null'}> $foreignKeys */
        $foreignKeys = [
            ['column' => 'student_intake_link_id', 'table' => 'student_intake_links', 'name' => 'intake_submissions_link_fk', 'on_delete' => 'cascade'],
            ['column' => 'grade_id', 'table' => 'grades', 'name' => 'intake_submissions_grade_fk', 'on_delete' => 'cascade'],
            ['column' => 'year_id', 'table' => 'scolar_years', 'name' => 'intake_submissions_year_fk', 'on_delete' => 'cascade'],
            ['column' => 'matched_student_id', 'table' => 'students', 'name' => 'intake_submissions_student_fk', 'on_delete' => 'null'],
            ['column' => 'matched_student_user_id', 'table' => 'users', 'name' => 'intake_submissions_student_user_fk', 'on_delete' => 'null'],
            ['column' => 'matched_representative_id', 'table' => 'representatives', 'name' => 'intake_submissions_rep_fk', 'on_delete' => 'null'],
            ['column' => 'matched_representative_user_id', 'table' => 'users', 'name' => 'intake_submissions_rep_user_fk', 'on_delete' => 'null'],
            ['column' => 'reviewed_by', 'table' => 'users', 'name' => 'intake_submissions_reviewer_fk', 'on_delete' => 'null'],
        ];

        foreach ($foreignKeys as $foreignKey) {
            if (in_array($foreignKey['column'], $foreignColumns, true)) {
                continue;
            }

            Schema::table(self::TABLE, function (Blueprint $table) use ($foreignKey): void {
                $constraint = $table->foreign($foreignKey['column'], $foreignKey['name'])
                    ->references('id')
                    ->on($foreignKey['table']);

                if ($foreignKey['on_delete'] === 'cascade') {
                    $constraint->cascadeOnDelete();
                } else {
                    $constraint->nullOnDelete();
                }
            });

            $foreignColumns[] = $foreignKey['column'];
        }
    }

    public function down(): void
    {
        Schema::dropIfExists(self::TABLE);
    }
};
