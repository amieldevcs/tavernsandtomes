<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\EquipmentSlot;
use App\Enums\Coin;
use App\Enums\LedgerType;
use App\Http\Controllers\Controller;
use App\Http\Resources\OwnedItemResource;
use App\Models\Campaign;
use App\Models\Character;
use App\Models\OwnedItem;
use App\Services\Inventory\CampaignCatalog;
use App\Services\Inventory\Coins;
use App\Services\Inventory\Inventory;
use App\Services\Inventory\ItemTags;
use App\Services\Inventory\Limits;
use App\Services\Inventory\LogEffects;
use App\Services\Inventory\Purse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The items of the party and its characters.
 *
 * Reading: every member. Wearing, attuning and using up: also the character's own player.
 * Moving, editing and removing: admin, story writer and DM. Adding and selling by hand: only admin
 * and story writer.
 *
 * Changes answer 204: one change can touch several rows (a new helmet puts the old one back in
 * the bag), so the web app reloads the list or sheet it is showing.
 */
class InventoryController extends Controller
{
    public function __construct(private readonly Inventory $inventory, private readonly Purse $purse) {}

    // GET /campaigns/{campaign}/inventory - everything at once; the web app searches and filters.
    public function index(Campaign $campaign): JsonResponse
    {
        Gate::authorize('view', $campaign);

        $characters = $campaign->characters()->orderBy('character_name')->get();
        $items = OwnedItem::with(OwnedItem::DETAILS)
            ->where(fn ($q) => $q->where('campaign_id', $campaign->campaign_id)
                ->orWhereIn('character_id', $characters->modelKeys()))
            ->get()->sortBy(fn (OwnedItem $o) => mb_strtolower($o->name()))->values();

        return response()->json(['data' => [
            'items' => OwnedItemResource::collection($items),
            'characters' => $characters->map(fn (Character $c) => [
                'id' => $c->id,
                'user_id' => $c->user_id,
                'name' => $c->character_name,
                'picture_url' => $c->profile_picture_path ? Storage::disk('public')->url($c->profile_picture_path) : null,
                'money_cp' => $c->money_cp,
                'coins' => Coins::all($c->coins()),
            ]),
            'party_money_cp' => $campaign->moneyCp(),
            'party_coins' => Coins::all($campaign->coins()),
            'limits' => Limits::all(),
            'suggested_tags' => ItemTags::SUGGESTED,
        ]]);
    }

    // POST /campaigns/{campaign}/inventory - add by hand, outside the session log.
    public function store(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('addItems', $campaign);
        $data = $request->validate([
            // From the compendium, or a name: an unknown one becomes a homebrew item.
            'item_id' => ['nullable', 'integer', 'required_without:name'],
            'name' => ['nullable', 'string', 'max:150'],
            'is_magical' => ['sometimes', 'boolean'],
            'requires_attunement' => ['sometimes', 'boolean'],
            'magic_type_id' => ['nullable', 'integer'],
            'quantity' => ['required', 'integer', 'between:1,100000'],
            'character_id' => ['nullable', 'integer'],
            ...$this->detailRules(),
        ]);

        $owned = DB::transaction(function () use ($campaign, $data): OwnedItem {
            $this->inventory->lock($campaign);
            $catalog = new CampaignCatalog($campaign);
            $item = $catalog->resolve($data);
            $type = $catalog->resolveMagicType($data['magic_type_id'] ?? null, $item);

            return $this->inventory->add(
                $this->ownerIn($campaign, $data['character_id'] ?? null),
                ['item_id' => $item->item_id, 'magic_type_id' => $type?->item_id] + $data,
                $data['quantity'],
            );
        });

        return (new OwnedItemResource($owned->load(OwnedItem::DETAILS)))->response()->setStatusCode(Response::HTTP_CREATED);
    }

    // PATCH /inventory/{owned_item} - this copy only. What the item IS: CompendiumController.
    public function update(Request $request, OwnedItem $ownedItem): Response
    {
        $this->authorizeManager($ownedItem);
        $data = $request->validate([
            'quantity' => ['sometimes', 'integer', 'between:1,100000'],
            ...$this->detailRules(),
        ]);
        if (array_key_exists('tags', $data)) {
            $data['tags'] = ItemTags::clean($data['tags']);
        }
        if ($ownedItem->isEquipped() && ($data['quantity'] ?? $ownedItem->quantity) > $ownedItem->quantity) {
            throw ValidationException::withMessages(['quantity' => 'Unequip it first to add more.']);
        }

        return $this->change($ownedItem, fn (OwnedItem $o) => $o->update($data));
    }

    public function destroy(OwnedItem $ownedItem): Response
    {
        $this->authorizeManager($ownedItem);

        return $this->change($ownedItem, fn (OwnedItem $o) => $o->delete());
    }

    // PUT /inventory/{owned_item}/slot   body: {"slot": "ring"}, null = back in the bag,
    // "auto" = the place it belongs.
    public function slot(Request $request, OwnedItem $ownedItem): Response
    {
        $this->authorizeWearer($ownedItem);
        $slot = $request->validate([
            'slot' => ['present', 'nullable', Rule::in(['auto', ...array_column(EquipmentSlot::cases(), 'value')])],
        ])['slot'];

        // No check on proficiency: the rules allow wearing it, only with penalties. The sheet warns.
        return $this->change($ownedItem, fn (OwnedItem $o) => $slot === null
            ? $this->inventory->unequip($o)
            : $this->inventory->equip($o, EquipmentSlot::tryFrom($slot)));
    }

    // PUT /inventory/{owned_item}/attunement   body: {"is_attuned": true}
    public function attune(Request $request, OwnedItem $ownedItem): Response
    {
        $this->authorizeWearer($ownedItem);
        $attuned = $request->validate(['is_attuned' => ['required', 'boolean']])['is_attuned'];

        return $this->change($ownedItem, fn (OwnedItem $o) => $this->inventory->attune($o, (bool) $attuned));
    }

    // POST /inventory/{owned_item}/use - drink the potion, eat the ration, shoot the arrow.
    public function use(Request $request, OwnedItem $ownedItem): Response
    {
        $this->authorizeWearer($ownedItem);
        $quantity = $request->validate(['quantity' => ['sometimes', 'integer', 'min:1']])['quantity'] ?? 1;

        if (! array_intersect(['consumable', 'ammunition'], $ownedItem->allTags())) {
            throw ValidationException::withMessages(['item' => "{$ownedItem->name()} isn't a consumable."]);
        }

        return $this->change($ownedItem, fn (OwnedItem $o) => $this->inventory->take($o, $quantity));
    }

    // POST /inventory/{owned_item}/move   body: {"character_id": 3 (null = the party), "quantity": 1}
    public function move(Request $request, OwnedItem $ownedItem): Response
    {
        $this->authorizeManager($ownedItem);
        $data = $request->validate([
            'character_id' => ['present', 'nullable', 'integer'],
            'quantity' => ['required', 'integer', 'min:1'],
        ]);
        $campaign = $this->campaignOf($ownedItem);

        return $this->change($ownedItem, fn (OwnedItem $o) => $this->inventory
            ->move($o, $data['quantity'], $this->ownerIn($campaign, $data['character_id'])));
    }

    // POST /inventory/{owned_item}/sell   body: {"quantity": 1, "amount_cp": 5000 (for all of them)}
    public function sell(Request $request, OwnedItem $ownedItem): Response
    {
        Gate::authorize('manageLedger', $this->campaignOf($ownedItem)); // it brings in money
        $data = $request->validate([
            'quantity' => ['required', 'integer', 'min:1'],
            'amount_cp' => ['required', 'integer', 'min:0', 'max:100000000000'],
            'coin' => ['nullable', Rule::enum(Coin::class)],
            'session_id' => ['nullable', 'string'],
            'to_character_id' => ['nullable', 'integer'], // whose purse; null = the party's
        ]);
        $campaign = $this->campaignOf($ownedItem);
        $session = LedgerController::sessionFor($campaign, $data['session_id'] ?? null);

        return $this->change($ownedItem, function (OwnedItem $o) use ($data, $campaign, $session): void {
            $items = LogEffects::itemList([['name' => $o->name(), 'quantity' => $data['quantity']]]);
            $this->inventory->take($o, $data['quantity']);
            if ($data['amount_cp']) {
                $this->purse->change($this->ownerIn($campaign, $data['to_character_id'] ?? null), $data['amount_cp'], [
                    'type' => LedgerType::Sold, 'items' => $items, 'session_id' => $session?->session_id,
                ], Coin::from($data['coin'] ?? 'gp'));
            }
        });
    }

    // ---- Shared -------------------------------------------------------------------------------

    /** @return array<string, array<int, mixed>> */
    private function detailRules(): array
    {
        return [
            'bonus' => ['sometimes', 'integer', 'between:0,3'],
            'value_cp' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100000000000'],
            'tags' => ['sometimes', 'nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'max:30'],
            'note' => ['sometimes', 'nullable', 'string', 'max:1000'],
        ];
    }

    // Runs the change alone, on a fresh copy: somebody else may just have used the last one.
    private function change(OwnedItem $item, \Closure $change): Response
    {
        DB::transaction(function () use ($item, $change): void {
            $this->inventory->lock($item->owner());
            $change(OwnedItem::with(OwnedItem::DETAILS)->findOrFail($item->id));
        });

        return response()->noContent();
    }

    private function campaignOf(OwnedItem $item): Campaign
    {
        return $item->campaign ?? $item->character->campaign ?? abort(Response::HTTP_NOT_FOUND);
    }

    private function ownerIn(Campaign $campaign, ?int $characterId): Campaign|Character
    {
        return $characterId === null ? $campaign : ($campaign->characters()->find($characterId)
            ?? throw ValidationException::withMessages(['character_id' => 'That character is not in this campaign.']));
    }

    private function authorizeManager(OwnedItem $item): void
    {
        Gate::authorize('manageInventory', $this->campaignOf($item));
    }

    private function authorizeWearer(OwnedItem $item): void
    {
        $item->character
            ? Gate::authorize('manageItems', $item->character)
            : $this->authorizeManager($item);
    }
}
