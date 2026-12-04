<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Requests;

use Spatie\LaravelData\Data;

final class VoidContributionRequest extends Data
{
    public function __construct(public string $reason) {}

    public static function rules(): array
    {
        return ['reason' => ['required', 'string', 'max:255']];
    }
}
