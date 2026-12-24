<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Carbon\CarbonImmutable;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Which month of a cash book to show, as 2025-03. This month when not given. */
#[MapInputName(SnakeCaseMapper::class)]
final class MonthRequest extends Data
{
    public function __construct(public ?string $month = null) {}

    public static function rules(): array
    {
        return ['month' => ['nullable', 'date_format:Y-m']];
    }

    public function start(): CarbonImmutable
    {
        return $this->month === null ? CarbonImmutable::now()->startOfMonth() : CarbonImmutable::createFromFormat('!Y-m', $this->month)->startOfMonth();
    }
}
