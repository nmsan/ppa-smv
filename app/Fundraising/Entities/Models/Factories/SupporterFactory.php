<?php

declare(strict_types=1);

namespace App\Fundraising\Entities\Models\Factories;

use App\Fundraising\Entities\Models\Supporter;
use App\Fundraising\Entities\SupporterKind;
use App\Membership\Entities\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Supporter> */
final class SupporterFactory extends Factory
{
    protected $model = Supporter::class;

    public function definition(): array
    {
        return ['name' => $this->faker->unique()->company(), 'kind' => SupporterKind::Business, 'show_publicly' => true];
    }

    public function individual(): self
    {
        return $this->state(['name' => $this->faker->unique()->name(), 'kind' => SupporterKind::Individual]);
    }

    public function memberOf(Member $member): self
    {
        return $this->state(['name' => $member->full_name, 'kind' => SupporterKind::Individual, 'member_id' => $member->id]);
    }

    public function hidden(): self
    {
        return $this->state(['show_publicly' => false]);
    }
}
