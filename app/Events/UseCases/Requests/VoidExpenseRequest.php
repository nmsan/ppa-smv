<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Why an expense is voided: kept with it, so the history explains itself (BR-008). */
#[MapInputName(SnakeCaseMapper::class)]
final class VoidExpenseRequest extends Data
{
    public function __construct(public string $reason) {}

    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    public static function messages(): array
    {
        return ['reason.required' => 'Say why this expense is voided.'];
    }
}
