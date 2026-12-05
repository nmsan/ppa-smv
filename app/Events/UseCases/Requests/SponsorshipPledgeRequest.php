<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Foundation\Entities\Money;
use App\Fundraising\Entities\SupporterKind;
use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * A sponsor's promise: a package (its price and benefits) or an agreed
 * amount, plus any extra benefits promised on top.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class SponsorshipPledgeRequest extends Data
{
    use SupporterChoice;

    /** @param  list<string>  $benefits */
    public function __construct(
        public string $agreedOn,
        public ?string $packageId = null,
        public ?string $amount = null,
        public ?string $supporterId = null,
        public ?string $newSupporterName = null,
        public ?SupporterKind $newSupporterKind = null,
        public ?string $newSupporterEmail = null,
        public ?string $newSupporterPhone = null,
        public array $benefits = [],
        public ?string $notes = null,
    ) {}

    public static function rules(): array
    {
        return [
            'agreed_on' => ['required', 'date_format:Y-m-d'],
            'package_id' => ['nullable', 'required_without:amount', 'string', 'max:26'],
            'amount' => ['nullable', 'string', 'regex:'.MoneyInput::PATTERN],
            ...self::supporterRules(),
            'benefits' => ['sometimes', 'array', 'max:20'],
            'benefits.*' => ['nullable', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return [
            ...self::supporterMessages(),
            'package_id.required_without' => 'Choose a package or give the amount agreed.',
            'amount.regex' => 'Enter an amount such as 250,000.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        $properties = self::blankSupporterFields($properties);
        foreach (['package_id', 'amount', 'notes'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }

    public function amount(): ?Money
    {
        return $this->amount === null ? null : MoneyInput::parse($this->amount);
    }

    public function agreedOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->agreedOn)->startOfDay();
    }
}
