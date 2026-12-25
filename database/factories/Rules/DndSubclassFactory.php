<?php

declare(strict_types=1);

namespace Database\Factories\Rules;

use App\Models\Rules\DndClass;
use App\Models\Rules\DndSubclass;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DndSubclass>
 */
class DndSubclassFactory extends Factory
{
    protected $model = DndSubclass::class;

    public function definition(): array
    {
        $name = ucfirst(fake()->unique()->word()).' Path';

        return [
            // A new class unless the test passes one: DndSubclass::factory()->for($class, 'dndClass')
            'class_id' => DndClass::factory(),
            'slug' => str($name)->slug(),
            'subclass_name' => $name,
        ];
    }
}
