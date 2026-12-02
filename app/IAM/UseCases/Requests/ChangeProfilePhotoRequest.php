<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Data;

final class ChangeProfilePhotoRequest extends Data
{
    public function __construct(public UploadedFile $avatar) {}

    public static function rules(): array
    {
        return [
            'avatar' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:2048', 'dimensions:min_width=64,min_height=64'],
        ];
    }
}
