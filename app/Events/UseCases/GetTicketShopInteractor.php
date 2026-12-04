<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\EventStatus;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Exceptions\EventsException;
use App\Foundation\UseCases\Contracts\PaymentGateway;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/** The public page to buy an event's tickets. Draft events have none. */
final readonly class GetTicketShopInteractor
{
    public function __construct(private TicketAvailability $availability, private PaymentGateway $gateway) {}

    /** @return array<string, mixed> */
    public function execute(string $eventId): array
    {
        $event = Event::query()->find($eventId);
        if ($event === null || $event->status === EventStatus::Draft) {
            throw EventsException::eventNotFound();
        }

        $now = CarbonImmutable::now();
        $selling = $event->status === EventStatus::OnSale && ($event->sales_close_at === null || $event->sales_close_at->greaterThan($now));
        $placesLeft = $this->availability->placesLeft($event);

        return [
            'event' => [
                'id' => $event->id,
                'name' => $event->name,
                'venue' => $event->venue,
                'starts_at' => $event->starts_at->format('Y-m-d H:i'),
                'description' => $event->description,
                'artwork_url' => $event->artwork_path === null ? null : Storage::disk('public')->url($event->artwork_path),
                'selling' => $selling,
                'sales_close_at' => $event->sales_close_at?->format('Y-m-d H:i'),
            ],
            'ticket_types' => $event->ticketTypes()->where('on_sale', true)->get()->map(function (TicketType $t) use ($placesLeft): array {
                $left = $this->availability->unitsLeft($t);
                $byPlaces = $placesLeft === null ? null : intdiv($placesLeft, $t->people);
                $available = match (true) {
                    $left === null => $byPlaces,
                    $byPlaces === null => $left,
                    default => min($left, $byPlaces),
                };

                return [
                    'id' => $t->id,
                    'name' => $t->name,
                    'price_cents' => $t->price_cents,
                    'people' => $t->people,
                    'members_only' => $t->members_only,
                    'colour' => $t->colour,
                    'available' => $available,
                ];
            })->values()->all(),
            'online' => $this->gateway->enabled(),
            'hold_minutes' => (int) config('payments.hold_minutes'),
        ];
    }
}
