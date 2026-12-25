<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A supplier the association has agreed with or paid ahead: the band, the
 * hall. The agreed fee is optional and is only a memo for the committee; an
 * advance still held when the books were opened is in the opening balance.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class AdvanceRequest extends Data
{
    public function __construct(
        public string $supplier,
        public string $description,
        public ?string $fundId = null,
        public ?string $eventId = null,
        public ?string $agreed = null,
        public ?string $agreedOn = null,
        public ?string $inOpening = null,
        public ?UploadedFile $evidence = null,
    ) {}

    public static function rules(): array
    {
        return [
            'supplier' => ['required', 'string', 'max:150'],
            'description' => ['required', 'string', 'max:255'],
            'fund_id' => ['nullable', 'string'],
            'event_id' => ['nullable', 'string'],
            'agreed' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            'agreed_on' => ['nullable', 'date_format:Y-m-d'],
            'in_opening' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
        ];
    }

    public static function messages(): array
    {
        return [
            'supplier.required' => 'Say who the supplier is.',
            'description.required' => 'Say what it is for, e.g. band for the dinner dance.',
            'agreed.regex' => 'Enter an amount such as 350,000.',
            'in_opening.regex' => 'Enter an amount such as 100,000.',
            'evidence.mimes' => 'Attach a photo or a PDF of the agreement or quotation.',
            'evidence.max' => 'The file is too large. Use one under 10 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['fund_id', 'event_id', 'agreed', 'agreed_on', 'in_opening', 'evidence']);
    }

    public function agreedCents(): ?int
    {
        return $this->agreed === null ? null : MoneyInput::parse($this->agreed)->cents;
    }

    public function inOpeningCents(): int
    {
        return $this->inOpening === null ? 0 : MoneyInput::parse($this->inOpening)->cents;
    }
}
