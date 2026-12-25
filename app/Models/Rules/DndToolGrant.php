<?php

declare(strict_types=1);

namespace App\Models\Rules;

use App\Enums\ToolGroup;
use Illuminate\Database\Eloquent\Model;

// "A Rogue is proficient with thieves' tools", or "a Bard chooses three instruments". Belongs to
// one class or one race. Filled from tool_proficiencies.csv.
class DndToolGrant extends Model
{
    protected $table = 'dnd_tool_grants';
    protected $primaryKey = 'tool_grant_id';
    protected $guarded = [];

    protected function casts(): array
    {
        return ['tools' => 'array'];
    }

    // The item slugs this is about, with groups ("instruments") written out.
    /** @return list<string> */
    public function slugs(): array
    {
        return collect($this->tools)
            ->flatMap(fn (string $tool) => ToolGroup::tryFrom($tool)?->slugs() ?? [$tool])
            ->unique()->values()->all();
    }
}
