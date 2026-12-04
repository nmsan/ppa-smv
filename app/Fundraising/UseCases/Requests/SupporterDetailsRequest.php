<?php

declare(strict_types=1);

namespace App\Fundraising\UseCases\Requests;

use App\Fundraising\Entities\SupporterKind;
use Illuminate\Validation\Rule;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** A supporter's details, when the account is opened or corrected. */
#[MapInputName(SnakeCaseMapper::class)]
final class SupporterDetailsRequest extends Data
{
    public const MEMBERSHIP_NUMBER = ['nullable', 'string', 'max:10', 'regex:/^\s*[Mm]?\s*-?\s*\d{1,6}\s*$/'];

    public function __construct(
        public SupporterKind $kind,
        /** May be left out when a membership number is given: the member's name is used. */
        public ?string $name = null,
        public ?string $membershipNumber = null,
        public ?string $contactName = null,
        public ?string $phone = null,
        public ?string $email = null,
        public ?string $publicNote = null,
        public ?string $notes = null,
        public bool $showPublicly = true,
    ) {}

    public static function rules(): array
    {
        return [
            'name' => ['required_without:membership_number', 'nullable', 'string', 'max:150'],
            'kind' => ['required', Rule::enum(SupporterKind::class)],
            'membership_number' => self::MEMBERSHIP_NUMBER,
            'contact_name' => ['nullable', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:150'],
            'public_note' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'show_publicly' => ['boolean'],
        ];
    }

    public static function messages(): array
    {
        return [
            'name.required_without' => 'The name field is required.',
            'membership_number.regex' => 'Enter a membership number such as M-123.',
        ];
    }

    /** @return array{contact_name: ?string, phone: ?string, email: ?string, public_note: ?string, notes: ?string, show_publicly: bool} */
    public function details(): array
    {
        return [
            'contact_name' => $this->contactName,
            'phone' => $this->phone,
            'email' => $this->email,
            'public_note' => $this->publicNote,
            'notes' => $this->notes,
            'show_publicly' => $this->showPublicly,
        ];
    }
}
