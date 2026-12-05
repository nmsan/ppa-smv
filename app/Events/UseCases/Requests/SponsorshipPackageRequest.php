<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Foundation\Entities\Money;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A sponsorship package: its name, price and what the sponsor gets (one benefit per line). */
#[MapInputName(SnakeCaseMapper::class)]
final class SponsorshipPackageRequest extends Data
{
    /** @param  list<string>  $benefits */
    public function __construct(
        public string $name,
        public string $amount,
        public array $benefits = [],
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:40'],
            'amount' => ['required', 'string', 'regex:'.MoneyInput::PATTERN],
            'benefits' => ['sometimes', 'array', 'max:20'],
            'benefits.*' => ['nullable', 'string', 'max:150'],
        ];
    }

    public static function messages(): array
    {
        return [
            'name.required' => 'Give the package a name, such as Gold.',
            'amount.required' => 'Give the price of the package.',
            'amount.regex' => 'Enter an amount such as 250,000.',
        ];
    }

    /** "Logo on the banner\nTable for 10" from a text box becomes two benefits. */
    public static function prepareForPipeline(array $properties): array
    {
        if (is_string($properties['benefits'] ?? null)) {
            $properties['benefits'] = preg_split('/\r?\n/', $properties['benefits']) ?: [];
        }

        return $properties;
    }

    public function amount(): Money
    {
        return MoneyInput::parse($this->amount);
    }
}
