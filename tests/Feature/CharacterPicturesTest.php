<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Character;
use App\Models\Rules\DndClass;
use App\Models\Rules\DndRace;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

// POST /characters/{character}/pictures
class CharacterPicturesTest extends TestCase
{
    use RefreshDatabase;

    private Character $character;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');

        $player = User::factory()->create();
        Sanctum::actingAs($player);

        Storage::disk('public')->put('characters/1/old.jpg', 'old');
        $this->character = Character::forceCreate([
            'character_name' => "Gor'thar",
            'user_id' => $player->id,
            'race_id' => DndRace::factory()->create()->race_id,
            'alignment' => 'Lawful Good',
            'class_id' => DndClass::factory()->create()->class_id,
            'character_image_path' => 'characters/1/old.jpg',
        ]);
    }

    private function upload(array $files)
    {
        return $this->post("/api/v1/characters/{$this->character->id}/pictures", $files, ['Accept' => 'application/json']);
    }

    public function test_a_new_picture_replaces_the_old_file(): void
    {
        $this->upload(['character_image' => UploadedFile::fake()->image('new.png')])->assertOk();

        $path = $this->character->fresh()->character_image_path;
        $this->assertNotSame('characters/1/old.jpg', $path);
        Storage::disk('public')->assertExists($path);
        Storage::disk('public')->assertMissing('characters/1/old.jpg');
    }

    public function test_sending_one_picture_leaves_the_other_alone(): void
    {
        $url = $this->upload(['profile_picture' => UploadedFile::fake()->image('face.png')])
            ->assertOk()->json('data.profile_picture_url');

        $this->assertNotNull($url);
        $this->assertSame('characters/1/old.jpg', $this->character->fresh()->character_image_path);
        Storage::disk('public')->assertExists('characters/1/old.jpg');
    }

    public function test_no_picture_or_a_wrong_file_is_refused(): void
    {
        $this->upload([])->assertUnprocessable();
        $this->upload(['character_image' => UploadedFile::fake()->create('notes.pdf', 10, 'application/pdf')])
            ->assertUnprocessable()->assertJsonValidationErrors('character_image');
        Storage::disk('public')->assertExists('characters/1/old.jpg');
    }

    public function test_only_the_player_may_change_them(): void
    {
        Sanctum::actingAs(User::factory()->create());
        $this->upload(['character_image' => UploadedFile::fake()->image('new.png')])->assertForbidden();
    }
}
