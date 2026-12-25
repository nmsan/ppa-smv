<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A bill for the year not paid by its last day, or money owed to the
 * association for the year not yet received: entered on the last day and
 * taken out again on the first day of the next (accounting policy 1).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class YearEndAdjustmentRequest extends Data
{
    public const BILL_OWED = 'bill_owed';

    public const OWED_TO_US = 'owed_to_us';

    public function __construct(
        public string $type,
        public string $accountId,
        public string $amount,
        public string $description,
        public ?string $counterparty = null,
        public ?string $fundId = null,
        public ?string $eventId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'type' => ['required', Rule::in([self::BILL_OWED, self::OWED_TO_US])],
            'account_id' => ['required', 'string'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'description' => ['required', 'string', 'max:255'],
            'counterparty' => ['nullable', 'string', 'max:150'],
            'fund_id' => ['nullable', 'string'],
            'event_id' => ['nullable', 'string'],
        ];
    }

    public static function messages(): array
    {
        return [
            'type.required' => 'Say whether it is a bill we owe or money owed to us.',
            'type.in' => 'Say whether it is a bill we owe or money owed to us.',
            'account_id.required' => 'Choose what it was for.',
            'amount.required' => 'Give the amount.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'description.required' => 'Say what it is, e.g. sound hire for the December dinner.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['counterparty', 'fund_id', 'event_id']);
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }

    public function isBill(): bool
    {
        return $this->type === self::BILL_OWED;
    }
}
