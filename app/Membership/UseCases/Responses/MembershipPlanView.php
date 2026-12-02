<?php

declare(strict_types=1);

namespace App\Membership\UseCases\Responses;

use App\Membership\Entities\Models\MembershipPlan;

final readonly class MembershipPlanView
{
    public function __construct(
        public string $category,
        public string $name,
        public ?string $nameSi,
        public int $feeCents,
        public bool $recurring,
        public bool $active,
    ) {}

    public static function from(MembershipPlan $plan): self
    {
        return new self($plan->category->value, $plan->name, $plan->name_si, $plan->fee_cents, $plan->isRecurring(), $plan->active);
    }
}
