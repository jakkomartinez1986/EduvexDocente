<?php

declare(strict_types=1);

namespace Database\Factories\Setting\YearSettings;

use App\Enums\CalendarEventCategory;
use App\Models\Setting\YearSettings\AcademicPeriod;
use App\Models\Setting\YearSettings\CalendarEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CalendarEvent>
 */
class CalendarEventFactory extends Factory
{
    protected $model = CalendarEvent::class;

    public function definition(): array
    {
        $start = $this->faker->dateTimeBetween('now', '+3 months');

        return [
            'year_id' => ScolarYearFactory::new(),
            'trimester_id' => null,
            'title' => $this->faker->randomElement([
                'Jornada académica de integración',
                'Evaluaciones bimestrales',
                'Presentación de proyectos integradores',
                'Feria de ciencias y tecnología',
                'Aniversario institucional',
            ]),
            'category' => $this->faker->randomElement(CalendarEventCategory::cases())->value,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $start->format('Y-m-d'),
            'description' => null,
            'location' => null,
            'is_non_working' => false,
        ];
    }

    public function category(CalendarEventCategory $category): static
    {
        return $this->state(fn (): array => [
            'category' => $category->value,
            'is_non_working' => $category === CalendarEventCategory::PublicHoliday,
        ]);
    }

    public function nonWorking(): static
    {
        return $this->state(fn (): array => [
            'is_non_working' => true,
        ]);
    }

    public function forPeriod(AcademicPeriod $period): static
    {
        return $this->state(fn (): array => [
            'year_id' => $period->year_id,
            'trimester_id' => $period->id,
            'start_date' => CarbonImmutable::parse($period->start_date)->addDays(5)->toDateString(),
            'end_date' => CarbonImmutable::parse($period->start_date)->addDays(5)->toDateString(),
        ]);
    }
}
