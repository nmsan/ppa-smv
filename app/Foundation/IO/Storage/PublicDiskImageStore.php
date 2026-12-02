<?php

declare(strict_types=1);

namespace App\Foundation\IO\Storage;

use App\Foundation\UseCases\Contracts\ImageStore;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/** The "public" disk, served through the storage link (php artisan storage:link). */
final class PublicDiskImageStore implements ImageStore
{
    public function store(UploadedFile $image, string $folder): string
    {
        return $image->store($folder, 'public');
    }

    public function delete(string $path): void
    {
        Storage::disk('public')->delete($path);
    }
}
