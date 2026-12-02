<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Data;

/** The person's own password, typed again before something that cannot be undone. */
final class ConfirmPasswordRequest extends Data
{
    public function __construct(public string $password) {}

    public static function rules(): array
    {
        return ['password' => ['required', 'string']];
    }
}
