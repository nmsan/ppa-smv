<?php

declare(strict_types=1);

namespace App\Events\Entities;

/**
 * Who an event is for. A members' event is left off the public Tickets and
 * home pages, and only a signed-in member in good standing can open its
 * ticket page or buy online.
 */
enum EventVisibility: string
{
    case Public = 'public';
    case Members = 'members';

    public function label(): string
    {
        return match ($this) {
            self::Public => 'Everyone',
            self::Members => 'Members only',
        };
    }
}
