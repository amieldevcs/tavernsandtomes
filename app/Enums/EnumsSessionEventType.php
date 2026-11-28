<?php

namespace App\Enums;

enum EnumsSessionEventType: string
{
    case General = 'general';
    case Combat = 'combat';
    case Social = 'social';
    case Exploration = 'exploration';
    case Loot = 'loot';
    case Quest = 'quest';
    case Rest = 'rest';
}
