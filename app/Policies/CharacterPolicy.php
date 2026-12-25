<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Character;
use App\Models\User;

// Laravel finds this policy by name (Character -> CharacterPolicy), no registration needed.
class CharacterPolicy
{
    // The sheet is open to the whole table: the player, and everyone in the same campaign.
    // An unassigned character (no campaign) is visible to its player only.
    public function view(User $user, Character $character): bool
    {
        return $this->owns($user, $character)
            || ($character->campaign?->isMember($user) ?? false);
    }

    // Everyone at the table may look, but only the player changes their own character.
    public function update(User $user, Character $character): bool
    {
        return $this->owns($user, $character);
    }

    // Wear, attune, use up, spend: the player, and whoever runs the campaign's inventory (admin,
    // story writer, DM), who also have to be able to fix mistakes.
    public function manageItems(User $user, Character $character): bool
    {
        return $this->owns($user, $character)
            || ($character->campaign && $user->can('manageInventory', $character->campaign));
    }

    // The diary is private: only the player reads or writes it, not even the DM or an admin.
    public function manageNotes(User $user, Character $character): bool
    {
        return $this->owns($user, $character);
    }

    private function owns(User $user, Character $character): bool
    {
        return $character->user_id === $user->id;
    }
}
