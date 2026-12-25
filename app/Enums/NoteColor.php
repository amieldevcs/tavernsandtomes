<?php

declare(strict_types=1);

namespace App\Enums;

// Ribbon colours of a diary entry. We store the name, not a hex code, so the web app can
// restyle the ribbons without touching saved entries (NOTE_COLORS in src/lib/notes.ts).
enum NoteColor: string
{
    case Crimson = 'crimson';
    case Amber = 'amber';
    case Forest = 'forest';
    case Azure = 'azure';
    case Violet = 'violet';
    case Slate = 'slate';
}
