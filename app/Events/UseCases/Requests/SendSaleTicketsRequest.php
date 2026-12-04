<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Where to send a sale's tickets again. Left blank, they go to the email the sale was recorded with. */
#[MapInputName(SnakeCaseMapper::class)]
final class SendSaleTicketsRequest extends Data
{
    public function __construct(public ?string $email = null) {}

    public static function rules(): array
    {
        return ['email' => ['nullable', 'email', 'max:150']];
    }

    public static function messages(): array
    {
        return ['email.email' => 'Give a valid email address.'];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (isset($properties['email']) && is_string($properties['email'])) {
            $properties['email'] = trim($properties['email']) === '' ? null : trim($properties['email']);
        }

        return $properties;
    }
}
