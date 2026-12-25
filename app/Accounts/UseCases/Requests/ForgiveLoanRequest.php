<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The lender says they do not want (some of) it back: it becomes a donation on that day. */
#[MapInputName(SnakeCaseMapper::class)]
final class ForgiveLoanRequest extends Data
{
    public function __construct(
        public string $enteredOn,
        public string $amount,
        public ?string $note = null,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date the lender forgave it.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'amount.required' => 'Give the amount forgiven.',
            'amount.regex' => 'Enter an amount such as 50,000.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['note']);
    }

    public function enteredOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->enteredOn)->startOfDay();
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }
}
