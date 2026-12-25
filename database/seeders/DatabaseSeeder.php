<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;


class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // User::factory(10)->create();

        // User::factory()->create([
        //     'name' => 'Test User',
        //     'email' => 'test@example.com',
        // ]);

        $this->call([
            // Rules reference data first: it's needed in every environment (not only local),
            // and later seeders (e.g. test characters) may point at classes and races.
            SrdSeeder::class,
            // Our own CSV rules data, after the SRD so it can add to it and correct it.
            RulesCsvSeeder::class,
            DevUserSeeder::class,
            TestCampaignsSeeder::class,
            // Needs the user and campaign from the two above.
            DevCharacterSeeder::class,
        ]);
    }
}
