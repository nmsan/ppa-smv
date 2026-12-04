<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Tickets a buyer chooses on the public page. Each line is a ticket type and
 * how many units. An email is needed: it is where the tickets go.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class StartTicketOrderRequest extends Data
{
    /** @param  list<array{ticket_type_id: string, quantity: int|string}>  $lines */
    public function __construct(
        public string $buyerName,
        public string $buyerEmail,
        public array $lines,
        public ?string $buyerPhone = null,
        public ?string $membershipNumber = null,
    ) {}

    public static function rules(): array
    {
        return [
            'buyer_name' => ['required', 'string', 'max:150'],
            'buyer_email' => ['required', 'email', 'max:150'],
            'buyer_phone' => ['nullable', 'string', 'max:30'],
            'membership_number' => ['nullable', 'string', 'max:20'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.ticket_type_id' => ['required', 'string', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    public static function messages(): array
    {
        return [
            'buyer_email.required' => 'Give your email: your tickets are sent there.',
            'lines.required' => 'Choose at least one ticket.',
            'lines.*.quantity.max' => 'For more than 20, please contact the committee.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['buyer_phone', 'membership_number'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }
        if (isset($properties['lines']) && is_array($properties['lines'])) {
            $properties['lines'] = array_values(array_filter($properties['lines'], fn ($l) => is_array($l) && (int) ($l['quantity'] ?? 0) !== 0));
        }

        return $properties;
    }

    /** @return array<string, int> ticket type id => units */
    public function unitsByType(): array
    {
        $units = [];
        foreach ($this->lines as $line) {
            $units[(string) $line['ticket_type_id']] = (int) $line['quantity'];
        }

        return $units;
    }
}
