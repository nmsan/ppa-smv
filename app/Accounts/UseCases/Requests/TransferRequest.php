<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Money moved between the association's own accounts: a cheque withdrawal, a cash deposit, a handover. No income, no expense. */
#[MapInputName(SnakeCaseMapper::class)]
final class TransferRequest extends Data
{
    public function __construct(
        public string $enteredOn,
        public string $fromAccountId,
        public string $toAccountId,
        public string $amount,
        public string $description,
        public ?string $chequeNumber = null,
        public ?string $reference = null,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'from_account_id' => ['required', 'string'],
            'to_account_id' => ['required', 'string', 'different:from_account_id'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'description' => ['required', 'string', 'max:255'],
            'cheque_number' => ['nullable', 'string', 'max:20'],
            'reference' => ['nullable', 'string', 'max:100'],
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date of the transfer.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'from_account_id.required' => 'Choose where the money came from.',
            'to_account_id.required' => 'Choose where the money went.',
            'to_account_id.different' => 'Choose two different accounts.',
            'amount.required' => 'Give the amount moved.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'description.required' => 'Say what it was, e.g. cheque withdrawal for the band.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['cheque_number', 'reference']);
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
