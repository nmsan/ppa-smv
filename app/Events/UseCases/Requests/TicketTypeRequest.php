<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Foundation\Entities\Money;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A ticket type's details. The price is for one unit (a couple, a table), as typed: "15,000", "Rs. 7500". */
#[MapInputName(SnakeCaseMapper::class)]
final class TicketTypeRequest extends Data
{
    public function __construct(
        public string $name,
        public string $price,
        public int $people = 1,
        public ?int $quantity = null,
        public bool $membersOnly = false,
        public bool $onSale = true,
        public ?string $colour = null,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:60'],
            'price' => ['required', 'string', 'regex:/^\s*(LKR|Rs\.?)?\s*\d{1,3}(,?\d{3})*(\.\d{1,2})?\s*$/i'],
            'people' => ['sometimes', 'integer', 'min:1', 'max:50'],
            'quantity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'members_only' => ['sometimes', 'boolean'],
            'on_sale' => ['sometimes', 'boolean'],
            'colour' => ['nullable', 'string', 'regex:/^#[0-9a-f]{6}$/i'],
        ];
    }

    public static function messages(): array
    {
        return [
            'price.regex' => 'Enter a price such as 7,500 or 0 for free tickets.',
            'people.min' => 'A ticket admits at least one person.',
            'colour.regex' => 'Choose a colour such as #185FA5.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['quantity', 'colour'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }

    public function price(): Money
    {
        preg_match('/\d[\d,]*(\.\d{1,2})?/', $this->price, $m);

        return Money::fromCents((int) round(((float) str_replace(',', '', $m[0])) * 100));
    }
}
