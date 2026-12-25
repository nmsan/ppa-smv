<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\PaymentMethod;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * One buyer's tickets. Each line is a ticket type and how many units (couples,
 * tables) they bought. A phone or an email is needed to send the tickets to.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class RecordTicketSaleRequest extends Data
{
    /** @param  list<array{ticket_type_id: string, quantity: int|string}>  $lines */
    public function __construct(
        public string $buyerName,
        public PaymentMethod $paymentMethod,
        public array $lines,
        public ?string $buyerPhone = null,
        public ?string $buyerEmail = null,
        public ?string $membershipNumber = null,
        public ?string $reference = null,
        public ?string $note = null,
        /** Where the money went, once the books are open; empty takes the suggestion. */
        public ?string $moneyAccountId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'buyer_name' => ['required', 'string', 'max:150'],
            'buyer_phone' => ['nullable', 'required_without:buyer_email', 'string', 'max:30'],
            'buyer_email' => ['nullable', 'email', 'max:150'],
            'membership_number' => ['nullable', 'string', 'max:20'],
            // Online payments come only from the gateway, never typed in by a seller.
            'payment_method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Online])],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:255'],
            'money_account_id' => ['nullable', 'string', 'max:40'],
            'lines' => ['required', 'array', 'min:1', 'max:20'],
            'lines.*.ticket_type_id' => ['required', 'string', 'distinct'],
            'lines.*.quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public static function messages(): array
    {
        return [
            'buyer_phone.required_without' => 'Give a phone number or an email to send the tickets to.',
            'lines.required' => 'Choose at least one ticket.',
            'lines.*.ticket_type_id.distinct' => 'Choose each ticket type once and give how many.',
            'lines.*.quantity.min' => 'Sell at least one of each ticket chosen.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['buyer_phone', 'buyer_email', 'membership_number', 'reference', 'note'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }
        if (isset($properties['lines']) && is_array($properties['lines'])) {
            $properties['lines'] = array_values($properties['lines']);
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
