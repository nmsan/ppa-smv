<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Something added to the register. How it came decides the books: bought
 * now (paid out and kept on the balance sheet), already owned when the
 * books were opened (in the opening balance), or not on the balance sheet
 * at all (cheap, given, or spent when bought), listed only to keep track.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class EquipmentRequest extends Data
{
    public const BOUGHT = 'bought';

    public const IN_OPENING = 'in_opening';

    public const NOT_ON_BOOKS = 'not_on_books';

    public function __construct(
        public string $name,
        public string $how,
        public ?string $description = null,
        public ?string $serialNumber = null,
        public ?string $acquiredOn = null,
        public ?string $cost = null,
        public ?string $holder = null,
        public ?string $location = null,
        public ?string $moneyAccountId = null,
        public ?string $boughtFrom = null,
        public ?string $chequeNumber = null,
        public ?UploadedFile $evidence = null,
        public ?string $noEvidenceReason = null,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'how' => ['required', Rule::in([self::BOUGHT, self::IN_OPENING, self::NOT_ON_BOOKS])],
            'description' => ['nullable', 'string', 'max:255'],
            'serial_number' => ['nullable', 'string', 'max:100'],
            'acquired_on' => ['nullable', 'required_if:how,'.self::BOUGHT, 'date_format:Y-m-d', 'before_or_equal:today'],
            'cost' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            'holder' => ['nullable', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:150'],
            'money_account_id' => ['nullable', 'required_if:how,'.self::BOUGHT, 'string'],
            'bought_from' => ['nullable', 'required_if:how,'.self::BOUGHT, 'string', 'max:150'],
            'cheque_number' => ['nullable', 'string', 'max:20'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
            'no_evidence_reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            'name.required' => 'Say what it is, e.g. Epson projector.',
            'how.required' => 'Say how the association came to have it.',
            'acquired_on.required_if' => 'Give the date it was bought.',
            'acquired_on.before_or_equal' => 'The date cannot be in the future.',
            'cost.regex' => 'Enter an amount such as 85,000.',
            'money_account_id.required_if' => 'Choose the account it was paid from.',
            'bought_from.required_if' => 'Say who it was bought from.',
            'evidence.mimes' => 'Attach a photo or a PDF of the bill.',
            'evidence.max' => 'The file is too large. Use one under 10 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['description', 'serial_number', 'acquired_on', 'cost', 'holder', 'location', 'money_account_id', 'bought_from', 'cheque_number', 'evidence', 'no_evidence_reason']);
    }

    public function acquiredOn(): ?CarbonImmutable
    {
        return $this->acquiredOn === null ? null : CarbonImmutable::parse($this->acquiredOn)->startOfDay();
    }

    public function costCents(): ?int
    {
        return $this->cost === null ? null : MoneyInput::parse($this->cost)->cents;
    }

    /** @return array<string, mixed> */
    public function payload(): array
    {
        return array_filter([
            'name' => $this->name, 'how' => $this->how, 'description' => $this->description, 'serial_number' => $this->serialNumber,
            'acquired_on' => $this->acquiredOn, 'cost' => $this->cost, 'holder' => $this->holder, 'location' => $this->location,
            'money_account_id' => $this->moneyAccountId, 'bought_from' => $this->boughtFrom, 'cheque_number' => $this->chequeNumber,
            'no_evidence_reason' => $this->noEvidenceReason,
        ], fn ($v) => $v !== null);
    }
}
