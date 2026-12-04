<?php

declare(strict_types=1);

namespace App\Events\UseCases\Requests;

use Spatie\LaravelData\Data;

final class VoidTicketSaleRequest extends Data
{
    public function __construct(public string $reason) {}

    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }

    public static function messages(): array
    {
        return ['reason.required' => 'Give a reason for voiding the sale.'];
    }
}
