<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Enums\ItemCategory;
use App\Http\Controllers\Controller;
use App\Models\Rules\RulesOverride;
use App\Services\Dnd\GlobalCompendium;
use App\Services\Dnd\RulesImporter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The global compendium: the only part of the panel that can change something. One controller for
 * items, spells and conditions, because they differ in their fields only. {type} in the URL says
 * which; the route allows no others.
 */
class CompendiumController extends Controller
{
    use ListsRecords;

    public function __construct(private readonly GlobalCompendium $compendium) {}

    public function index(Request $request, string $type): Response
    {
        $name = GlobalCompendium::NAMES[$type];
        $search = $this->text($request, 'search');
        $ruleset = $this->choice($request, 'ruleset', RulesImporter::RULESETS);
        // The filter that differs: the category of an item, the school of a spell.
        [$column, $groups] = match ($type) {
            'items' => ['category', array_column(ItemCategory::cases(), 'value')],
            'spells' => ['school', GlobalCompendium::SCHOOLS],
            'conditions' => ['', []],
        };
        $group = $this->choice($request, 'group', $groups);
        $edited = $this->choice($request, 'edited', ['yes']);

        $overrides = RulesOverride::with('editor:id,name')->where('type', $type)->orderBy('name')->get();
        $changed = $overrides->where('is_deleted', false)->keyBy(fn (RulesOverride $o) => "{$o->ruleset} {$o->slug}");

        $query = GlobalCompendium::TYPES[$type]::query()
            ->when($type === 'items', fn ($q) => $q->with('weaponStats', 'armorStats'))
            ->when($search !== '', fn ($q) => $q->whereLike($name, $this->like($search)))
            ->when($ruleset !== '', fn ($q) => $q->where('ruleset', $ruleset))
            ->when($group !== '', fn ($q) => $q->where($column, $group))
            ->when($edited === 'yes', fn ($q) => $q->whereExists(fn ($sub) => $sub->from('rules_overrides')
                ->where('type', $type)->where('is_deleted', false)
                ->whereColumn('rules_overrides.ruleset', $q->qualifyColumn('ruleset'))
                ->whereColumn('rules_overrides.slug', $q->qualifyColumn('slug'))));

        $sortable = [$name, 'updated_at', ...['items' => ['cost_cp'], 'spells' => ['level'], 'conditions' => []][$type]];

        return Inertia::render('Compendium/Index', [
            ...$this->listing($request, $query, $sortable, 'asc', function (Model $row) use ($type, $name, $changed): array {
                $override = $changed["{$row->ruleset} {$row->slug}"] ?? null;

                return [
                    'id' => $row->getKey(),
                    'name' => $row->{$name},
                    'ruleset' => $row->ruleset,
                    'group' => $row->category ?? $row->school,
                    'source' => $row->source,
                    'values' => $this->compendium->values($type, $row),
                    'original' => (object) ($override?->original ?? []),
                    'edited_by' => $override?->editor?->name,
                    'is_edited' => $override !== null,
                ];
            }, ['ruleset' => $ruleset, 'group' => $group, 'edited' => $edited]),
            'type' => $type,
            'groups' => $groups,
            'deleted' => $overrides->where('is_deleted', true)->values()->map(fn (RulesOverride $o) => [
                'id' => $o->id, 'name' => $o->name, 'ruleset' => $o->ruleset, 'by' => $o->editor?->name, 'at' => $o->updated_at,
            ]),
        ]);
    }

    public function update(Request $request, string $type, int $id): RedirectResponse
    {
        $data = $request->validate(GlobalCompendium::rules($type));
        $row = $this->find($type, $id);
        $this->compendium->update($type, $row, $data, $request->user());

        return back()->with('status', "{$row->{GlobalCompendium::NAMES[$type]}} is saved.");
    }

    public function reset(string $type, int $id): RedirectResponse
    {
        $row = $this->find($type, $id);
        $this->compendium->reset($type, $row);

        return back()->with('status', "{$row->{GlobalCompendium::NAMES[$type]}} is back to the original.");
    }

    public function destroy(Request $request, string $type, int $id): RedirectResponse
    {
        $row = $this->find($type, $id);
        $this->compendium->delete($type, $row, $request->user());

        return back()->with('status', "{$row->{GlobalCompendium::NAMES[$type]}} is deleted.");
    }

    // Only forgets that it was deleted. The row itself comes back with the next sync, which has all of
    // its data; we don't keep a copy.
    public function restore(RulesOverride $override): RedirectResponse
    {
        abort_unless($override->is_deleted, 404);
        $override->delete();

        return back()->with('status', "{$override->name} comes back the next time you download the {$override->type}.");
    }

    // DndItem leaves out what campaigns made, so homebrew is a 404 here.
    private function find(string $type, int $id): Model
    {
        return GlobalCompendium::TYPES[$type]::findOrFail($id);
    }
}
