<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Where a game session is in its life.
 *
 * in_progress: being played and logged (the default for every new session).
 * done:        finished with "Finish Session". The session is locked: only a campaign admin
 *              can still change its log or details (see CampaignPolicy::editSession).
 */
enum SessionStatus: string
{
    case InProgress = 'in_progress';
    case Done = 'done';
}
