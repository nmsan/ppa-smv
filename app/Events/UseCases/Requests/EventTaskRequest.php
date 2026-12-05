<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\TaskPriority;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A task for an event, when it is added or changed. Only the title is needed: quick add sends just that. */
#[MapInputName(SnakeCaseMapper::class)]
final class EventTaskRequest extends Data
{
    public function __construct(
        public string $title,
        public ?string $details = null,
        public ?string $assigneeId = null,
        public ?string $dueOn = null,
        public TaskPriority $priority = TaskPriority::Normal,
    ) {}

    public static function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:200'],
            'details' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['nullable', 'string', 'max:26'],
            'due_on' => ['nullable', 'date_format:Y-m-d'],
            'priority' => ['nullable', Rule::enum(TaskPriority::class)],
        ];
    }

    public static function messages(): array
    {
        return [
            'title.required' => 'Say what needs doing.',
            'due_on.date_format' => 'Give the date as day, month and year.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['details', 'assignee_id', 'due_on', 'priority'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }
        if (($properties['priority'] ?? null) === null) {
            unset($properties['priority']);
        }

        return $properties;
    }

    public function dueOn(): ?CarbonImmutable
    {
        return $this->dueOn === null ? null : CarbonImmutable::parse($this->dueOn)->startOfDay();
    }
}
