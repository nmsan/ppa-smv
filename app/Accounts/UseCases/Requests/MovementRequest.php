<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Money paid to or received from someone on a loan or an advance: a repayment, an advance paid, an advance returned. */
#[MapInputName(SnakeCaseMapper::class)]
final class MovementRequest extends Data
{
    public function __construct(
        public string $enteredOn,
        public string $moneyAccountId,
        public string $amount,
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
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'cheque_number' => ['nullable', 'string', 'max:20'],
            'reference' => ['nullable', 'string', 'max:100'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'no_evidence_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'money_account_id.required' => 'Choose the bank or cash account.',
            'amount.required' => 'Give the amount.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'evidence.mimes' => 'Attach a photo or a PDF.',
            'evidence.max' => 'The file is too large. Use one under 10 MB.',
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

    public function cents(): int
    {
        return MoneyInput::parse($this->amount)->cents;
    }

    /** @return array<string, mixed> the form as sent, less the file, to post as entered once approved */
    public function payload(): array
    {
        return [
            'entered_on' => $this->enteredOn,
            'money_account_id' => $this->moneyAccountId,
            'amount' => $this->amount,
            'cheque_number' => $this->chequeNumber,
            'reference' => $this->reference,
            'no_evidence_reason' => $this->noEvidenceReason,
        ];
    }
}
