<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The payment provider paying out what it held: the full amount it paid out for, and its fee, as its statement shows them. */
#[MapInputName(SnakeCaseMapper::class)]
final class ProviderPayoutRequest extends Data
{
    public function __construct(
        public string $enteredOn,
        public string $bankAccountId,
        /** The gross amount the payout settles, before the fee. */
        public string $amount,
        public ?string $fee = null,
        public ?string $eventId = null,
        public ?string $reference = null,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'bank_account_id' => ['required', 'string'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'fee' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            'event_id' => ['nullable', 'string', 'max:26'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date the money reached the bank.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'bank_account_id.required' => 'Choose the bank account it was paid into.',
            'amount.required' => 'Give the amount the payout settles, before the fee.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'fee.regex' => 'Enter an amount such as 1,250.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['fee', 'event_id', 'reference']);
    }

    public function enteredOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->enteredOn)->startOfDay();
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }

    public function feeCents(): int
    {
        return $this->fee === null ? 0 : MoneyInput::parse($this->fee)->cents;
    }
}
