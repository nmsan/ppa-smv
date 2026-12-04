<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Who a task goes to: someone on the event's committee, or nobody. */
#[MapInputName(SnakeCaseMapper::class)]
final class AssignEventTaskRequest extends Data
{
    public function __construct(public ?string $assigneeId = null) {}

    public static function rules(): array
    {
        return ['assignee_id' => ['nullable', 'string', 'max:26']];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        if (($properties['assignee_id'] ?? null) === '') {
            $properties['assignee_id'] = null;
        }

        return $properties;
    }
}
