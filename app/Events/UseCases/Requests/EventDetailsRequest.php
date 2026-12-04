<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use App\Events\Entities\EventCategory;
use App\Events\Entities\EventVisibility;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** An event's details, when it is created or changed. Times are as the form sends them: "2027-03-15 19:00" or "2027-03-15T19:00". */
#[MapInputName(SnakeCaseMapper::class)]
final class EventDetailsRequest extends Data
{
    public function __construct(
        public string $name,
        public string $startsAt,
        public ?string $venue = null,
        public ?string $description = null,
        public ?string $salesCloseAt = null,
        public ?int $capacity = null,
        public ?EventCategory $category = null,
        public ?EventVisibility $visibility = null,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'starts_at' => ['required', 'date'],
            'venue' => ['nullable', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:2000'],
            'sales_close_at' => ['nullable', 'date'],
            'capacity' => ['nullable', 'integer', 'min:1', 'max:100000'],
            'category' => ['nullable', Rule::enum(EventCategory::class)],
            'visibility' => ['nullable', Rule::enum(EventVisibility::class)],
        ];
    }

    public static function messages(): array
    {
        return [
            'starts_at.required' => 'Give the date and time the event starts.',
            'capacity.min' => 'Leave the capacity empty if there is no limit.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        foreach (['venue', 'description', 'sales_close_at', 'capacity', 'category', 'visibility'] as $field) {
            if (array_key_exists($field, $properties) && is_string($properties[$field]) && trim($properties[$field]) === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }

    public function startsAt(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->startsAt);
    }

    public function salesCloseAt(): ?CarbonImmutable
    {
        return $this->salesCloseAt === null ? null : CarbonImmutable::parse($this->salesCloseAt);
    }
}
