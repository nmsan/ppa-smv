<?php

declare(strict_types=1);

namespace App\Events\Entities;

/**
 * Where an event is in its life: planned, selling tickets, no longer selling,
 * held, or cancelled. Held and cancelled are the end: the event's records are
 * kept but it no longer changes.
 */
enum EventStatus: string
{
    case Draft = 'draft';
    case OnSale = 'on_sale';
    case Closed = 'closed';
    case Held = 'held';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::OnSale => 'On sale',
            self::Closed => 'Sales closed',
            self::Held => 'Held',
            self::Cancelled => 'Cancelled',
        };
    }

    public function isOver(): bool
    {
        return $this === self::Held || $this === self::Cancelled;
    }
}
