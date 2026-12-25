<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Who has it now, and where it is kept. */
#[MapInputName(SnakeCaseMapper::class)]
final class HandOverEquipmentRequest extends Data
{
    public function __construct(
        public string $holder,
        public ?string $location = null,
    ) {}

    public static function rules(): array
    {
        return [
            'holder' => ['required', 'string', 'max:150'],
            'location' => ['nullable', 'string', 'max:150'],
        ];
    }

    public static function messages(): array
    {
        return ['holder.required' => 'Say who has it now.'];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['location']);
    }
}
