<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** One line of the run sheet: a time, what happens, and who looks after it. */
#[MapInputName(SnakeCaseMapper::class)]
final class ScheduleItemRequest extends Data
{
    public function __construct(
        public string $startsAt,
        public string $title,
        public ?string $endsAt = null,
        public ?string $notes = null,
        public ?string $leadId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'starts_at' => ['required', 'date_format:H:i'],
            'ends_at' => ['nullable', 'date_format:H:i', 'different:starts_at'],
            'title' => ['required', 'string', 'max:150'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'lead_id' => ['nullable', 'string'],
        ];
    }

    public static function messages(): array
    {
        return [
            'starts_at.required' => 'Give the time it starts.',
            'starts_at.date_format' => 'Give the time as 18:30.',
            'ends_at.date_format' => 'Give the time as 19:00.',
            'ends_at.different' => 'The end time must be after the start.',
            'title.required' => 'Say what happens at this time.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['ends_at', 'notes', 'lead_id'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }
        // A time picker can send seconds ("18:30:00"); the run sheet works in minutes.
        foreach (['starts_at', 'ends_at'] as $field) {
            if (is_string($properties[$field] ?? null) && preg_match('/^\d{2}:\d{2}:\d{2}$/', $properties[$field])) {
                $properties[$field] = substr($properties[$field], 0, 5);
            }
        }

        return $properties;
    }
}
