<?php

declare(strict_types=1);

namespace App\Events\UseCases;

use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventScheduleItem;

/**
 * An event's run sheet in the order of the day. Lines earlier than six hours
 * before the event starts belong to after midnight, so a dinner dance's
 * "00:30 Last song" comes after "23:00 Raffle".
 */
final readonly class RunSheet
{
    /** @return list<EventScheduleItem> */
    public function items(Event $event): array
    {
        $start = (int) $event->starts_at->format('G') * 60 + (int) $event->starts_at->format('i');
        $minutes = function (string $time) use ($start): int {
            [$h, $m] = array_map('intval', explode(':', $time));
            $at = $h * 60 + $m;

            return $at < $start - 360 ? $at + 1440 : $at;
        };

        return $event->scheduleItems()->with('lead.member:id,full_name,phone')->get()
            ->sortBy([fn (EventScheduleItem $a, EventScheduleItem $b) => [$minutes($a->starts_at), $a->created_at] <=> [$minutes($b->starts_at), $b->created_at]])
            ->values()->all();
    }
}
