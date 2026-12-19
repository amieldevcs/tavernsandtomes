<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Character;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// The campaign payload tells each user whether THEY have a character in it,
// which drives the "create your character" panel in the web app.
class CampaignCharacterTest extends TestCase
{
    use RefreshDatabase;

    private function campaignFor(User $admin): string
    {
        Sanctum::actingAs($admin);

        return $this->postJson('/api/v1/campaigns', ['campaign_name' => 'Lord of the Seeds', 'description' => 'A test campaign.'])
            ->assertCreated()
            ->json('data.campaign_id');
    }

    private function characterFor(User $user, ?string $campaignId): Character
    {
        return Character::create([
            'character_name' => "Gor'thar",
            'user_id' => $user->id,
            'campaign_id' => $campaignId,
            'race' => 'Half-Orc',
            'alignment' => 'Chaotic Good',
            'character_biography' => 'Raised by wolves.',
        ]);
    }

    public function test_my_character_id_is_null_without_a_character(): void
    {
        $this->campaignFor(User::factory()->create());

        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character_id', null);
    }

    public function test_my_character_id_is_the_users_character_in_that_campaign(): void
    {
        $user = User::factory()->create();
        $id = $this->campaignFor($user);
        $character = $this->characterFor($user, $id);

        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character_id', $character->id);
    }

    public function test_other_players_or_other_campaigns_characters_do_not_count(): void
    {
        $admin = User::factory()->create();
        $player = User::factory()->create();
        $id = $this->campaignFor($admin);
        Campaign::findOrFail($id)->addMember($player);

        // The player has a character here, the admin only has an unassigned one.
        $this->characterFor($player, $id);
        $this->characterFor($admin, null);

        Sanctum::actingAs($admin);
        $this->getJson('/api/v1/campaigns/current')
            ->assertOk()
            ->assertJsonPath('data.my_character_id', null);
    }
}
