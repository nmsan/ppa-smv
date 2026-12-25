<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Cash a collector hands over: to whom (the treasurer, another holder, or the bank), how much, and when. */
#[MapInputName(SnakeCaseMapper::class)]
final class HandoverRequest extends Data
{
    public function __construct(
        public string $fromAccountId,
        public string $toAccountId,
        public string $amount,
        public string $handedOn,
        public ?string $note = null,
    ) {}

    public static function rules(): array
    {
        return [
            'from_account_id' => ['required', 'string'],
            'to_account_id' => ['required', 'string', 'different:from_account_id'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'handed_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'to_account_id.required' => 'Choose who you handed it to, or the bank.',
            'to_account_id.different' => 'Hand it to someone else, or to the bank.',
            'amount.required' => 'Give the amount handed over.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'handed_on.required' => 'Give the date it was handed over.',
            'handed_on.before_or_equal' => 'The date cannot be in the future.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['note']);
    }

    public function handedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->handedOn)->startOfDay();
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }
}
