<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Money received into a bank or cash account. One receipt can be split: part
 * donation, part loan; or four people's payments in one deposit. Each line
 * says what it was for and, for income, which fund or event it belongs to.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class ReceiptRequest extends Data
{
    /** @param  list<array{account_id: string, amount: string, fund_id?: ?string, event_id?: ?string, memo?: ?string}>  $lines */
    public function __construct(
        public string $enteredOn,
        public string $moneyAccountId,
        public string $counterparty,
        public string $description,
        public array $lines,
        public ?string $reference = null,
        public ?string $paperReceiptNumber = null,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'money_account_id' => ['required', 'string'],
            'counterparty' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:255'],
            'reference' => ['nullable', 'string', 'max:100'],
            'paper_receipt_number' => ['nullable', 'string', 'max:30'],
            ...EntryLines::rules(),
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date it was received.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'money_account_id.required' => 'Choose the account it was received into.',
            'counterparty.required' => 'Say who it was received from.',
            'description.required' => 'Say what it was for.',
            ...EntryLines::messages(),
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['reference', 'paper_receipt_number']);
    }

    public function enteredOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->enteredOn)->startOfDay();
    }
}
