<?php

declare(strict_types=1);

namespace App\Events\UseCases\Contracts;

use Illuminate\Http\UploadedFile;

/** Where an event's documents are kept: private, never served directly. */
interface DocumentStore
{
    /** @return string the stored file's path */
    public function store(UploadedFile $file, string $folder): string;

    public function read(string $path): string;

    public function delete(string $path): void;
}
