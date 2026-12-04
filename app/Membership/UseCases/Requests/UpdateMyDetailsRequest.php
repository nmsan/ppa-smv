<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\UseCases\Requests\Concerns\NormalisesContactInput;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A member's own details. After approval the name, NIC and years sent are ignored (see Member::isLocked). */
#[MapInputName(SnakeCaseMapper::class)]
final class UpdateMyDetailsRequest extends Data
{
    use NormalisesContactInput;

    public function __construct(
        public string $fullName,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $whatsapp = null,
        public ?string $nic = null,
        public ?int $olYear = null,
        public ?int $alYear = null,
        public ?string $country = null,
    ) {}

    public static function prepareForPipeline(array $properties): array
    {
        return self::normaliseContactInput($properties, ['phone', 'whatsapp']);
    }

    public static function rules(): array
    {
        return [
            'full_name' => ['required', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^(\+\d{8,15}|0\d{9})$/'],
            'whatsapp' => ['nullable', 'string', 'regex:/^(\+\d{8,15}|0\d{9})$/'],
            'nic' => ['nullable', 'string', 'regex:/^(\d{9}[VvXx]|\d{12}|[A-Za-z]\d{7,8})$/'],
            'ol_year' => ['nullable', 'integer', 'between:1940,2100'],
            'al_year' => ['nullable', 'integer', 'between:1940,2100'],
            'country' => ['nullable', 'string', 'max:80'],
        ];
    }

    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter a mobile number such as 0771234567, or +44... from overseas.',
            'whatsapp.regex' => 'Enter a number such as 0771234567, or +44... from overseas.',
            'nic.regex' => 'Enter an old (9 digits + V/X) or new (12 digits) NIC, or a passport number.',
        ];
    }
}
