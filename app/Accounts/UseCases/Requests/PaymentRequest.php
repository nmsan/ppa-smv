<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Money paid out of a bank or cash account, split by what it was for. The
 * bill or receipt is attached, or a reason given why there is none. A line
 * for an event becomes that event's expense too, so it is entered once.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class PaymentRequest extends Data
{
    /** @param  list<array{account_id: string, amount: string, fund_id?: ?string, event_id?: ?string, memo?: ?string}>  $lines */
    public function __construct(
        public string $enteredOn,
        public string $moneyAccountId,
        public string $counterparty,
        public string $description,
        public array $lines,
        public ?string $chequeNumber = null,
        public ?string $reference = null,
        public ?UploadedFile $evidence = null,
        public ?string $noEvidenceReason = null,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'money_account_id' => ['required', 'string'],
            'counterparty' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:255'],
            'cheque_number' => ['nullable', 'string', 'max:20'],
            'reference' => ['nullable', 'string', 'max:100'],
            'evidence' => ['nullable', 'required_without:no_evidence_reason', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'no_evidence_reason' => ['nullable', 'string', 'max:255'],
            ...EntryLines::rules(),
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date it was paid.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'money_account_id.required' => 'Choose the account it was paid from.',
            'counterparty.required' => 'Say who was paid.',
            'description.required' => 'Say what it was for.',
            'evidence.required_without' => 'Attach the bill or receipt, or say why there is none.',
            'evidence.mimes' => 'Attach a photo or a PDF of the bill or receipt.',
            'evidence.max' => 'The file is too large. Use one under 10 MB.',
            ...EntryLines::messages(),
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['cheque_number', 'reference', 'evidence', 'no_evidence_reason']);
    }

    public function enteredOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->enteredOn)->startOfDay();
    }
}
