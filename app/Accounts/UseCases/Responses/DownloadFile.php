<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Responses;

/** A file handed out by the app: a PDF it drew, or a bill kept on the private disk. */
final readonly class DownloadFile
{
    public function __construct(public string $filename, public string $mimeType, public string $contents) {}
}
