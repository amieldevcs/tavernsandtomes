<?php

declare(strict_types=1);

namespace Database\Factories\Rules;

use App\Models\Rules\DndClass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Lets tests make a class without running the whole SRD seed.
 *
 * @extends Factory<DndClass>
 */
class DndClassFactory extends Factory
{
    protected $model = DndClass::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' Class';

        return [
            'ruleset' => '2014',
            'slug' => str($name)->slug(),
            'class_name' => $name,
            'hit_die' => 8,
            'subclass_level' => 3,
            'caster_type' => 'none',
        ];
    }
}
