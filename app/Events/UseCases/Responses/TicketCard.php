<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Everything printed on one ticket, the same on the page, the picture and the
 * PDF. Never the buyer's phone or email: anyone holding the link sees this.
 */
final readonly class TicketCard
{
    /** The school's maroon, for a ticket type without its own colour. */
    public const DEFAULT_COLOUR = '#7a1a2a';

    public function __construct(
        public string $url,
        public string $number,
        /** valid, cancelled or admitted */
        public string $status,
        public ?CarbonImmutable $admittedAt,
        public string $eventName,
        public ?string $venue,
        public CarbonImmutable $startsAt,
        public ?string $description,
        public string $type,
        public string $colour,
        public int $place,
        public int $of,
        public string $holder,
        public ?string $memberNumber,
        /** On the public disk; the ticket type's own artwork if it has one, else the event's. */
        public ?string $artworkPath,
    ) {}

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'url' => $this->url,
            'number' => $this->number,
            'status' => $this->status,
            'admitted_at' => $this->admittedAt?->format('Y-m-d H:i'),
            'type' => $this->type,
            'colour' => $this->colour,
            'place' => $this->place,
            'of' => $this->of,
            'holder' => $this->holder,
            'member_number' => $this->memberNumber,
            'artwork_url' => $this->artworkPath === null ? null : Storage::disk('public')->url($this->artworkPath),
            'event' => [
                'name' => $this->eventName,
                'venue' => $this->venue,
                'starts_at' => $this->startsAt->format('Y-m-d H:i'),
                'description' => $this->description,
            ],
        ];
    }
}
