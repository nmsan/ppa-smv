<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

use Carbon\CarbonImmutable;

/** One notice about an event to one person: a subject and a few short paragraphs. */
final readonly class NoticeEmail
{
    /** @param  list<string>  $paragraphs */
    public function __construct(
        public string $to,
        public string $name,
        public string $subject,
        public string $eventName,
        public CarbonImmutable $startsAt,
        public ?string $venue,
        public array $paragraphs,
    ) {}
}
