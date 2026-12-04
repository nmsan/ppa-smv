<?php

declare(strict_types=1);

namespace App\Foundation\UseCases\Contracts;

use Illuminate\Http\UploadedFile;

/** Where uploaded pictures (profile photos, website images) are kept. */
interface ImageStore
{
    /** @return string the stored file's path */
    public function store(UploadedFile $image, string $folder): string;

    public function delete(string $path): void;
}
