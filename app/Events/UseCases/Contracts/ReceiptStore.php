<?php

declare(strict_types=1);

namespace App\Events\UseCases\Contracts;

use Illuminate\Http\UploadedFile;

/** Where expense receipts are kept: private, and only handed out through the app to those who manage the event. */
interface ReceiptStore
{
    /** @return string the stored file's path */
    public function store(UploadedFile $file, string $folder): string;

    public function read(string $path): string;

    public function mimeType(string $path): string;
}
