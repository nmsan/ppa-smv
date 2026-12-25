<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Why: a month reopened, a payment not approved. The interactor says when it is required. */
#[MapInputName(SnakeCaseMapper::class)]
final class ReasonRequest extends Data
{
    public function __construct(public ?string $reason = null) {}

    public static function rules(): array
    {
        return ['reason' => ['nullable', 'string', 'max:255']];
    }

    /** @return array<string, mixed> */
    public static function prepareForPipeline(array $properties): array
    {
        return Blanks::toNull($properties, ['reason']);
    }
}
