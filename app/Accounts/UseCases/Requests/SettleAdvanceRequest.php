<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The supplier's bill, set against what they were paid in advance: the cost is spent, and no money moves. */
#[MapInputName(SnakeCaseMapper::class)]
final class SettleAdvanceRequest extends Data
{
    public function __construct(
        public string $enteredOn,
        public string $accountId,
        public string $amount,
        public ?string $memo = null,
        public ?UploadedFile $evidence = null,
        public ?string $noEvidenceReason = null,
    ) {}

    public static function rules(): array
    {
        return [
            'entered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'account_id' => ['required', 'string'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'memo' => ['nullable', 'string', 'max:255'],
            'evidence' => ['nullable', 'required_without:no_evidence_reason', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'no_evidence_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'entered_on.required' => 'Give the date of the bill.',
            'entered_on.before_or_equal' => 'The date cannot be in the future.',
            'account_id.required' => 'Choose what the bill was for.',
            'amount.required' => 'Give the amount of the bill.',
            'amount.regex' => 'Enter an amount such as 45,000.',
            'evidence.required_without' => 'Attach the bill, or say why there is none.',
            'evidence.mimes' => 'Attach a photo or a PDF of the bill.',
            'evidence.max' => 'The file is too large. Use one under 10 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['memo', 'evidence', 'no_evidence_reason']);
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
