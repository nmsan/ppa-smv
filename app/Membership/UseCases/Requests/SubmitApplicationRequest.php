<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\Entities\MembershipCategory;
use App\Membership\UseCases\Requests\Concerns\NormalisesContactInput;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

#[MapInputName(SnakeCaseMapper::class)]
final class SubmitApplicationRequest extends Data
{
    use NormalisesContactInput;

    public function __construct(
        public string $fullName,
        public string $email,
        public string $phone,
        public string $nic,
        public ?int $olYear,
        public ?int $alYear,
        public MembershipCategory $category,
    ) {}

    public static function prepareForPipeline(array $properties): array
    {
        return self::normaliseContactInput($properties, ['phone']);
    }

    public static function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:150'],
            'phone' => ['required', 'string', 'regex:/^(0\d{9}|\+\d{8,15})$/'],
            'nic' => ['required', 'string', 'regex:/^(\d{9}[VX]|\d{12}|\d{12}[VX]|[A-Z]\d{7,8})$/'],
            'ol_year' => ['nullable', 'integer', 'between:1940,2100', 'required_without:al_year'],
            'al_year' => ['nullable', 'integer', 'between:1940,2100', 'required_without:ol_year'],
            'category' => ['required', 'in:annual,life'],
        ];
    }

    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter a mobile number such as 077 123 4567, or +44... from overseas.',
            'nic.regex' => 'Enter an old (9 digits + V/X) or new (12 digits) NIC number.',
            'category.required' => 'Choose annual or life membership.',
        ];
    }
}
