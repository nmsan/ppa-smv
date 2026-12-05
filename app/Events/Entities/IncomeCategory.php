<?php

declare(strict_types=1);

namespace App\Events\Entities;

/**
 * Where an event's money comes from. Ticket income is counted from the
 * sales; sponsorships and donations will come from the event's fundraising
 * contributions once the two are linked (roadmap phase 5).
 */
enum IncomeCategory: string
{
    case Tickets = 'tickets';
    case Sponsorships = 'sponsorships';
    case Donations = 'donations';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Tickets => 'Tickets',
            self::Sponsorships => 'Sponsorships',
            self::Donations => 'Donations',
            self::Other => 'Other income',
        };
    }
}
