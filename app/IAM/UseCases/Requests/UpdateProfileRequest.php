<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Data;

final class UpdateProfileRequest extends Data
{
    public function __construct(
        public string $name,
        public string $email,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255'],
        ];
    }
}
