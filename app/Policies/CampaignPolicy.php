<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Campaign;
use App\Models\GameSession;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class CampaignPolicy
{

    // Only a campaign admin can press Start Campaign.
    public function start(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user);
    }

    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, Campaign $campaign): bool
    {
        return $campaign->isMember($user);
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return false;
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, Campaign $campaign): Response
    {
        if (! $campaign->isAdmin($user)) {
            return Response::deny('Only a campaign admin can edit this campaign.');
        }

        // Once the table is playing, the campaign's details are frozen. Inviting people
        // is a separate ability (manageMembers), so invites keep working after Start.
        // Returning a Response (not just false) lets the 403 carry a message the UI can show.
        return $campaign->isStarted()
            ? Response::deny('A campaign cannot be edited after it has started.')
            : Response::allow();
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user);
    }

    /**
     * Determine whether the user can restore the model.
     */
    public function restore(User $user, Campaign $campaign): bool
    {
        return false;
    }

    /**
     * Determine whether the user can permanently delete the model.
     */
    public function forceDelete(User $user, Campaign $campaign): bool
    {
        return false;
    }

    /**
     * 
     * 
     * @param User $user
     * @param Campaign $campaign
     * @return bool
     */
    public function manageMembers(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user);
    }

    /**
     * Name the guild and set its emblem. Separate from update() because that one is locked once
     * the campaign starts, while a party often only finds its guild name during play.
     * Admins and story writers; being the DM alone is not enough.
     */
    public function manageGuild(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user) || $campaign->isStoryWriter($user);
    }

    /**
     * Who may WRITE sessions and their logs (create/edit sessions, add/edit/reorder lines,
     * attach NPCs and locations). The DM runs the table, so they must be able to log
     * even when they are not an admin.
     */
    public function manageSessions(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user)
            || $campaign->isStoryWriter($user)
            || $campaign->isDM($user);
    }

    // Who may change, move and remove what's in the inventory, and the campaign's version of an
    // item. The same people who write the sessions.
    public function manageInventory(User $user, Campaign $campaign): bool
    {
        return $this->manageSessions($user, $campaign);
    }

    // Who may put items in the inventory by hand and make homebrew. Admins and story writers; the
    // DM hands out loot through the session log, so the table can see where it came from.
    public function addItems(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user) || $campaign->isStoryWriter($user);
    }

    // Who may write in the ledger by hand, for any purse. Everybody else's money changes through
    // the session log, also a player's own.
    public function manageLedger(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user) || $campaign->isStoryWriter($user);
    }

    /**
     * Can this user change THIS session (its log lines, details, NPCs, locations)?
     *
     * Same people as manageSessions (admin, story writer, DM) while the session is in
     * progress. Once it is "done" (Finish Session) it is locked, and only a campaign admin
     * can still change it, e.g. to fix a typo afterwards.
     *
     * Call it with both models: Gate::inspect('editSession', [$campaign, $session]). The
     * campaign comes first so Laravel picks this policy. A Response (not a bool) lets the 403
     * carry a message the web app can show.
     */
    public function editSession(User $user, Campaign $campaign, GameSession $session): Response
    {
        if (! $this->manageSessions($user, $campaign)) {
            return Response::deny('Only admins, story writers and the DM can change sessions.');
        }

        if ($session->isDone() && ! $campaign->isAdmin($user)) {
            return Response::deny('This session is finished. Only a campaign admin can change it.');
        }

        return Response::allow();
    }

    /**
     * Story writers and admin can delete the models
     * 
     * @param User $user
     * @param Campaign $campaign
     * @return bool
     */
    public function deleteSessions(User $user, Campaign $campaign): bool
    {
        return $campaign->isAdmin($user) || $campaign->isStoryWriter($user);
    }

    public function viewSecrets(User $user, Campaign $campaign): bool
    {
        return $campaign->isDM($user);
    }
}
