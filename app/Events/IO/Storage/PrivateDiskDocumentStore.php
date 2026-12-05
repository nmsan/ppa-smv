<?php

declare(strict_types=1);

namespace App\Events\IO\Storage;

use App\Events\UseCases\Contracts\DocumentStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

final class PrivateDiskDocumentStore implements DocumentStore
{
    public function store(UploadedFile $file, string $folder): string
    {
        return (string) $file->store($folder, 'local');
    }

    public function read(string $path): string
    {
        return (string) Storage::disk('local')->get($path);
    }

    public function delete(string $path): void
    {
        Storage::disk('local')->delete($path);
    }
}
