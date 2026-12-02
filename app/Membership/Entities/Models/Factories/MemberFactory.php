<?php

declare(strict_types=1);

namespace App\Membership\Entities\Models\Factories;

use App\IAM\Entities\Models\User;
use App\Membership\Entities\MembershipCategory;
use App\Membership\Entities\MembershipStatus;
use App\Membership\Entities\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Member> */
class MemberFactory extends Factory
{
    protected $model = Member::class;

    public function definition(): array
    {
        $alYear = fake()->numberBetween(1970, 2020);

        return [
            'full_name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'phone' => '077'.fake()->unique()->numerify('#######'),
            'nic' => (string) fake()->unique()->numerify('19##########'),
            'ol_year' => $alYear - 3,
            'al_year' => $alYear,
            'category' => MembershipCategory::Annual,
            'status' => MembershipStatus::Active,
            'source' => Member::FROM_APPLICATION,
            'applied_at' => now(),
        ];
    }

    public function numbered(string $number): static
    {
        return $this->state(['membership_number' => $number]);
    }

    public function inBatch(int $alYear): static
    {
        return $this->state(['ol_year' => $alYear - 3, 'al_year' => $alYear]);
    }

    public function applicant(): static
    {
        return $this->state(['status' => MembershipStatus::Applied, 'membership_number' => null]);
    }

    public function approved(): static
    {
        return $this->state(['status' => MembershipStatus::Approved, 'approved_at' => now()]);
    }

    public function linkedTo(User $user): static
    {
        return $this->state(['user_id' => $user->id]);
    }
}
