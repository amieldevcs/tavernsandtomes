<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\LedgerType;
use App\Services\Inventory\Coins;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

// One change of the party's or a character's money. Written by App\Services\Inventory\Purse only.
class LedgerEntry extends Model
{
    use HasUlids;

    protected $primaryKey = 'ledger_entry_id';

    // Nothing in a request fills this model directly; Purse decides every column.
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount_cp' => 'integer', 'coins' => 'array', 'type' => LedgerType::class, 'entry_date' => 'date'];
    }

    // Which coins came in (+) or went out (-). An entry without them is in gold, silver and copper.
    /** @return array<string, int> */
    public function coins(): array
    {
        return $this->coins ?? Coins::split($this->amount_cp);
    }

    public function character(): BelongsTo
    {
        return $this->belongsTo(Character::class);
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(GameSession::class, 'session_id', 'session_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
