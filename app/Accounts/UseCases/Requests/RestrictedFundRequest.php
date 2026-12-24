<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Money given for a stated purpose, such as the school building, kept apart so it is spent only on that. */
#[MapInputName(SnakeCaseMapper::class)]
final class RestrictedFundRequest extends Data
{
    public function __construct(public string $name, public ?string $description = null) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    public static function messages(): array
    {
        return ['name.required' => 'Give the fund a name, e.g. School building.'];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['description']);
    }
}
