<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** What someone on an event's committee looks after, and whether they coordinate the event. */
#[MapInputName(SnakeCaseMapper::class)]
final class CommitteeResponsibilityRequest extends Data
{
    public function __construct(
        public ?string $responsibility = null,
        public bool $isCoordinator = false,
    ) {}

    public static function rules(): array
    {
        return [
            'responsibility' => ['nullable', 'string', 'max:80'],
            'is_coordinator' => ['boolean'],
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (is_string($properties['responsibility'] ?? null) && trim($properties['responsibility']) === '') {
            $properties['responsibility'] = null;
        }

        return $properties;
    }
}
