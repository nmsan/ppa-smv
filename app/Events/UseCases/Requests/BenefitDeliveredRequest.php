<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** Whether a promised benefit has been given to the sponsor. */
#[MapInputName(SnakeCaseMapper::class)]
final class BenefitDeliveredRequest extends Data
{
    public function __construct(public bool $delivered) {}

    public static function rules(): array
    {
        return ['delivered' => ['required', 'boolean']];
    }
}
