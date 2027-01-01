<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Enums\CampaignRole;
use App\Enums\SessionEventType;
use App\Http\Controllers\Controller;
use App\Http\Requests\StartCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * POST /api/v1/campaigns/{campaign}/start
 */
class StartCampaignController extends Controller
{
    

    public function __invoke(StartCampaignRequest $request, Campaign $campaign): CampaignResource
    {
        $started = DB::transaction( function () use ($request, $campaign) {

            // Lock the row until the transaction ends, then re-check.
            $locked = Campaign::query()->whereKey( $campaign->getKey() )->lockForUpdate()->firstOrFail();

            if( $locked->isStarted() ) {
                abort(Response::HTTP_CONFLICT, 'This campaign has already started');
            }

            $dmId = (int) $request->validated('assigned_dungeon_master');
            $dungeonMaster = User::findOrFail($dmId);

            // 1. The proper start date and the DM. 

            $locked->assigned_dungeon_master = $dmId;
            // The request rules say the date is optional and "defaults to today"; without the
            // fallback a null date reached Session 1's NOT NULL session_date column.
            $locked->campaign_start_date = $request->validated('campaign_start_date') ?? now()->toDateString();
            $locked->save();

            // 2. Give the chosen member the 'dm' role
            $locked->members()->updateExistingPivot($dmId, ['role' => CampaignRole::Dm->value]);

            // 3. The story writers. The list is the whole answer: who isn't in it loses the flag.
            if( $request->has('story_writers') ) {
                $locked->members()->newPivotQuery()->update(['is_story_writer' => false]);
                $locked->members()->newPivotQuery()
                    ->whereIn('user_id', $request->validated('story_writers'))
                    ->update(['is_story_writer' => true, 'updated_at' => now()]);
            }

            // 4. Start the session logs: Session 1, unless the campaign already has sessions
            if( ! $locked->gameSessions()->exists() ) {
                $session = $locked->gameSessions()->create([
                    'session_number' => 1,
                    'title' => 'Session 1',
                    'session_date'=> $locked->campaign_start_date,
                ]);

                // make() + save() instead of create() because position is not mass-assignable
                // (the server owns it). The very first line of a campaign is position 1.
                $first = $session->events()->make([
                    'log_type' => SessionEventType::General->value,
                    'log_action' => 'Campaign started',
                    'note' => "Adventure Starts now! {$dungeonMaster->name} is the DM",
                    'logged_at' => now()
                ]);
                $first->position = 1;
                $first->save();
            }

            return $locked;
        });

        return new CampaignResource( $started->loadCount('members') );
    }
}
