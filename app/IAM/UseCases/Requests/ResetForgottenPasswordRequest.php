<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Illuminate\Validation\Rules\Password;
use Spatie\LaravelData\Data;

/** From the link in the reset email: the token proves the person can read that inbox. */
final class ResetForgottenPasswordRequest extends Data
{
    public function __construct(
        public string $token,
        public string $email,
        public string $password,
    ) {}

    public static function rules(): array
    {
        return [
            'token' => ['required'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
