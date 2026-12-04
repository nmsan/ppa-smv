<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Data;

final class CreateSuperAdminRequest extends Data
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}

    public static function prepareForPipeline(array $properties): array
    {
        $properties['name'] = trim((string) ($properties['name'] ?? ''));
        $properties['email'] = strtolower(trim((string) ($properties['email'] ?? '')));

        return $properties;
    }

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8'],
        ];
    }
}
