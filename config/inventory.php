<?php

declare(strict_types=1);

// The table's rules for carrying and wearing things. The same for every campaign for now; when the
// DM settings page comes, only App\Services\Inventory\Limits has to read them from the campaign.
return [
    // How many potions fit in the pouch: every single potion counts.
    'potion_pouch' => 5,

    // How many of each slot a character has. A slot that isn't listed exists once.
    'slots' => [
        'ring' => 3,
        'utility' => 3,
        'potion' => 3, // on the belt: these can be drunk as a bonus action
    ],

    // 5e: three attuned items. Going over is allowed (some homebrew gives a 4th), the app warns.
    'attunement' => 3,
];
