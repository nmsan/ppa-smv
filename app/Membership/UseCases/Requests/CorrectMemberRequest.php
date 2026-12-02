<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Requests;

use App\Membership\Entities\MembershipCategory;
use App\Membership\UseCases\Requests\Concerns\MemberRecordRules;
use Spatie\LaravelData\Attributes\MapInputName;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Mappers\SnakeCaseMapper;

/** The secretary's corrections. An empty NIC keeps the one on file; clear_nic removes it. */
#[MapInputName(SnakeCaseMapper::class)]
final class CorrectMemberRequest extends Data
{
    use MemberRecordRules;

    public function __construct(
        public string $fullName,
        public MembershipCategory $category,
        public ?string $email = null,
        public ?string $phone = null,
        public ?string $whatsapp = null,
        public ?string $nic = null,
        public bool $clearNic = false,
        public ?int $olYear = null,
        public ?int $alYear = null,
        public ?string $country = null,
        public ?string $gender = null,
        public ?string $admissionNumber = null,
    ) {}

    public static function rules(): array
    {
        return [...self::recordRules(), 'clear_nic' => ['boolean']];
    }
}
