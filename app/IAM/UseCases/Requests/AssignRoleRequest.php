<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class AssignRoleRequest extends Data
{
    public function __construct(
        public int $userId,
    ) {}

    public static function rules(): array
    {
        return [
            'user_id' => ['required', 'integer'],
        ];
    }

    public static function messages(): array
    {
        return [
            'user_id.required' => 'Choose a person to give the role to.',
        ];
    }
}
