<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use App\IAM\Entities\Models\User;
use Illuminate\Validation\Rules\Password;
use Spatie\LaravelData\Data;

final class RegisterAccountRequest extends Data
{
    public function __construct(
        public string $name,
        public string $email,
        public string $password,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', 'unique:'.User::class],
            'password' => ['required', 'confirmed', Password::defaults()],
        ];
    }
}
