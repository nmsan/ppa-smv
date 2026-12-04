<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

use Carbon\CarbonImmutable;

/** One email with a buyer's tickets: a link to each, and all of them in one PDF. */
final readonly class TicketEmail
{
    /** @param  list<TicketCard>  $tickets */
    public function __construct(
        public string $to,
        public string $buyerName,
        public string $eventName,
        public CarbonImmutable $startsAt,
        public ?string $venue,
        public array $tickets,
        public string $pdf,
        public string $pdfName,
        public ?string $orderUrl,
    ) {}
}
