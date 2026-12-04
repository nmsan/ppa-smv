<?php

declare(strict_types=1);

namespace App\Events\IO\Storage;

use App\Events\UseCases\Contracts\ReceiptStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** The "local" disk (storage/app/private), which the web server never serves directly. */
final class PrivateDiskReceiptStore implements ReceiptStore
{
    public function store(UploadedFile $file, string $folder): string
    {
        return $file->store($folder, 'local');
    }

    public function read(string $path): string
    {
        return (string) Storage::disk('local')->get($path);
    }

    public function mimeType(string $path): string
    {
        return Storage::disk('local')->mimeType($path) ?: 'application/octet-stream';
    }
}
