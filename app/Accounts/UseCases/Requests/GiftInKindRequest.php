<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use App\Events\UseCases\Requests\MoneyInput;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Something given instead of money (trophies, a generator, a discount on the
 * dinner packs) that replaced what the association would otherwise have
 * bought: recorded at the value the treasurer agrees, as income and the
 * matching cost (accounting policy 6).
 */
#[MapInputName(SnakeCaseMapper::class)]
final class GiftInKindRequest extends Data
{
    public function __construct(
        public string $receivedOn,
        public string $description,
        public string $accountId,
        public string $value,
        public ?string $giver = null,
        public ?string $supporterId = null,
        public ?string $fundId = null,
        public ?string $eventId = null,
        public ?string $valuedHow = null,
        public ?UploadedFile $evidence = null,
    ) {}

    public static function rules(): array
    {
        return [
            'received_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'description' => ['required', 'string', 'max:255'],
            'account_id' => ['required', 'string'],
            'value' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'giver' => ['nullable', 'string', 'max:150'],
            'supporter_id' => ['nullable', 'string'],
            'fund_id' => ['nullable', 'string'],
            'event_id' => ['nullable', 'string'],
            'valued_how' => ['nullable', 'string', 'max:255'],
            'evidence' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,heic,pdf', 'max:10240'],
        ];
    }

    public static function messages(): array
    {
        return [
            'received_on.required' => 'Give the date it was given.',
            'received_on.before_or_equal' => 'The date cannot be in the future.',
            'description.required' => 'Say what was given, e.g. 12 trophies.',
            'account_id.required' => 'Choose what it replaced.',
            'value.required' => 'Give the value agreed.',
            'value.regex' => 'Enter an amount such as 45,000.',
            'evidence.mimes' => 'Attach a photo or a PDF.',
            'evidence.max' => 'The file is too large. Use one under 10 MB.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['giver', 'supporter_id', 'fund_id', 'event_id', 'valued_how', 'evidence']);
    }

    public function receivedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->receivedOn)->startOfDay();
    }

    public function cents(): int
    {
        return MoneyInput::parse($this->value)->cents;
    }
}
