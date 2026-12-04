<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** What an event spends money on. A fixed list to start with, so budgets and statements line up. */
enum ExpenseCategory: string
{
    case Venue = 'venue';
    case Food = 'food';
    case SoundLights = 'sound_lights';
    case Decorations = 'decorations';
    case Printing = 'printing';
    case Prizes = 'prizes';
    case Transport = 'transport';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Venue => 'Venue',
            self::Food => 'Food & drinks',
            self::SoundLights => 'Sound & lights',
            self::Decorations => 'Decorations',
            self::Printing => 'Printing',
            self::Prizes => 'Prizes & gifts',
            self::Transport => 'Transport',
            self::Other => 'Other',
        };
    }
}
