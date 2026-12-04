<?php

declare(strict_types=1);

namespace App\Membership\UseCases\RegisterImport;

use App\Membership\Entities\Batch;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipNumber;
use DateTimeImmutable;

/** A register row after cleaning, plus what had to be changed or dropped. */
final readonly class CleanRegisterRow
{
    /**
     * @param  array{gender: ?string, whatsapp: ?string, country: ?string, admission_number: ?string, joined_via: ?string, fee_2024: ?string}  $profile
     * @param  list<string>  $issues
     */
    public function __construct(
        public int $line,
        public ?MembershipNumber $number,
        public MembershipCategory $category,
        public string $fullName,
        public ?string $email,
        public ?string $phone,
        public ?string $nic,
        public ?Batch $batch,
        public array $profile,
        public ?DateTimeImmutable $registeredAt,
        public array $issues,
    ) {}
}
