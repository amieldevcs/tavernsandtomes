<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\EquipmentSlot;
use App\Enums\ItemCategory;
use App\Http\Controllers\Controller;
use App\Http\Resources\ItemResource;
use App\Models\Campaign;
use App\Models\Rules\DndDamageType;
use App\Models\Rules\DndItem;
use App\Services\Dnd\ItemBonusRules;
use App\Services\Dnd\ItemImporter;
use App\Services\Inventory\CampaignCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The items a campaign can choose from. Every member reads; admin, story writer and DM change
 * them, for this campaign only (see CampaignCatalog).
 */
class CompendiumController extends Controller
{
    // GET /campaigns/{campaign}/compendium - the whole list for the pickers, so only what those
    // show (about 500 short rows). The details of one item come from show().
    public function index(Campaign $campaign): JsonResponse
    {
        Gate::authorize('view', $campaign);

        return response()->json([
            'data' => DndItem::forCampaign($campaign)->orderBy('item_name')
                ->get(['item_id', 'item_name', 'kind', 'category', 'rarity', 'is_magical', 'requires_attunement', 'is_magic_type', 'name_pattern', 'cost_cp', 'campaign_id'])
                ->map(fn (DndItem $item) => [
                    'id' => $item->item_id,
                    'name' => $item->item_name,
                    'kind' => $item->kind,
                    'category' => $item->category,
                    'rarity' => $item->rarity,
                    'is_magical' => $item->is_magical,
                    'requires_attunement' => $item->requires_attunement,
                    'is_magic_type' => $item->is_magic_type,
                    'name_pattern' => $item->name_pattern, // "Vicious {item}"
                    'cost_cp' => $item->cost_cp,
                    'is_own' => $item->campaign_id !== null,
                ]),
            'damage_types' => DndDamageType::where('ruleset', $campaign->ruleset)->orderBy('damage_type_name')->pluck('damage_type_name'),
        ]);
    }

    // GET .../compendium/{item} - "bases" is what a magic type can be put on.
    public function show(Campaign $campaign, int $item): JsonResponse
    {
        Gate::authorize('view', $campaign);
        $found = $this->find($campaign, $item);

        return $this->respond($found, $found->is_magic_type
            ? (new CampaignCatalog($campaign))->basesOf($found)->get(['item_id', 'item_name'])
                ->map(fn (DndItem $base) => ['id' => $base->item_id, 'name' => $base->item_name])->all()
            : []);
    }

    // POST .../compendium - a homebrew item.
    public function store(Request $request, Campaign $campaign): JsonResponse
    {
        Gate::authorize('manageInventory', $campaign);
        $data = $request->validate($this->rules('required'));

        return $this->respond(DB::transaction(fn () => (new CampaignCatalog($campaign))->create($data)))
            ->setStatusCode(Response::HTTP_CREATED);
    }

    // PATCH .../compendium/{item} - the id in the answer can be a new one: the first edit of a
    // shared item makes this campaign's own version of it.
    public function update(Request $request, Campaign $campaign, int $item): JsonResponse
    {
        Gate::authorize('manageInventory', $campaign);
        $data = $request->validate($this->rules('sometimes'));
        $found = $this->find($campaign, $item);

        return $this->respond(DB::transaction(fn () => (new CampaignCatalog($campaign))->update($found, $data)));
    }

    // POST .../compendium/{item}/image (multipart/form-data)
    public function image(Request $request, Campaign $campaign, int $item): JsonResponse
    {
        Gate::authorize('manageInventory', $campaign);
        // Same limits as the character images. No SVG: it can carry scripts. 5120 KB = 5 MB.
        $request->validate(['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);
        $found = $this->find($campaign, $item);

        $path = $request->file('image')->store("campaigns/{$campaign->campaign_id}/items", 'public');
        try {
            [$own, $old] = DB::transaction(function () use ($campaign, $found, $path): array {
                $own = (new CampaignCatalog($campaign))->own($found);
                $old = $own->image_path;
                $own->update(['image_path' => $path]);

                return [$own, $old];
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($path); // nothing points at it
            throw $e;
        }
        if ($old) {
            Storage::disk('public')->delete($old);
        }

        return $this->respond($own);
    }

    // DELETE .../compendium/{item} - back to the original, or delete unused homebrew.
    public function destroy(Campaign $campaign, int $item): Response
    {
        Gate::authorize('manageInventory', $campaign);
        $found = $this->find($campaign, $item);
        abort_if($found->campaign_id === null, Response::HTTP_FORBIDDEN, 'Items from the rules can\'t be deleted.');

        DB::transaction(fn () => (new CampaignCatalog($campaign))->remove($found));
        if ($found->image_path) {
            Storage::disk('public')->delete($found->image_path);
        }

        return response()->noContent();
    }

    private function find(Campaign $campaign, int $id): DndItem
    {
        return (new CampaignCatalog($campaign))->find($id) ?? abort(Response::HTTP_NOT_FOUND);
    }

    /** @param list<array{id: int, name: string}> $bases */
    private function respond(DndItem $item, array $bases = []): JsonResponse
    {
        $item->load('weaponStats.damageType', 'armorStats', 'weaponProperties');

        return (new ItemResource($item))->additional(['bases' => $bases])->response()
            // Laravel answers 201 for any row it just made, also for the copy behind an edit.
            ->setStatusCode(Response::HTTP_OK);
    }

    /** @return array<string, array<int, mixed>> */
    private function rules(string $presence): array
    {
        return [
            'item_name' => [$presence, 'string', 'max:150'],
            'category' => [$presence, Rule::enum(ItemCategory::class)],
            // Only places something is worn. Hands, rings and belt potions follow from the category.
            'equip_slot' => ['sometimes', 'nullable', Rule::enum(EquipmentSlot::class)->only(EquipmentSlot::worn())],
            'rarity' => ['sometimes', 'nullable', Rule::in([...ItemImporter::RARITIES, 'varies', 'unique'])],
            'is_magical' => ['sometimes', 'boolean'],
            'requires_attunement' => ['sometimes', 'boolean'],
            'attunement_by' => ['sometimes', 'nullable', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string', 'max:20000'],
            'cost_cp' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:2000000000'],
            'weight' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:99999'],
            'tags' => ['sometimes', 'nullable', 'array', 'max:15'],
            'tags.*' => ['string', 'max:30'],
            'bonuses' => ['sometimes', 'nullable', 'list', 'max:20'],
            ...ItemBonusRules::each(),

            'weapon' => ['sometimes', 'nullable', 'array:weapon_class,range_type,damage_dice,two_handed_damage_dice,damage_type,range_normal,range_long'],
            'weapon.weapon_class' => ['sometimes', Rule::in(['simple', 'martial'])],
            'weapon.range_type' => ['sometimes', Rule::in(['melee', 'ranged'])],
            // "2d6", "1d8+1" or a flat "1".
            'weapon.damage_dice' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\d+(d\d+)?( ?\+ ?\d+(d\d+)?)*$/'],
            'weapon.two_handed_damage_dice' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:/^\d+(d\d+)?( ?\+ ?\d+(d\d+)?)*$/'],
            'weapon.damage_type' => ['sometimes', 'nullable', Rule::exists('dnd_damage_types', 'damage_type_name')],
            'weapon.range_normal' => ['sometimes', 'nullable', 'integer', 'between:0,10000'],
            'weapon.range_long' => ['sometimes', 'nullable', 'integer', 'between:0,10000'],

            'armor' => ['sometimes', 'nullable', 'array:base_ac,max_dex_bonus,strength_required,stealth_disadvantage'],
            'armor.base_ac' => ['required_with:armor', 'integer', 'between:0,30'],
            'armor.max_dex_bonus' => ['sometimes', 'nullable', 'integer', 'between:0,10'],
            'armor.strength_required' => ['sometimes', 'nullable', 'integer', 'between:0,30'],
            'armor.stealth_disadvantage' => ['sometimes', 'boolean'],
        ];
    }
}
