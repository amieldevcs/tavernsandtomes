<?php

declare(strict_types=1);

namespace Database\Factories\Rules;

use App\Models\Rules\DndRace;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DndRace>
 */
class DndRaceFactory extends Factory
{
    protected $model = DndRace::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).'folk';

        return [
            'ruleset' => '2014',
            'slug' => str($name)->slug(),
            'race_name' => $name,
            'is_selectable' => true,
        ];
    }

    // A group row (like plain "Dwarf") that players can't pick.
    public function notSelectable(): static
    {
        return $this->state(['is_selectable' => false]);
    }
}
