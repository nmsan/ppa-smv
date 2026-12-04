<?php

declare(strict_types=1);

namespace App\IAM\UseCases\Requests;

use App\IAM\Entities\Role;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Data;

final class ChangeUserRoleRequest extends Data
{
    public function __construct(
        public string $email,
        public Role $role,
        /** Take the role away instead of giving it. */
        public bool $revoke = false,
    ) {}

    public static function prepareForPipeline(array $properties): array
    {
        $properties['email'] = strtolower(trim((string) ($properties['email'] ?? '')));

        return $properties;
    }

    public static function rules(): array
    {
        return [
            'email' => ['required', 'string'],
            'role' => ['required', Rule::enum(Role::class)],
        ];
    }

    public static function messages(): array
    {
        return [
            'role.enum' => 'Unknown role. Use one of: '.implode(', ', array_map(fn (Role $r) => $r->value, Role::cases())).'.',
        ];
    }
}
