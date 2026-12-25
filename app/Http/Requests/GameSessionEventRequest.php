<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Enums\Coin;
use App\Enums\SessionEventType;
use App\Models\GameSession;
use Illuminate\Auth\Access\Response;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;

/**
 * Used by BOTH "append a log line" (POST) and "edit a log line" (PATCH).
 *
 * One class instead of two because the rules are the same; the only difference is
 * that POST needs the core fields and PATCH accepts whatever subset was changed.
 */
class GameSessionEventRequest extends FormRequest
{
    /**
     * The details keys we understand, and the sub-keys each one may contain.
     * Anything not listed here is dropped before saving (see eventData()), so a buggy or
     * malicious client can't turn the jsonb column into a junk drawer.
     */
    private const DETAIL_SHAPE = [
        // success = the skill check's pass (true) / fail (false); null when nobody said.
        'roll' => ['die', 'result', 'modifier', 'purpose', 'success'],
        'spell' => ['name', 'level'],
        'target' => null,
        'destination' => null, // Travel: where the party went
        'recipient' => null,   // Loot "crafted": who received the crafted item
        'damage' => null,
        'status' => null,
        'items_used' => null,
        // Lists of items. loot = comes in, items = goes out (used, sold, gave). What they do to
        // the inventory: App\Services\Inventory\LogEffects.
        'loot' => self::ITEM_KEYS,
        'items' => self::ITEM_KEYS,
        'from_character' => null, // character id; none = the party inventory
        'to_character' => null,
        'gold_delta' => null,
        'gold_coin' => null, // the coin that amount was typed in; none = gold
        'gold_character' => null, // whose purse; none = the party's
        'initiative' => ['name', 'roll', 'modifier'], // list of rows
    ];

    private const ITEM_KEYS = ['name', 'quantity', 'item_id', 'magic_type_id', 'bonus', 'value_cp', 'is_magical', 'requires_attunement'];

    // Keys above whose value is a LIST of objects (we filter each item).
    private const LIST_KEYS = ['loot', 'items', 'initiative'];

    public function session(): GameSession
    {
        return $this->route('game_session');
    }

    // Runs before validation, so an outsider gets 403 and learns nothing from
    // validation messages. Writers = admins, story writers and the DM (see the policy).
    public function authorize(): Response
    {
        // editSession = manageSessions, plus: a finished ("done") session is locked for
        // everyone but campaign admins. inspect() keeps the policy's 403 message.
        return Gate::inspect('editSession', [$this->session()->campaign, $this->session()]);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        // PATCH = partial edit: only validate what was sent.
        $presence = $this->isMethod('PATCH') ? 'sometimes' : 'required';

        return [
            'log_type' => [$presence, Rule::enum(SessionEventType::class)],
            'log_action' => [$presence, 'string', 'max:255'],
            'log_characters' => ['sometimes', 'nullable', 'string', 'max:100'],
            'note' => ['sometimes', 'nullable', 'string', 'max:5000'],
            // unsignedSmallInteger column -> 0..65535
            'round' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:65535'],
            'logged_at' => ['sometimes', 'nullable', 'date'],

            'details' => ['sometimes', 'nullable', 'array'],

            'details.roll' => ['nullable', 'array'],
            'details.roll.die' => ['nullable', Rule::in(['d4', 'd6', 'd8', 'd10', 'd12', 'd20', 'd100'])],
            'details.roll.result' => ['nullable', 'integer', 'min:0', 'max:1000'],
            'details.roll.modifier' => ['nullable', 'integer', 'min:-100', 'max:100'],
            'details.roll.purpose' => ['nullable', 'string', 'max:100'],
            'details.roll.success' => ['nullable', 'boolean'],

            'details.spell' => ['nullable', 'array'],
            'details.spell.name' => ['required_with:details.spell', 'string', 'max:100'],
            'details.spell.level' => ['nullable', 'integer', 'min:0', 'max:9'], // 0 = cantrip

            'details.target' => ['nullable', 'string', 'max:100'],
            // Same length as the location tables' name column (150).
            'details.destination' => ['nullable', 'string', 'max:150'],
            'details.recipient' => ['nullable', 'string', 'max:100'],
            'details.damage' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'details.status' => ['nullable', 'string', 'max:100'],

            'details.items_used' => ['nullable', 'array', 'max:20'],
            'details.items_used.*' => ['string', 'max:100'],

            ...$this->itemRules('loot'),
            ...$this->itemRules('items'),
            'details.from_character' => ['nullable', 'integer'],
            'details.to_character' => ['nullable', 'integer'],

            // + gained / - spent, in gold pieces. Two decimals: 0.1 = a silver, 0.01 = a copper.
            'details.gold_delta' => ['nullable', 'numeric', 'decimal:0,2', 'min:-10000000', 'max:10000000'],
            'details.gold_coin' => ['nullable', Rule::enum(Coin::class)],
            'details.gold_character' => ['nullable', 'integer'],

            'details.initiative' => ['nullable', 'array', 'max:50'],
            'details.initiative.*.name' => ['required', 'string', 'max:100'],
            'details.initiative.*.roll' => ['required', 'integer', 'min:-20', 'max:100'],
            'details.initiative.*.modifier' => ['nullable', 'integer', 'min:-20', 'max:20'],
        ];
    }

    // Whether the ids exist in this campaign is checked by LogEffects, which needs the rows anyway.
    /** @return array<string, array<int, mixed>> */
    private function itemRules(string $key): array
    {
        return [
            "details.{$key}" => ['nullable', 'array', 'max:50'],
            // As long as an item's name can be, with a magic type and +1 around it.
            "details.{$key}.*.name" => ['required', 'string', 'max:150'],
            "details.{$key}.*.quantity" => ['nullable', 'integer', 'min:1', 'max:100000'],
            "details.{$key}.*.item_id" => ['nullable', 'integer'],
            "details.{$key}.*.magic_type_id" => ['nullable', 'integer'],
            "details.{$key}.*.bonus" => ['nullable', 'integer', 'between:0,3'],
            "details.{$key}.*.value_cp" => ['nullable', 'integer', 'min:0', 'max:100000000000'],
            "details.{$key}.*.is_magical" => ['nullable', 'boolean'],
            "details.{$key}.*.requires_attunement" => ['nullable', 'boolean'],
        ];
    }

    /**
     * validated() + a cleaned-up "details".
     *
     * Laravel's validated() returns the WHOLE details array when there is a 'details' =>
     * 'array' rule, unknown keys included. So we rebuild it from the whitelist above.
     * Because PATCH replaces details as a whole, the cleaned array is what gets stored.
     *
     * @return array<string, mixed>
     */
    public function eventData(): array
    {
        $data = $this->validated();

        if (array_key_exists('details', $data)) {
            $data['details'] = $this->cleanDetails($data['details']);
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>|null  $details
     * @return array<string, mixed>|null
     */
    private function cleanDetails(?array $details): ?array
    {
        if ($details === null) {
            return null;
        }

        $clean = [];

        foreach (self::DETAIL_SHAPE as $key => $subKeys) {
            if (! array_key_exists($key, $details) || $details[$key] === null) {
                continue;
            }

            $value = $details[$key];

            if ($subKeys === null) {
                // Scalar (or list of strings for items_used): already validated, keep as is.
                $clean[$key] = $key === 'items_used' ? array_values($value) : $value;
            } elseif (in_array($key, self::LIST_KEYS, true)) {
                // List of objects: keep only known keys on every row.
                $clean[$key] = array_values(array_map(
                    fn (array $row): array => Arr::only($row, $subKeys),
                    $value
                ));
            } else {
                $clean[$key] = Arr::only($value, $subKeys);
            }
        }

        // An empty object is the same as "no details".
        return $clean === [] ? null : $clean;
    }
}
