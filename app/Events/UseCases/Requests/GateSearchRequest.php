<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What gate staff typed to find a ticket: its number, a name or a phone. */
#[MapInputName(SnakeCaseMapper::class)]
final class GateSearchRequest extends Data
{
    public function __construct(public ?string $q = null) {}

    public static function rules(): array
    {
        return ['q' => ['nullable', 'string', 'max:100']];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (array_key_exists('q', $properties)) {
            $q = is_string($properties['q']) ? trim($properties['q']) : '';
            $properties['q'] = $q === '' ? null : $q;
        }

        return $properties;
    }
}
