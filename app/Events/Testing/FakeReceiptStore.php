<?php

declare(strict_types=1);

namespace App\Events\Testing;

use App\Events\UseCases\Contracts\ReceiptStore;
use Illuminate\Http\UploadedFile;

/** Keeps receipts in memory instead of on a disk. */
final class FakeReceiptStore implements ReceiptStore
{
    /** @var array<string, string> path => contents */
    public array $files = [];

    public function store(UploadedFile $file, string $folder): string
    {
        $path = $folder.'/'.$file->getClientOriginalName();
        $this->files[$path] = (string) file_get_contents($file->getRealPath());

        return $path;
    }

    public function read(string $path): string
    {
        return $this->files[$path] ?? '';
    }

    public function mimeType(string $path): string
    {
        return str_ends_with($path, '.pdf') ? 'application/pdf' : 'image/jpeg';
    }
}
