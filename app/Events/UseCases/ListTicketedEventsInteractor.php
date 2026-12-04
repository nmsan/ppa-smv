<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\EventVisibility;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Storage;

/**
 * The events anyone can buy tickets for now, soonest first: on sale, not yet
 * started, and before their closing time. Shown on the website's Tickets page
 * and its home page, so members' events are left out.
 */
final readonly class ListTicketedEventsInteractor
{
    public function __construct(private TicketAvailability $availability) {}

    /** @return list<array<string, mixed>> */
    public function execute(): array
    {
        $now = CarbonImmutable::now();

        return Event::query()
            ->where('status', EventStatus::OnSale->value)
            ->where('visibility', EventVisibility::Public->value)
            ->where('starts_at', '>', $now)
            ->where(fn (Builder $q) => $q->whereNull('sales_close_at')->orWhere('sales_close_at', '>', $now))
            ->with(['ticketTypes' => fn ($q) => $q->where('on_sale', true)])
            ->orderBy('starts_at')
            ->get()
            ->map(fn (Event $e) => [
                'id' => $e->id,
                'name' => $e->name,
                'venue' => $e->venue,
                'starts_at' => $e->starts_at->format('Y-m-d H:i'),
                'artwork_url' => $e->artwork_path === null ? null : Storage::disk('public')->url($e->artwork_path),
                'from_price_cents' => $e->ticketTypes->min('price_cents'),
                'sold_out' => $this->soldOut($e),
                'tickets_url' => url('/events/'.$e->id.'/tickets'),
            ])
            ->values()
            ->all();
    }

    /** Sold out when the event is full, or no ticket type on sale has a unit left. */
    private function soldOut(Event $event): bool
    {
        if ($this->availability->placesLeft($event) === 0) {
            return true;
        }

        return $event->ticketTypes->every(fn (TicketType $t) => $this->availability->unitsLeft($t) === 0);
    }
}
