<?php

declare(strict_types=1);

namespace App\Events\UseCases\Responses;

/** A ticket picture or PDF, ready to download. */
final readonly class TicketFile
{
    public function __construct(
        public string $filename,
        public string $mimeType,
        public string $contents,
    ) {}
}
