<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

/** The run sheet to print for the day: the event and its lines in time order. */
final readonly class RunSheetDocument
{
    /**
     * @param  list<array{starts_at: string, ends_at: ?string, title: string, notes: ?string, lead: ?string, phone: ?string}>  $items
     * @param  list<array{name: string, responsibility: ?string, phone: ?string}>  $committee
     */
    public function __construct(
        public string $event,
        public string $date,
        public ?string $venue,
        public array $items,
        public array $committee,
        public string $printedAt,
    ) {}
}
