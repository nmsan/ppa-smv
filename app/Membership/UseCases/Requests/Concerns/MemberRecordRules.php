<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests\Concerns;

use App\Membership\Entities\MembershipCategory;
use Illuminate\Validation\Rule;

/** The secretary's member form, shared by "Add member" and "Edit member". */
trait MemberRecordRules
{
    use NormalisesContactInput;

    public static function prepareForPipeline(array $properties): array
    {
        return self::normaliseContactInput($properties, ['phone', 'whatsapp']);
    }

    /** @return array<string, mixed> */
    protected static function recordRules(): array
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
            'gender' => ['nullable', 'in:male,female'],
            'admission_number' => ['nullable', 'string', 'max:30'],
            'category' => ['required', Rule::enum(MembershipCategory::class)],
        ];
    }

    public static function messages(): array
    {
        return [
            'phone.regex' => 'Enter a mobile number such as 0771234567, or +44... from overseas.',
            'whatsapp.regex' => 'Enter a number such as 0771234567, or +44... from overseas.',
            'nic.regex' => 'Enter an old (9 digits + V/X) or new (12 digits) NIC, or a passport number.',
            'ol_year.required_without' => 'Enter the O/L or A/L year, so the member is placed in a batch.',
            'al_year.required_without' => 'Enter the O/L or A/L year, so the member is placed in a batch.',
        ];
    }

    public static function attributes(): array
    {
        return ['ol_year' => 'O/L year', 'al_year' => 'A/L year', 'nic' => 'NIC'];
    }

    /** @return array{full_name: string, email: ?string, phone: ?string, whatsapp: ?string, nic: ?string, country: ?string, gender: ?string, admission_number: ?string} */
    public function details(?string $nic): array
    {
        return [
            'full_name' => $this->fullName,
            'email' => $this->email,
            'phone' => $this->phone,
            'whatsapp' => $this->whatsapp,
            'nic' => $nic,
            'country' => $this->country,
            'gender' => $this->gender,
            'admission_number' => $this->admissionNumber,
        ];
    }
}
