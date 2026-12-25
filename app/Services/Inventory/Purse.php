<?php

declare(strict_types=1);

namespace App\Services\Inventory;

use App\Enums\Coin;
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
 * The party's money is the sum of its entries. A character's is in two columns (it's read on every
 * sheet), which is why nothing else may write money_cp and coins.
 *
 * Money is kept as the coins it came in, see Coins.
 */
class Purse
{
    /**
     * @param  array<string, mixed>  $entry  the other ledger columns: type, description, session_id...
     * @param  Coin  $coin  the coin the amount was named in
     * @return LedgerEntry|null null for a character without a campaign: there is no ledger to write in
     */
    public function change(Campaign|Character $owner, int $copper, array $entry = [], Coin $coin = Coin::Gold): ?LedgerEntry
    {
        if ($copper >= 0) {
            return $this->write($owner, Coins::split($copper, $coin), $entry);
        }
        $have = $owner->coins();
        [$left] = Coins::pay($have, -$copper, $coin);

        return $this->write($owner, Coins::add($left, $have, -1), $entry);
    }

    // Two entries: one out, one in, with the same coins. They're deleted together too.
    /** @param array<string, mixed> $entry */
    public function transfer(Campaign|Character $from, Campaign|Character $to, int $copper, array $entry = [], Coin $coin = Coin::Gold): void
    {
        $entry += ['type' => LedgerType::Transfer, 'transfer_id' => (string) Str::ulid()];
        $have = $from->coins();
        [$left, $handed] = Coins::pay($have, $copper, $coin);
        $this->write($from, Coins::add($left, $have, -1), $entry);
        $this->write($to, $handed, $entry);
        $this->mustCover($from);
    }

    // Other coins of the same worth: 100 silver becomes 10 gold. Nothing is lost or earned.
    /** @param array<string, mixed> $entry */
    public function exchange(Campaign|Character $owner, Coin $from, Coin $to, int $count, array $entry = []): void
    {
        $has = max($owner->coins()[$from->value] ?? 0, 0);
        if ($count > $has) {
            throw ValidationException::withMessages(['count' => "There are only {$has} {$from->value} in this purse."]);
        }
        $worth = $count * $from->copper();
        if ($worth % $to->copper() !== 0) {
            $each = intdiv($to->copper(), $from->copper());
            throw ValidationException::withMessages(['count' => "One {$to->value} costs {$each} {$from->value}, so exchange a multiple of {$each}."]);
        }
        $this->write($owner, [$from->value => -$count, $to->value => intdiv($worth, $to->copper())], ['type' => LedgerType::Exchange] + $entry);
    }

    // Takes an entry back as if it never happened.
    public function undo(LedgerEntry $entry): void
    {
        if ($entry->character_id) {
            $this->fill(Character::lockForUpdate()->findOrFail($entry->character_id), $entry->coins(), -1);
        }
        $entry->delete();
    }

    /**
     * @param  array<string, int>  $coins  + in, - out
     * @param  array<string, mixed>  $entry
     */
    private function write(Campaign|Character $owner, array $coins, array $entry): ?LedgerEntry
    {
        $character = $owner instanceof Character ? $owner : null;
        if ($character) {
            $this->fill(Character::lockForUpdate()->findOrFail($character->id), $coins);
            $character->refresh();
        }

        $campaignId = $owner->campaign_id;
        $copper = Coins::copper($coins);

        return $campaignId === null ? null : LedgerEntry::create([
            'type' => LedgerType::forAmount($copper),
            'entry_date' => now()->toDateString(),
            'created_by' => Auth::id(),
            ...$entry,
            'campaign_id' => $campaignId,
            'character_id' => $character?->id,
            'amount_cp' => $copper,
            'coins' => $coins,
        ]);
    }

    // Both columns at once, so they can't disagree. $character is locked and fresh.
    /** @param array<string, int> $coins */
    private function fill(Character $character, array $coins, int $sign = 1): void
    {
        $now = Coins::settle(Coins::add($character->coins(), $coins, $sign));
        $character->forceFill(['coins' => $now, 'money_cp' => Coins::copper($now)])->save();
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
