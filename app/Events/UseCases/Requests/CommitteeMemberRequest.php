<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A member put on an event's committee, with what they look after. */
#[MapInputName(SnakeCaseMapper::class)]
final class CommitteeMemberRequest extends Data
{
    public function __construct(
        public string $memberId,
        public ?string $responsibility = null,
        public bool $isCoordinator = false,
    ) {}

    public static function rules(): array
    {
        return [
            'member_id' => ['required', 'string', 'max:26'],
            'responsibility' => ['nullable', 'string', 'max:80'],
            'is_coordinator' => ['boolean'],
        ];
    }

    public static function messages(): array
    {
        return ['member_id.required' => 'Pick a current member from the list.'];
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
