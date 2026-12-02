<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class UpdateMembershipPlanRequest extends Data
{
    public function __construct(
        public string $name,
        public ?string $nameSi,
        /** In rupees, as typed. */
        public float $fee,
        public bool $active,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:80'],
            'name_si' => ['nullable', 'string', 'max:80'],
            'fee' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'active' => ['required', 'boolean'],
        ];
    }

    public static function attributes(): array
    {
        return ['fee' => 'fee (LKR)'];
    }

    public function feeCents(): int
    {
        return (int) round($this->fee * 100);
    }
}
