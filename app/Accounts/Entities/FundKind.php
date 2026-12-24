<?php

declare(strict_types=1);

namespace App\Accounts\Entities;

/**
 * Whose money it is. The general fund is for everything not given for a
 * purpose; each event has its own fund, made the first time money is posted
 * to it; a restricted fund holds money given for a stated purpose and is
 * spent only on that.
 */
enum FundKind: string
{
    case General = 'general';
    case Event = 'event';
    case Restricted = 'restricted';

    public function label(): string
    {
        return match ($this) {
            self::General => 'General fund',
            self::Event => 'Event fund',
            self::Restricted => 'Restricted fund',
        };
    }
}
