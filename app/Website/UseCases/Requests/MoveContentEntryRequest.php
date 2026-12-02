<?php

declare(strict_types=1);

namespace App\Website\UseCases\Requests;

use Spatie\LaravelData\Data;

final class MoveContentEntryRequest extends Data
{
    public function __construct(public string $direction) {}

    public static function rules(): array
    {
        return ['direction' => ['required', 'in:up,down']];
    }
}
