<?php

declare(strict_types=1);

namespace App\Foundation\Testing;

use App\Foundation\UseCases\Contracts\ImageStore;
use Illuminate\Http\UploadedFile;

/** Remembers what was stored and deleted instead of touching a disk. */
final class FakeImageStore implements ImageStore
{
    /** @var list<string> */
    public array $stored = [];

    /** @var list<string> */
    public array $deleted = [];

    public function store(UploadedFile $image, string $folder): string
    {
        return $this->stored[] = $folder.'/'.$image->getClientOriginalName();
    }

    public function delete(string $path): void
    {
        $this->deleted[] = $path;
    }
}
