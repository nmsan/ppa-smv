<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketType;
use App\Events\UseCases\Exceptions\EventsException;
use App\Membership\Entities\Models\Member;
use Illuminate\Support\Collection;

/**
 * What can still be sold. Places count as taken when a ticket is issued, and
 * also while an online order holds them for a buyer who is paying, so a seller
 * and an online buyer can never both have the last places. Call it inside the
 * transaction that locks the event row.
 */
final class TicketAvailability
{
    /**
     * Checks a buyer's choice and turns it into sale lines.
     *
     * @param  array<string, int>  $units  ticket type id => units wanted
     * @return list<array{TicketType, int}>
     */
    public function linesFor(Event $event, array $units, ?Member $member): array
    {
        $types = $event->ticketTypes()->whereKey(array_keys($units))->get()->keyBy('id');

        $lines = [];
        foreach ($units as $typeId => $count) {
            /** @var ?TicketType $type */
            $type = $types->get($typeId) ?? throw EventsException::ticketTypeNotFound();
            if (! $type->on_sale) {
                throw EventsException::typeNotOnSale($type->name);
            }
            if ($type->members_only && $member === null) {
                throw EventsException::membersOnly($type->name);
            }
            $lines[] = [$type, $count];
        }
        $this->ensureRoom($event, $lines);

        return $lines;
    }

    /**
     * Refuses lines that go past a type's limit or the event's capacity.
     * $exceptOrderId leaves out the order being paid for, which holds its own places.
     *
     * @param  list<array{TicketType, int}>  $lines
     */
    public function ensureRoom(Event $event, array $lines, ?string $exceptOrderId = null): void
    {
        $held = $this->held($event, $exceptOrderId);

        $people = 0;
        foreach ($lines as [$type, $count]) {
            $left = $this->unitsLeft($type, $held);
            if ($left !== null && $count > $left) {
                throw EventsException::soldOut($type->name, $left);
            }
            $people += $count * $type->people;
        }

        $places = $this->placesLeft($event, $held);
        if ($places !== null && $people > $places) {
            throw EventsException::overCapacity($places);
        }
    }

    /** Units of the type still to be had, holds taken off; null when there is no limit. */
    public function unitsLeft(TicketType $type, ?Collection $held = null): ?int
    {
        if ($type->quantity === null) {
            return null;
        }
        $held ??= $this->held($type->event);

        return max(0, $type->quantity - $type->unitsSold() - (int) ($held['units'][$type->id] ?? 0));
    }

    public function placesLeft(Event $event, ?Collection $held = null): ?int
    {
        if ($event->capacity === null) {
            return null;
        }
        $held ??= $this->held($event);

        return max(0, $event->capacity - $event->peopleSold() - (int) $held['people']);
    }

    /** @return Collection{units: array<string, int>, people: int} what unpaid online orders are holding */
    private function held(Event $event, ?string $exceptOrderId = null): Collection
    {
        $units = [];
        $people = 0;
        $orders = TicketOrder::query()->where('event_id', $event->id)->holding()
            ->when($exceptOrderId !== null, fn ($q) => $q->whereKeyNot($exceptOrderId))->get(['id', 'lines']);
        foreach ($orders as $order) {
            foreach ($order->lines as $line) {
                $units[$line['ticket_type_id']] = ($units[$line['ticket_type_id']] ?? 0) + $line['quantity'];
                $people += $line['quantity'] * $line['people'];
            }
        }

        return collect(['units' => $units, 'people' => $people]);
    }
}
