<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Data;

final class SetUserPasswordRequest extends Data
{
    public function __construct(
        public string $email,
        public string $password,
    ) {}

    public static function prepareForPipeline(array $properties): array
    {
        $properties['email'] = strtolower(trim((string) ($properties['email'] ?? '')));

        return $properties;
    }

    public static function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}
