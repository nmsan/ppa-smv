<?php

declare(strict_types=1);

namespace App\Website\UseCases\Requests;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Data;

final class UploadContentImageRequest extends Data
{
    public function __construct(public UploadedFile $image) {}

    public static function rules(): array
    {
        return ['image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']];
    }
}
