<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Data;

final class SendPasswordResetLinkRequest extends Data
{
    public function __construct(public string $email) {}

    public static function rules(): array
    {
        return ['email' => ['required', 'email']];
    }
}
