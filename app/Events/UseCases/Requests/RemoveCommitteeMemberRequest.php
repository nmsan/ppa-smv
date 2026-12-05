<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Who takes over the open tasks of someone leaving the committee; nobody leaves them unassigned. */
#[MapInputName(SnakeCaseMapper::class)]
final class RemoveCommitteeMemberRequest extends Data
{
    public function __construct(public ?string $reassignTo = null) {}

    public static function rules(): array
    {
        return ['reassign_to' => ['nullable', 'string', 'max:26']];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (($properties['reassign_to'] ?? null) === '') {
            $properties['reassign_to'] = null;
        }

        return $properties;
    }
}
