<?php

declare(strict_types=1);

namespace App\Events\Entities;

/** Where an event is in its life: planned, selling tickets, or no longer selling. */
enum EventStatus: string
{
    case Draft = 'draft';
    case OnSale = 'on_sale';
    case Closed = 'closed';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::OnSale => 'On sale',
            self::Closed => 'Sales closed',
        };
    }
}
