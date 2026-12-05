<?php

declare(strict_types=1);

namespace App\Reporting\UseCases\Requests;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The dates the events summary covers; this calendar year when not given. */
#[MapInputName(SnakeCaseMapper::class)]
final class EventsSummaryRequest extends Data
{
    public function __construct(public ?string $from = null, public ?string $to = null) {}

    public static function rules(): array
    {
        return [
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ];
    }

    public static function messages(): array
    {
        return ['to.after_or_equal' => 'The end date must be on or after the start date.'];
    }

    public static function prepareForPipeline(array $properties): array
    {
        foreach (['from', 'to'] as $field) {
            if (($properties[$field] ?? '') === '') {
                $properties[$field] = null;
            }
        }

        return $properties;
    }

    public function fromDate(): CarbonImmutable
    {
        return $this->from === null ? CarbonImmutable::today()->startOfYear() : CarbonImmutable::parse($this->from)->startOfDay();
    }

    public function toDate(): CarbonImmutable
    {
        return $this->to === null ? CarbonImmutable::today()->endOfYear() : CarbonImmutable::parse($this->to)->endOfDay();
    }
}
