<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\LedgerType;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\LedgerEntry;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The only way to change money. Every change is an entry in the ledger, so the table can always
 * see where its gold went. Call it inside a transaction.
 *
 * The party's money is the sum of its entries. A character's is a column (it's read on every
 * sheet), which is why nothing else may write money_cp.
 */
class Purse
{
    /**
     * @param  array<string, mixed>  $entry  the other ledger columns: type, description, session_id...
     * @return LedgerEntry|null null for a character without a campaign: there is no ledger to write in
     */
    public function change(Campaign|Character $owner, int $copper, array $entry = []): ?LedgerEntry
    {
        $character = $owner instanceof Character ? $owner : null;
        if ($character) {
            // increment() adds in the database, so two changes at once can't overwrite each other.
            Character::whereKey($character->id)->increment('money_cp', $copper);
            $character->refresh();
        }

        $campaignId = $owner->campaign_id;

        return $campaignId === null ? null : LedgerEntry::create([
            'type' => LedgerType::forAmount($copper),
            'entry_date' => now()->toDateString(),
            'created_by' => Auth::id(),
            ...$entry,
            'campaign_id' => $campaignId,
            'character_id' => $character?->id,
            'amount_cp' => $copper,
        ]);
    }

    // Two entries: one out, one in. They're deleted together too.
    /** @param array<string, mixed> $entry */
    public function transfer(Campaign|Character $from, Campaign|Character $to, int $copper, array $entry = []): void
    {
        $entry += ['type' => LedgerType::Transfer, 'transfer_id' => (string) Str::ulid()];
        $this->change($from, -$copper, $entry);
        $this->change($to, $copper, $entry);
        $this->mustCover($from);
    }

    // Takes an entry back as if it never happened.
    public function undo(LedgerEntry $entry): void
    {
        if ($entry->character_id) {
            Character::whereKey($entry->character_id)->decrement('money_cp', $entry->amount_cp);
        }
        $entry->delete();
    }

    // Call it AFTER the change: the transaction takes everything back when it throws.
    public function mustCover(Campaign|Character $owner, string $field = 'amount'): void
    {
        $left = $owner instanceof Character ? (int) $owner->refresh()->money_cp : $owner->moneyCp();
        if ($left < 0) {
            $name = $owner instanceof Character ? $owner->character_name : 'The party';
            throw ValidationException::withMessages([$field => "{$name} doesn't have enough money for this."]);
        }
    }
}
