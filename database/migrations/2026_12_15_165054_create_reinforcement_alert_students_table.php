<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLE = 'reinforcement_alert_students';

    public function up(): void
    {
        if (Schema::hasTable(self::TABLE)) {
            $this->restoreMissingForeignKeys();

            return;
        }

        Schema::create(self::TABLE, function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reinforcement_alert_id')->constrained('reinforcement_alerts')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->decimal('detected_average', 5, 2)->nullable();
            $table->string('detected_label', 20)->nullable();
            $table->string('status', 20)->default('pending'); // pending | notified | closed
            $table->json('individual_plan')->nullable();
            $table->foreignId('academic_notification_id')->nullable()->constrained('academic_notifications')->nullOnDelete();
            $table->foreignId('incident_report_id')->nullable()->constrained('incident_reports')->nullOnDelete();
            $table->foreignId('incident_commitment_letter_id')->nullable();
            $table->foreign('incident_commitment_letter_id', 'reinforce_alert_students_letter_fk')
                ->references('id')
                ->on('incident_commitment_letters')
                ->nullOnDelete();
            $table->foreignId('incident_intervention_id')->nullable()->constrained('incident_interventions')->nullOnDelete();
            $table->timestamp('communicated_at')->nullable();
            $table->timestamps();

            $table->unique(['reinforcement_alert_id', 'student_id'], 'reinforcement_alert_student_unique');
            $table->index(['student_id', 'status']);
        });
    }

    private function restoreMissingForeignKeys(): void
    {
        $foreignColumns = collect(Schema::getForeignKeys(self::TABLE))
            ->flatMap(fn (array $foreignKey): array => $foreignKey['columns'])
            ->all();

        /** @var array<int, array{column: string, table: string, name: string, on_delete: 'cascade'|'null'}> $foreignKeys */
        $foreignKeys = [
            ['column' => 'reinforcement_alert_id', 'table' => 'reinforcement_alerts', 'name' => 'reinforce_alert_students_alert_fk', 'on_delete' => 'cascade'],
            ['column' => 'student_id', 'table' => 'students', 'name' => 'reinforce_alert_students_student_fk', 'on_delete' => 'cascade'],
            ['column' => 'academic_notification_id', 'table' => 'academic_notifications', 'name' => 'reinforce_alert_students_notification_fk', 'on_delete' => 'null'],
            ['column' => 'incident_report_id', 'table' => 'incident_reports', 'name' => 'reinforce_alert_students_report_fk', 'on_delete' => 'null'],
            ['column' => 'incident_commitment_letter_id', 'table' => 'incident_commitment_letters', 'name' => 'reinforce_alert_students_letter_fk', 'on_delete' => 'null'],
            ['column' => 'incident_intervention_id', 'table' => 'incident_interventions', 'name' => 'reinforce_alert_students_intervention_fk', 'on_delete' => 'null'],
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
