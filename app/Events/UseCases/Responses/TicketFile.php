<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

/** A file ready to download: a ticket picture or PDF, or an expense receipt. */
final readonly class TicketFile
{
    public function __construct(
        public string $filename,
        public string $mimeType,
        public string $contents,
    ) {}
}
