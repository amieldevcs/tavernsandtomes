<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ItemKind;
use App\Http\Controllers\Controller;
use App\Models\OwnedItem;
use App\Models\Rules\DndItem;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Items made by the campaigns. There are two sorts, and the panel tells them apart:
 *  - new: made from scratch (or typed as loot in a session log)
 *  - edit: a campaign's own version of a rules item (replaces_item_id says which one)
 */
class HomebrewController extends Controller
{
    use ListsRecords;

    public function index(Request $request): Response
    {
        $search = $this->text($request, 'search');
        $type = $this->choice($request, 'type', ['new', 'edit']);
        $kind = $this->choice($request, 'kind', array_column(ItemKind::cases(), 'value'));

        $query = DndItem::homebrew()
            ->with(['campaign' => fn ($q) => $q->withTrashed(), 'original', 'weaponStats.damageType', 'weaponProperties', 'armorStats'])
            // How many inventories have it, as the item itself or as the magic type on another item.
            ->addSelect(['owned_count' => OwnedItem::selectRaw('count(*)')->where(fn ($q) => $q
                ->whereColumn('owned_items.item_id', 'dnd_items.item_id')
                ->orWhereColumn('owned_items.magic_type_id', 'dnd_items.item_id'))])
            ->when($search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereLike('item_name', $this->like($search))
                ->orWhereHas('campaign', fn ($q) => $q->withTrashed()->whereLike('campaign_name', $this->like($search)))))
            ->when($type === 'new', fn ($q) => $q->whereNull('replaces_item_id'))
            ->when($type === 'edit', fn ($q) => $q->whereNotNull('replaces_item_id'))
            ->when($kind !== '', fn ($q) => $q->where('kind', $kind));

        return Inertia::render('Homebrew/Index', $this->listing(
            $request, $query, ['created_at', 'item_name', 'cost_cp', 'owned_count'], 'desc',
            fn (DndItem $i) => [
                'id' => $i->item_id,
                'name' => $i->item_name,
                'original' => $i->replaces_item_id ? ($i->original?->item_name ?? 'a rules item') : null,
                'kind' => $i->kind,
                'category' => $i->category,
                'rarity' => $i->rarity,
                'is_magical' => $i->is_magical,
                'requires_attunement' => $i->requires_attunement,
                'attunement_by' => $i->attunement_by,
                'description' => $i->description,
                'picture_url' => $i->pictureUrl(),
                'cost_cp' => $i->cost_cp,
                'weight' => $i->weight,
                'ruleset' => $i->ruleset,
                'weapon' => $i->weaponStats ? [
                    'damage' => trim($i->weaponStats->damage_dice.' '.$i->weaponStats->damageType?->damage_type_name),
                    'properties' => $i->weaponProperties->pluck('property_name'),
                ] : null,
                'armor_class' => $i->armorStats?->base_ac,
                'owned' => (int) $i->owned_count,
                'campaign' => ['id' => $i->campaign_id, 'name' => $i->campaign?->campaign_name],
                'created_at' => $i->created_at,
            ],
            ['type' => $type, 'kind' => $kind],
        ));
    }
}
