<?php

declare(strict_types=1);

namespace App\Events\Testing;

use App\Events\UseCases\Contracts\DocumentStore;
use Illuminate\Http\UploadedFile;

/** Keeps documents in memory instead of on a disk. */
final class FakeDocumentStore implements DocumentStore
{
    /** @var array<string, string> path => contents */
    public array $files = [];

    public function store(UploadedFile $file, string $folder): string
    {
        $path = $folder.'/'.$file->hashName();
        $this->files[$path] = (string) file_get_contents($file->getRealPath());

        return $path;
    }

    public function read(string $path): string
    {
        return $this->files[$path] ?? '';
    }

    public function delete(string $path): void
    {
        unset($this->files[$path]);
    }
}
