<?php

declare(strict_types=1);

namespace App\Enums;

enum SessionEventType: string
{
    case General = 'general';
    case Combat = 'combat';
    case Social = 'social';
    case Exploration = 'exploration';
    case Loot = 'loot';
    case Quest = 'quest';
    case Rest = 'rest';
}
