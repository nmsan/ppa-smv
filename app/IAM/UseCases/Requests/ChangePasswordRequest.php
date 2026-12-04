<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Illuminate\Validation\Rules\Password;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class ChangePasswordRequest extends Data
{
    public function __construct(
        public string $currentPassword,
        public string $password,
    ) {}

    public static function rules(): array
    {
        return [
            'current_password' => ['required', 'string'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ];
    }
}
