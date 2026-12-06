<?php

namespace Database\Seeders;

use App\Models\Campaign;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class TestCampaignsSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command->warn('CampaignSeeder skipped: APP_ENV is not "local".');

            return;
        }

        // check dev

        // Check if dev is here
        $this->call(DevUserSeeder::class);
        $dev = User::where('email', 'amiel.dev@gmail.com')->firstOrFail();

        //Create three players
        $players = collect(['Amiel', 'Lea', 'Alma'])->map(
            fn (string $name): User => User::updateOrCreate(
                ['email' => strtolower($name) . '@example.test'],
                ['name' => $name, "password" => Hash::make('password')]
            )
        );

        // check campaigns first before running
        $campaign = Campaign::where('campaign_name', 'Lord of the Seeds')->first() ?? new Campaign();

        // Create 2014 campaign sample
        $campaign->forceFill(
            [
                'campaign_name' => 'Lord of the Seeds',
                'ruleset' => '2014',
                'created_by' => $dev->id,
                'assigned_dungeon_master' => $dev->id,
                'campaign_start_date' => date('Y-m-d')
            ]
        )->save();

        // Campaign members
        $campaign->members()->syncWithoutDetaching([
            $dev->id => ['role' => 'player', 'is_admin' => true, 'is_story_writer' => true, 'joined_at' => date('Y-m-d')],
            $players[0]->id => ['role' => 'player', 'joined_at' => date('Y-m-d')],
            $players[1]->id =>['role' => 'player', 'joined_at' => date('Y-m-d')]
        ]);

        $this->command->info("Campaign {$campaign->campaign_id} Seeded");
    }
}
