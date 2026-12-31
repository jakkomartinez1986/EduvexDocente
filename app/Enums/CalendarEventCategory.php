<?php

declare(strict_types=1);

namespace App\Enums;

enum CalendarEventCategory: string
{
    case Academic = 'academic';
    case Exam = 'exam';
    case Project = 'project';
    case TechnicalProject = 'technical_project';
    case Fair = 'fair';
    case InstitutionalHoliday = 'institutional_holiday';
    case PublicHoliday = 'public_holiday';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Academic => 'Académica',
            self::Exam => 'Exámenes',
            self::Project => 'Proyectos',
            self::TechnicalProject => 'Proyecto técnico',
            self::Fair => 'Feria distrital',
            self::InstitutionalHoliday => 'Fiesta institucional',
            self::PublicHoliday => 'Feriado',
            self::Other => 'Otro',
        };
    }

    public function chipClasses(): string
    {
        return match ($this) {
            self::Academic => 'bg-blue-50 text-blue-700 border-blue-200 dark:bg-blue-950/60 dark:text-blue-200 dark:border-blue-800',
            self::Exam => 'bg-violet-50 text-violet-700 border-violet-200 dark:bg-violet-950/60 dark:text-violet-200 dark:border-violet-800',
            self::Project => 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/60 dark:text-emerald-200 dark:border-emerald-800',
            self::TechnicalProject => 'bg-teal-50 text-teal-700 border-teal-200 dark:bg-teal-950/60 dark:text-teal-200 dark:border-teal-800',
            self::Fair => 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/60 dark:text-amber-200 dark:border-amber-800',
            self::InstitutionalHoliday => 'bg-pink-50 text-pink-700 border-pink-200 dark:bg-pink-950/60 dark:text-pink-200 dark:border-pink-800',
            self::PublicHoliday => 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/60 dark:text-rose-200 dark:border-rose-800',
            self::Other => 'bg-zinc-100 text-zinc-700 border-zinc-200 dark:bg-zinc-800 dark:text-zinc-200 dark:border-zinc-700',
        };
    }

    public function dotClass(): string
    {
        return match ($this) {
            self::Academic => 'bg-blue-500',
            self::Exam => 'bg-violet-500',
            self::Project => 'bg-emerald-500',
            self::TechnicalProject => 'bg-teal-500',
            self::Fair => 'bg-amber-500',
            self::InstitutionalHoliday => 'bg-pink-500',
            self::PublicHoliday => 'bg-rose-500',
            self::Other => 'bg-zinc-500',
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Academic => 'academic-cap',
            self::Exam => 'clipboard-document-check',
            self::Project => 'folder-open',
            self::TechnicalProject => 'wrench-screwdriver',
            self::Fair => 'building-storefront',
            self::InstitutionalHoliday => 'sparkles',
            self::PublicHoliday => 'sun',
            self::Other => 'tag',
        };
    }

    public function isHolidayLike(): bool
    {
        return in_array($this, [self::InstitutionalHoliday, self::PublicHoliday], true);
    }

    /**
     * Opciones value => label para selectores de la interfaz.
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->label();
        }

        return $options;
    }

    public static function fromInput(string $raw): ?self
    {
        $folded = self::fold($raw);

        foreach (self::cases() as $case) {
            if (in_array($folded, [
                self::fold($case->value),
                self::fold(str_replace('_', ' ', $case->value)),
                self::fold($case->label()),
                self::fold($case->name),
            ], true)) {
                return $case;
            }
        }

        return match ($folded) {
            'feriados', 'holiday', 'public holiday' => self::PublicHoliday,
            'proyecto', 'projects' => self::Project,
            'proyecto tecnico', 'tecnico' => self::TechnicalProject,
            'feria' => self::Fair,
            'fiesta', 'aniversario', 'institucional' => self::InstitutionalHoliday,
            'evaluacion', 'examen', 'pruebas', 'prueba' => self::Exam,
            'clases', 'clase', 'academico' => self::Academic,
            default => null,
        };
    }

    private static function fold(string $value): string
    {
        $value = strtr($value, [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n',
            'Á' => 'a', 'É' => 'e', 'Í' => 'i', 'Ó' => 'o', 'Ú' => 'u', 'Ñ' => 'n',
        ]);

        return mb_strtolower(trim($value));
    }
}
