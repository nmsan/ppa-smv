<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class ReverseEntryRequest extends Data
{
    public function __construct(public string $reason) {}

    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    public static function messages(): array
    {
        return ['reason.required' => 'Say why it is being reversed.'];
    }
}
