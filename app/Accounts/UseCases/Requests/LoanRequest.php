<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A loan to the association: who lent it, for what, and the bank or cash it
 * came into. A loan still owed when the books were opened is already in the
 * opening balance, so it names no account and moves no money.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class LoanRequest extends Data
{
    public function __construct(
        public string $receivedOn,
        public string $amount,
        public ?string $lender = null,
        public ?string $supporterId = null,
        public ?string $fundId = null,
        public ?string $eventId = null,
        public bool $inOpening = false,
        public ?string $moneyAccountId = null,
        public ?string $terms = null,
        public ?string $reference = null,
    ) {}

    public static function rules(): array
    {
        return [
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'lender' => ['nullable', 'string', 'max:150'],
            'supporter_id' => ['nullable', 'string'],
            'fund_id' => ['nullable', 'string'],
            'event_id' => ['nullable', 'string'],
            'in_opening' => ['boolean'],
            'money_account_id' => ['nullable', 'string'],
            'terms' => ['nullable', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function messages(): array
    {
        return [
            'received_on.required' => 'Give the date the money was lent.',
            'received_on.before_or_equal' => 'The date cannot be in the future.',
            'amount.required' => 'Give the amount lent.',
            'amount.regex' => 'Enter an amount such as 50,000.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['lender', 'supporter_id', 'fund_id', 'event_id', 'money_account_id', 'terms', 'reference']);
    }

    public function receivedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->receivedOn)->startOfDay();
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }
}
