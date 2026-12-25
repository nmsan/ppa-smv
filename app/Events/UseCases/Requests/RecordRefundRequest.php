<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The refund as the gateway or the bank recorded it. */
#[MapInputName(SnakeCaseMapper::class)]
final class RecordRefundRequest extends Data
{
    public function __construct(
        public string $reference,
        public ?string $note = null,
        /** Where the refund was paid from, once the books are open; empty means the payment provider. */
        public ?string $moneyAccountId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'money_account_id' => ['nullable', 'string', 'max:40'],
        ];
    }

    public static function messages(): array
    {
        return ['reference.required' => "Give the refund's reference from the gateway or the bank."];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['reference', 'note'] as $field) {
            if (isset($properties[$field]) && is_string($properties[$field])) {
                $properties[$field] = trim($properties[$field]) === '' ? null : trim($properties[$field]);
            }
        }

        return $properties;
    }
}
