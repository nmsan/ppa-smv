<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Responses;

use App\Membership\Entities\Models\Member;

/** What a person sees about their own membership. */
final readonly class MyMembershipView
{
    public function __construct(
        public string $id,
        public string $status,
        public ?string $number,
        public string $category,
        public bool $locked,
        public string $fullName,
        public ?string $email,
        public ?string $phone,
        public ?string $whatsapp,
        public ?string $nic,
        public ?int $olYear,
        public ?int $alYear,
        public ?int $batchKey,
        public ?string $country,
        public string $since,
        public bool $fromRegister,
        public ?int $feeCents = null,
    ) {}

    public static function from(Member $m): self
    {
        $locked = $m->isLocked();

        return new self(
            id: $m->id,
            status: $m->status->value,
            number: $m->membership_number,
            category: $m->category->value,
            locked: $locked,
            fullName: $m->full_name,
            email: $m->email,
            phone: $m->phone,
            whatsapp: $m->whatsapp,
            // Once locked, show only the last digits so it is not on screen in full.
            nic: $locked && $m->nic ? str_repeat('•', max(0, strlen($m->nic) - 4)).substr($m->nic, -4) : $m->nic,
            olYear: $m->ol_year,
            alYear: $m->al_year,
            batchKey: $m->batch_key,
            country: $m->country,
            since: ($m->approved_at ?? $m->applied_at)->format('Y-m-d'),
            fromRegister: $m->source === Member::FROM_REGISTER,
            feeCents: $m->fee_cents,
        );
    }
}
