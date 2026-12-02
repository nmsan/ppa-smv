<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Data;

final class SignInRequest extends Data
{
    public function __construct(
        public string $email,
        public string $password,
        public bool $remember = false,
        /** Where the attempt comes from: attempts are limited per email and address. */
        public string $ip = '',
    ) {}

    public static function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }
}
