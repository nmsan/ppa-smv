<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/**
 * Which report to draw and for when: a financial year (by the year it
 * starts in), or for receipts and payments and the ledger any from–to
 * dates; "all" years for the event funds; one account for the ledger.
 */
#[MapInputName(SnakeCaseMapper::class)]
final class ReportRequest extends Data
{
    public function __construct(
        public ?string $year = null,
        public ?string $from = null,
        public ?string $to = null,
        public ?string $accountId = null,
    ) {}

    public static function rules(): array
    {
        return [
            'year' => ['nullable', 'regex:/^(all|\d{4})$/'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'account_id' => ['nullable', 'string'],
        ];
    }

    public static function messages(): array
    {
        return [
            'year.regex' => 'Choose a year.',
            'from.date_format' => 'Give the date as 2025-01-31.',
            'to.date_format' => 'Give the date as 2025-01-31.',
            'to.after_or_equal' => 'The end date cannot be before the start.',
        ];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['year', 'from', 'to', 'account_id']);
    }

    public function startYear(): ?int
    {
        return $this->year === null || $this->year === 'all' ? null : (int) $this->year;
    }

    public function allYears(): bool
    {
        return $this->year === 'all';
    }

    public function fromDate(): ?CarbonImmutable
    {
        return $this->from === null ? null : CarbonImmutable::parse($this->from)->startOfDay();
    }

    public function toDate(): ?CarbonImmutable
    {
        return $this->to === null ? null : CarbonImmutable::parse($this->to)->startOfDay();
    }
}
