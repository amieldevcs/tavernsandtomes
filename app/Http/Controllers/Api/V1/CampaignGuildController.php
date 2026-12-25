<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CampaignGuildRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class CampaignGuildController extends Controller
{
    // POST /campaigns/{campaign}/guild
    public function __invoke(CampaignGuildRequest $request, Campaign $campaign): CampaignResource
    {
        $old = $campaign->guild_emblem_path;
        // store() picks a random file name. Null when no file was sent.
        $new = $request->file('guild_emblem')?->store("campaigns/{$campaign->campaign_id}", 'public');

        // A new file wins over the remove flag; with neither, the current emblem stays.
        $path = $new ?? ($request->boolean('remove_emblem') ? null : $old);

        try {
            // forceFill: the guild columns are not fillable, so the normal campaign edit
            // (which has other permissions) can never change them.
            $campaign->forceFill([
                'guild_name' => $request->validated('guild_name'),
                'guild_emblem_path' => $path,
            ])->save();
        } catch (Throwable $e) {
            // Nothing points at the new file, so don't leave it behind.
            if ($new) {
                Storage::disk('public')->delete($new);
            }
            throw $e;
        }

        // Only now that the row no longer uses the old file is it safe to delete.
        if ($old && $old !== $path) {
            Storage::disk('public')->delete($old);
        }

        return new CampaignResource($campaign->loadCount('members'));
    }
}
